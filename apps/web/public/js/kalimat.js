/*
 * Penghitung kalimat untuk petunjuk langsung di layar Jelaskan. Pembandingnya di server adalah
 * App\Support\SentenceCounter; keduanya diuji dengan berkas yang sama (tests/fixtures/kalimat.json).
 * Heuristik: kode di antara backtick, titik di dalam kata (config.php, 1.5), dan beberapa singkatan tidak
 * mengakhiri kalimat, dan potongan dengan kurang dari dua kata bukan kalimat.
 */
(function (root, factory) {
  if (typeof module === "object" && module.exports) module.exports = factory();
  else root.KancilKalimat = factory();
})(typeof self !== "undefined" ? self : this, function () {
  var LIMITS = { minSentences: 3, warnAbove: 5, minChars: 60, maxChars: 1200 };
  var DOT = "";

  function count(text) {
    var t = String(text)
      .replace(/`[^`]*`/gu, " kode ")
      .replace(/\s+/gu, " ")
      .trim();
    if (t === "") return 0;

    t = t.replace(/\b(dll|dsb|dst|dkk|mis|yg|dg|tsb|spt|no|hlm|sdr|ttg)\./giu, "$1" + DOT);
    t = t.replace(/(?<=[\p{L}\p{N}])\.(?=[\p{L}\p{N}])/gu, DOT);

    var n = 0;
    t.split(/[.!?…]+(?:\s+|$)/u).forEach(function (segment) {
      var words = segment.match(/[\p{L}\p{N}]+/gu);
      if (words && words.length >= 2) n++;
    });
    return n;
  }

  return { count: count, LIMITS: LIMITS };
});
