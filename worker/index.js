/* AI Office di Cloudflare (Worker: wrangler.jsonc → worker/index.js; Pages drag & drop: disalin sebagai site/_worker.js di zip unggahan).
   - Semua file situs dilayani apa adanya (env.ASSETS).
   - /api/proxy/<host>/<path> meneruskan panggilan AI ke provider yang menolak panggilan langsung dari browser (CORS).
     Hanya host di daftar ALLOW, hanya dari halaman situs ini sendiri, tanpa menyimpan apa pun. */
const ALLOW = new Set([
  "integrate.api.nvidia.com", "api.puter.com", "api.llama.com", "api.cerebras.ai", "api.sambanova.ai", "router.huggingface.co",
  "api.together.xyz", "api.cohere.ai", "api.z.ai", "open.bigmodel.cn", "api.mistral.ai", "api.deepseek.com", "api.groq.com",
  "openrouter.ai", "generativelanguage.googleapis.com", "api.openai.com"
]);
const PASS = ["authorization", "content-type", "accept", "http-referer", "x-title", "x-goog-api-key"];

export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    if (url.pathname.startsWith("/api/proxy/")) return proxy(request, url);
    if (url.pathname === "/manifest.xml") return manifest(url, env);
    if (url.pathname === "/download/AIOffice-Setup.exe") return installer(url, env);
    return env.ASSETS.fetch(request);
  }
};

/* Manifest selalu memakai alamat situs ini (nama proyek Cloudflare apa pun) */
async function manifest(url, env) {
  const r = await env.ASSETS.fetch(new Request(url.origin + "/manifest.xml"));
  if (!r.ok) return r;
  let xml = await r.text();
  const m = xml.match(/<AppDomain>([^<]+)<\/AppDomain>/);
  if (m && m[1] !== url.origin) xml = xml.split(m[1]).join(url.origin);
  return new Response(xml, { headers: { "content-type": "application/xml; charset=utf-8", "cache-control": "no-cache", "x-content-type-options": "nosniff" } });
}

/* Installer: tempelkan "AIOHOST:<alamat situs>" di 256 byte terakhir; installer membacanya sendiri */
async function installer(url, env) {
  const r = await env.ASSETS.fetch(new Request(url.origin + "/download/AIOffice-Setup.exe"));
  if (!r.ok) return r;
  const exe = new Uint8Array(await r.arrayBuffer());
  const tail = new Uint8Array(256).fill(32);
  const tag = new TextEncoder().encode("AIOHOST:" + url.origin + "\n");
  tail.set(tag.subarray(0, 256));
  const out = new Uint8Array(exe.length + 256);
  out.set(exe); out.set(tail, exe.length);
  return new Response(out, { headers: { "content-type": "application/octet-stream", "content-disposition": 'attachment; filename="AIOffice-Setup.exe"', "cache-control": "no-cache", "x-content-type-options": "nosniff" } });
}

async function proxy(request, url) {
  if (request.method === "OPTIONS") return new Response(null, { status: 204 });
  const origin = request.headers.get("Origin"), ref = request.headers.get("Referer") || "";
  const own = origin ? origin === url.origin : ref.startsWith(url.origin + "/");
  if (!own) return new Response("Forbidden", { status: 403 });
  const rest = url.pathname.slice("/api/proxy/".length);
  const host = rest.split("/")[0];
  if (!ALLOW.has(host)) return new Response("Host tidak diizinkan", { status: 403 });
  const headers = new Headers();
  for (const k of PASS) { const v = request.headers.get(k); if (v) headers.set(k, v); }
  const init = { method: request.method, headers, redirect: "follow" };
  if (!["GET", "HEAD"].includes(request.method)) init.body = request.body;
  let r;
  try { r = await fetch("https://" + rest + url.search, init); }
  catch (e) { return new Response(JSON.stringify({ error: { message: "Proxy gagal menghubungi " + host } }), { status: 502, headers: { "content-type": "application/json", "x-aioffice-proxy": "1" } }); }
  const out = new Headers(r.headers);
  out.delete("set-cookie"); out.set("cache-control", "no-store"); out.set("x-aioffice-proxy", "1");
  return new Response(r.body, { status: r.status, headers: out });
}
