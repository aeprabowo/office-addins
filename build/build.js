/* Build AI Office: transpile skrip ke EdgeHTML 18 (Office 2016/2019), buat commands.html.
   Pakai: node build/build.js   (butuh: npm i esbuild@0.24 acorn@8 fast-text-encoding@1.0.6) */
const fs = require("fs"), path = require("path");
const ROOT = path.resolve(__dirname, ".."), SRC = path.join(ROOT, "src"), OUT = path.join(ROOT, "site");
const req = (m) => require(require.resolve(m, { paths: [process.cwd(), __dirname, ROOT] }));
const esbuild = req("esbuild"), acorn = req("acorn");
const TARGET = ["edge18", "chrome70", "safari13"];

function transpileHtml(html, name) {
  let n = 0;
  const out = html.replace(/<script(\s[^>]*)?>([\s\S]*?)<\/script>/g, (all, attrs = "", code) => {
    if (/\bsrc=/.test(attrs) || /type="(application\/json|application\/ld\+json|text\/template)"/.test(attrs) || !code.trim()) return all;
    const r = esbuild.transformSync(code, { loader: "js", target: TARGET, charset: "utf8", legalComments: "none" });
    try { acorn.parse(r.code, { ecmaVersion: 2017, sourceType: "script" }); }
    catch (e) { const ln = r.code.split("\n")[e.loc.line - 1] || ""; throw new Error(`${name} skrip #${n + 1}: tidak lolos ES2017 (${e.message}) → ${ln.trim().slice(0, 160)}`); }
    n++;
    return `<script${attrs}>\n${r.code.replace(/<\/script/gi, "<\\/script")}</script>`;
  });
  return { html: out, scripts: n };
}
function injectHead(html, snippet) { return html.replace(/<head>/i, "<head>\n" + snippet); }

// 1) polyfill (+ TextEncoder/Decoder)
const te = fs.readFileSync(require.resolve("fast-text-encoding/text.min.js", { paths: [process.cwd(), __dirname, ROOT] }), "utf8");
const poly = esbuild.transformSync(fs.readFileSync(path.join(__dirname, "polyfills.src.js"), "utf8"), { target: TARGET }).code;
fs.writeFileSync(path.join(OUT, "lib", "polyfills.js"), poly + "\n" + te + "\n");
const POLY_TAG = '<script src="lib/polyfills.js"></script>';

// 2) taskpane.html + commands.html (taskpane tanpa tampilan, untuk tombol ribbon & klik kanan)
const tp = transpileHtml(fs.readFileSync(path.join(SRC, "taskpane.html"), "utf8"), "taskpane.html");
fs.writeFileSync(path.join(OUT, "taskpane.html"), injectHead(tp.html, POLY_TAG));
const headless = '<script>window.AIO_HEADLESS = true;</script>\n<style>body{display:none!important}</style>\n' + POLY_TAG;
fs.writeFileSync(path.join(OUT, "commands.html"), injectHead(tp.html.replace(/<title>[^<]*<\/title>/i, "<title>AI Office – perintah</title>"), headless));

// 3) index.html (dashboard)
const ix = transpileHtml(fs.readFileSync(path.join(SRC, "index.html"), "utf8"), "index.html");
fs.writeFileSync(path.join(OUT, "index.html"), ix.html);

// 4) pdf.js (build legacy 3.11.174) diturunkan ke ES2017 agar jalan di EdgeHTML 18
let pdfNote = "pdf.js dilewati (pdfjs-dist tidak terpasang)";
try {
  const dir = path.dirname(require.resolve("pdfjs-dist/package.json", { paths: [process.cwd(), __dirname, ROOT] }));
  for (const f of ["pdf.min.js", "pdf.worker.min.js"]) {
    const r = esbuild.transformSync(fs.readFileSync(path.join(dir, "legacy", "build", f), "utf8"), { loader: "js", target: TARGET, minify: true, legalComments: "none" });
    acorn.parse(r.code, { ecmaVersion: 2017 });
    fs.writeFileSync(path.join(OUT, "lib", f), r.code);
  }
  pdfNote = "pdf.js legacy → ES2017";
} catch (e) { if (!/Cannot find module/.test(e.message)) throw e; }
console.log(pdfNote);
console.log(`OK: taskpane.html (${tp.scripts} skrip), commands.html, index.html (${ix.scripts} skrip), lib/polyfills.js`);
