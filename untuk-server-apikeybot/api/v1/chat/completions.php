<?php

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    http_response_code(200);
    exit;
}

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

// Manual .env loading
$envFile = __DIR__ . '/../../../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || str_starts_with($line, '#')) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $val = trim($parts[1], '"\'');
            $_ENV[$parts[0]] = $val;
            putenv("{$parts[0]}={$val}");
        }
    }
}

require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/../../../includes/helpers.php';

// Semua error tak terduga dikembalikan sebagai JSON (bukan halaman 500 kosong)
set_exception_handler(function (Throwable $e) {
    error_log('[apikeybot] api: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    echo json_encode(['error' => [
        'message' => 'Server Expert error: ' . $e->getMessage(),
        'type'    => 'server_error',
    ]]);
});

$db = Database::getInstance();

// Get auth header
// Beberapa hosting (Apache CGI/FastCGI) tidak meneruskan header Authorization ke PHP
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($authHeader === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $hk => $hv) {
        if (strcasecmp($hk, 'Authorization') === 0) { $authHeader = $hv; break; }
    }
}
$authHeader = trim($authHeader);
if (empty($authHeader) || !str_starts_with($authHeader, 'Bearer ')) {
    http_response_code(401);
    echo json_encode([
        'error' => [
            'message' => 'Missing or invalid Authorization header. Use: Bearer <your_token>',
            'type' => 'invalid_request_error',
        ]
    ]);
    exit;
}

$userToken = trim(substr($authHeader, 7));

// Route: GET /key (alias /me) — info masa aktif token untuk aplikasi lain (mis. Simulator Usaha).
// Tidak memakai kuota provider. Token nonaktif/kedaluwarsa tetap dilaporkan (active=false).
$infoPath = preg_replace('#\.php$#', '', preg_replace('#^.*?/api/v1#', '', (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
if (in_array($infoPath, ['/key', '/me'], true) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $info = $db->fetch(
        "SELECT t.id, t.is_active, t.expires_at, t.created_at, p.name AS plan_name, p.duration_hours
         FROM api_tokens t LEFT JOIN plans p ON p.id = t.plan_id
         WHERE t.token = ?",
        [$userToken]
    );
    if (!$info) {
        http_response_code(401);
        echo json_encode(['error' => ['message' => 'Invalid token.', 'type' => 'invalid_request_error']]);
        exit;
    }
    $expTs = strtotime($info['expires_at']);
    $lifetime = isLifetimeExpiry($info['expires_at']);
    $active = (int) $info['is_active'] === 1 && ($lifetime || $expTs > time());
    $allowed = tokenAllowedProviderIds($db, (int) $info['id']);
    $experts = [];
    if ($allowed) {
        $in = implode(',', array_fill(0, count($allowed), '?'));
        $experts = array_column($db->fetchAll("SELECT name FROM providers WHERE id IN ($in) ORDER BY name", $allowed), 'name');
    }
    echo json_encode([
        'object'         => 'api_key',
        'valid'          => true,
        'active'         => $active,
        'lifetime'       => $lifetime,
        'expires_at'     => $lifetime ? null : date('c', $expTs),
        'expires_at_unix'=> $lifetime ? null : $expTs,
        'experts'        => $allowed ? $experts : 'all',
        'plan'           => $info['plan_name'],
        'plan_duration_hours' => $info['duration_hours'] !== null ? (int) $info['duration_hours'] : null,
        'created_at'     => $info['created_at'],
        'server_time'    => date('c'),
    ]);
    exit;
}

// Validate user token
$tokenData = $db->fetch(
    "SELECT t.*, u.id as uid FROM api_tokens t 
     JOIN users u ON t.user_id = u.id 
     WHERE t.token = ? AND t.is_active = 1",
    [$userToken]
);

if (!$tokenData) {
    http_response_code(401);
    echo json_encode([
        'error' => [
            'message' => 'Invalid or inactive token.',
            'type' => 'invalid_request_error',
        ]
    ]);
    exit;
}

// Check expiry (token "Selamanya" tidak pernah kedaluwarsa)
if (!isLifetimeExpiry($tokenData['expires_at']) && strtotime($tokenData['expires_at']) < time()) {
    $db->update('api_tokens', ['is_active' => 0], 'id = ?', [$tokenData['id']]);
    http_response_code(401);
    echo json_encode([
        'error' => [
            'message' => 'Masa aktif token telah berakhir. Silakan perpanjang di Telegram bot.',
            'type' => 'invalid_request_error',
        ]
    ]);
    exit;
}

// Route: GET /fulltext?url=...  (fitur "Telusuri isi referensi" di AI Office)
// Mengambil PDF / halaman artikel AKSES TERBUKA untuk pemegang token aktif.
// Tidak memakai kuota provider AI. Dilindungi dari akses ke jaringan internal (SSRF).
if ($infoPath === '/fulltext' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Access-Control-Expose-Headers: Content-Type, X-Final-Url');
    $ftFail = function (int $code, string $msg) {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(['error' => ['message' => $msg, 'type' => 'fulltext_error']]);
        exit;
    };
    // Kembalikan [host, port, ip] bila URL http(s) mengarah ke alamat publik; null bila tidak.
    $publicTarget = function (string $u): ?array {
        $p = parse_url($u);
        $scheme = strtolower($p['scheme'] ?? '');
        if (!$p || !in_array($scheme, ['http', 'https'], true) || empty($p['host'])) return null;
        $host = trim($p['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) return null;
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        }
        return [$host, (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80)), $ips[0]];
    };

    $maxBytes = 25 * 1024 * 1024;
    $final = (string) ($_GET['url'] ?? '');
    $body = null;
    $ctype = '';
    for ($hop = 0; $hop < 6; $hop++) {
        $t = $publicTarget($final);
        if ($t === null) $ftFail(400, 'URL tidak diizinkan.');
        $buf = '';
        $ch = curl_init($final);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE        => ["{$t[0]}:{$t[1]}:{$t[2]}"],   // kunci ke IP yang sudah diperiksa
            CURLOPT_FOLLOWLOCATION => false,                        // redirect diperiksa manual
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; AIOffice-ReferenceFetcher/1.0; +https://office-ai-addins.netlify.app)',
            CURLOPT_HTTPHEADER     => ['Accept: application/pdf,text/html;q=0.9,*/*;q=0.5'],
            CURLOPT_WRITEFUNCTION  => function ($c, $chunk) use (&$buf, $maxBytes) {
                $buf .= $chunk;
                return strlen($buf) > $maxBytes ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $redir = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        if ($code >= 300 && $code < 400 && $redir !== '') { $final = $redir; continue; }
        if ($code === 200) $body = $buf;
        break;
    }
    if ($body === null || $body === '') $ftFail(404, 'Dokumen tidak bisa diambil dari sumbernya.');
    if (strlen($body) > $maxBytes) $ftFail(413, 'Dokumen terlalu besar.');
    $isPdf = strncmp($body, '%PDF-', 5) === 0;
    if (!$isPdf && !preg_match('#text/html|text/plain|application/xhtml#i', $ctype)) $ftFail(415, 'Bukan PDF atau halaman artikel.');
    header('Content-Type: ' . ($isPdf ? 'application/pdf' : ($ctype !== '' ? $ctype : 'text/html')));
    header('X-Final-Url: ' . preg_replace('/[\r\n]/', '', $final));
    echo $body;
    exit;
}

// Select active provider (load balanced by least requests).
// Jika token dibatasi ke Expert API key tertentu, hanya provider tsb yang dipakai.
$provider = pickProviderForToken($db, (int) $tokenData['id']);

if (!$provider) {
    $restricted = (bool) tokenAllowedProviderIds($db, (int) $tokenData['id']);
    http_response_code(503);
    echo json_encode([
        'error' => [
            'message' => $restricted
                ? 'Expert API key yang diizinkan untuk token ini sedang tidak aktif. Silakan hubungi admin.'
                : 'No active API providers available. Please contact admin.',
            'type' => 'server_error',
        ]
    ]);
    exit;
}

// Initialize proxy client with selected provider
$groq = new GroqProxy($provider['api_key'], $provider['base_url']);

// Increment request count
$db->query("UPDATE providers SET total_requests = total_requests + 1 WHERE id = ?", [$provider['id']]);

// Route the request
$uri = $_SERVER['REQUEST_URI'];
$method = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input'), true);

$path = parse_url($uri, PHP_URL_PATH);
// Buang prefix folder + /api/v1 (mis. /apikeybot/api/v1/models -> /models)
$path = preg_replace('#^.*?/api/v1#', '', $path);
$path = preg_replace('#\.php$#', '', $path);

$response = null;

// Route: POST /chat/completions
if ($path === '/chat/completions' && $method === 'POST') {
    $model = $body['model'] ?? $provider['default_model'];
    $messages = $body['messages'] ?? [];
    $options = array_diff_key($body, array_flip(['model', 'messages']));
    // Proxy ini membaca jawaban sebagai JSON utuh. Mode streaming membuat jawaban
    // provider tidak terbaca (klien menerima "null") dan pemakaian token tidak tercatat.
    unset($options['stream'], $options['stream_options']);
    $response = $groq->chatCompletions($model, $messages, $options);

    if (isset($response['data']['usage'])) {
        $usage = $response['data']['usage'];
        $totalTokens = $usage['total_tokens'] ?? 0;
        $db->insert('usage_logs', [
            'user_id'           => $tokenData['uid'],
            'token_id'          => $tokenData['id'],
            'provider_id'       => $provider['id'],
            'model'             => $model,
            'prompt_tokens'     => $usage['prompt_tokens'] ?? 0,
            'completion_tokens' => $usage['completion_tokens'] ?? 0,
            'total_tokens'      => $totalTokens,
        ]);
        $db->query("UPDATE providers SET total_tokens = total_tokens + ? WHERE id = ?", [$totalTokens, $provider['id']]);
    }
}

// Route: POST /completions
elseif ($path === '/completions' && $method === 'POST') {
    $model = $body['model'] ?? $provider['default_model'];
    $prompt = $body['prompt'] ?? '';
    $options = array_diff_key($body, array_flip(['model', 'prompt']));
    unset($options['stream'], $options['stream_options']);
    $response = $groq->completions($model, $prompt, $options);

    if (isset($response['data']['usage'])) {
        $usage = $response['data']['usage'];
        $totalTokens = $usage['total_tokens'] ?? 0;
        $db->insert('usage_logs', [
            'user_id'           => $tokenData['uid'],
            'token_id'          => $tokenData['id'],
            'provider_id'       => $provider['id'],
            'model'             => $model,
            'prompt_tokens'     => $usage['prompt_tokens'] ?? 0,
            'completion_tokens' => $usage['completion_tokens'] ?? 0,
            'total_tokens'      => $totalTokens,
        ]);
        $db->query("UPDATE providers SET total_tokens = total_tokens + ? WHERE id = ?", [$totalTokens, $provider['id']]);
    }
}

// Route: GET /models
elseif ($path === '/models' && $method === 'GET') {
    $response = $groq->listModels();
}

// Route: POST /files
elseif ($path === '/files' && $method === 'POST') {
    if (isset($_FILES['file'])) {
        $purpose = $_POST['purpose'] ?? 'batch';
        $response = $groq->uploadFile($_FILES['file']['tmp_name'], $purpose);
    } else {
        http_response_code(400);
        echo json_encode([
            'error' => ['message' => 'No file provided', 'type' => 'invalid_request_error']
        ]);
        exit;
    }
}

// Route: GET /files
elseif ($path === '/files' && $method === 'GET') {
    $response = $groq->listFiles();
}

// Route: DELETE /files/{id}
elseif (preg_match('#/files/(.+)#', $path, $matches) && $method === 'DELETE') {
    $fileId = $matches[1];
    $response = $groq->deleteFile($fileId);
}

// 404
else {
    http_response_code(404);
    echo json_encode([
        'error' => [
            'message' => "Endpoint not found: {$method} {$path}",
            'type' => 'invalid_request_error',
        ]
    ]);
    exit;
}

if ($response && (int) $response['status'] === 0) {
    http_response_code(502);
    echo json_encode(['error' => [
        'message' => 'Provider AI tidak bisa dihubungi (cek Base URL / API key provider di Admin).',
        'type' => 'server_error',
    ]]);
} elseif ($response && $response['data'] === null) {
    http_response_code(502);
    echo json_encode(['error' => [
        'message' => 'Jawaban provider AI tidak bisa dibaca (HTTP ' . (int) $response['status'] . '). Coba lagi sebentar.',
        'type'    => 'server_error',
    ]]);
} elseif ($response) {
    http_response_code((int) $response['status']);
    echo json_encode($response['data']);
} else {
    http_response_code(500);
    echo json_encode([
        'error' => ['message' => 'Internal server error', 'type' => 'server_error']
    ]);
}
