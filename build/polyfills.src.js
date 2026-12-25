/* Polyfill untuk webview lama (EdgeHTML 18 di Office 2016/2019). Tidak berpengaruh di WebView2/Chrome. */
(function () {
  window.AIO_NATIVE_TD = typeof TextDecoder !== "undefined";
  function def(o, k, v) { if (!o[k]) Object.defineProperty(o, k, { value: v, configurable: true, writable: true }); }
  def(Object, "fromEntries", function (it) { var o = {}; Array.from(it).forEach(function (p) { o[p[0]] = p[1]; }); return o; });
  def(Array.prototype, "flat", function (d) { d = d === undefined ? 1 : Math.floor(d); return d < 1 ? this.slice() : this.reduce(function (a, v) { return a.concat(Array.isArray(v) ? v.flat(d - 1) : [v]); }, []); });
  def(Array.prototype, "flatMap", function (f, t) { return this.map(f, t).flat(1); });
  def(Array.prototype, "at", function (i) { i = Math.trunc(i) || 0; if (i < 0) i += this.length; return this[i]; });
  def(String.prototype, "at", function (i) { i = Math.trunc(i) || 0; if (i < 0) i += this.length; return this.charAt(i) || undefined; });
  def(String.prototype, "trimStart", String.prototype.trimLeft || function () { return this.replace(/^\s+/, ""); });
  def(String.prototype, "trimEnd", String.prototype.trimRight || function () { return this.replace(/\s+$/, ""); });
  def(String.prototype, "replaceAll", function (a, b) { if (a instanceof RegExp) return this.replace(a, b); return this.split(a).join(typeof b === "function" ? b(a) : b); });
  def(String.prototype, "matchAll", function (re) {
    var flags = re.flags !== undefined ? re.flags : (re.global ? "g" : "") + (re.ignoreCase ? "i" : "") + (re.multiline ? "m" : "") + (re.unicode ? "u" : "") + (re.sticky ? "y" : "");
    if (flags.indexOf("g") < 0) throw new TypeError("matchAll membutuhkan regex global");
    var r = new RegExp(re.source, flags), out = [], m, s = String(this);
    while ((m = r.exec(s)) !== null) { out.push(m); if (m[0] === "") r.lastIndex++; }
    return out[Symbol.iterator]();
  });
  if (typeof Promise !== "undefined") {
    def(Promise.prototype, "finally", function (f) { return this.then(function (v) { return Promise.resolve(f()).then(function () { return v; }); }, function (e) { return Promise.resolve(f()).then(function () { throw e; }); }); });
    def(Promise, "allSettled", function (ps) { return Promise.all(Array.from(ps).map(function (p) { return Promise.resolve(p).then(function (v) { return { status: "fulfilled", value: v }; }, function (e) { return { status: "rejected", reason: e }; }); })); });
  }
  if (!window.globalThis) window.globalThis = window;
})();
