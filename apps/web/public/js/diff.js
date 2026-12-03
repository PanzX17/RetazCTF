/*
 * Pembuat unified diff untuk layar Perbaiki. Mahasiswa mengedit kode, dan peramban membuat diff dari
 * perbedaan kode awal dan hasil edit, sehingga mahasiswa tidak perlu menulis diff dengan tangan.
 *
 * Fungsi murni tanpa DOM: dapat dipakai di peramban (window.KancilDiff) dan diuji di Node (module.exports).
 * Diff yang dihasilkan memakai konteks 3 baris dan header hunk yang selalu konsisten, dan diterima oleh
 * validatePatchDiff dan applyUnifiedDiff di packages/shared.
 */
(function (root, factory) {
  if (typeof module === "object" && module.exports) module.exports = factory();
  else root.KancilDiff = factory();
})(typeof self !== "undefined" ? self : this, function () {
  var CONTEXT = 3;
  var MAX_CELLS = 4000000; // batas ukuran tabel LCS (sekitar 2000 x 2000 baris)
  var LIMITS = { maxLines: 100, maxBytes: 10 * 1024 };

  function splitLines(text) {
    return String(text).split(/\r?\n/);
  }

  /** Daftar operasi: { t: " " | "-" | "+", s: teks }, atau null bila berkas terlalu besar. */
  function operations(a, b) {
    var n = a.length;
    var m = b.length;

    var head = 0;
    while (head < n && head < m && a[head] === b[head]) head++;
    var tail = 0;
    while (tail < n - head && tail < m - head && a[n - 1 - tail] === b[m - 1 - tail]) tail++;

    var A = a.slice(head, n - tail);
    var B = b.slice(head, m - tail);
    if (A.length * B.length > MAX_CELLS) return null;

    var width = B.length + 1;
    var table = new Uint16Array((A.length + 1) * width);
    for (var i = A.length - 1; i >= 0; i--) {
      for (var j = B.length - 1; j >= 0; j--) {
        table[i * width + j] =
          A[i] === B[j]
            ? table[(i + 1) * width + j + 1] + 1
            : Math.max(table[(i + 1) * width + j], table[i * width + j + 1]);
      }
    }

    var ops = [];
    var k;
    for (k = 0; k < head; k++) ops.push({ t: " ", s: a[k] });
    i = 0;
    j = 0;
    while (i < A.length && j < B.length) {
      if (A[i] === B[j]) {
        ops.push({ t: " ", s: A[i] });
        i++;
        j++;
      } else if (table[(i + 1) * width + j] >= table[i * width + j + 1]) {
        ops.push({ t: "-", s: A[i] });
        i++;
      } else {
        ops.push({ t: "+", s: B[j] });
        j++;
      }
    }
    while (i < A.length) ops.push({ t: "-", s: A[i++] });
    while (j < B.length) ops.push({ t: "+", s: B[j++] });
    for (k = n - tail; k < n; k++) ops.push({ t: " ", s: a[k] });
    return ops;
  }

  /**
   * @param {string} file     jalur berkas, misalnya "src/dokumen.php"
   * @param {string} original kode awal
   * @param {string} edited   kode hasil edit
   * @returns {string} unified diff, "" bila tidak ada perubahan, atau null bila berkas terlalu besar
   */
  function unifiedDiff(file, original, edited) {
    var ops = operations(splitLines(original), splitLines(edited));
    if (ops === null) return null;

    var changes = [];
    var consumedA = [0];
    var consumedB = [0];
    ops.forEach(function (op, idx) {
      if (op.t !== " ") changes.push(idx);
      consumedA.push(consumedA[idx] + (op.t === "+" ? 0 : 1));
      consumedB.push(consumedB[idx] + (op.t === "-" ? 0 : 1));
    });
    if (changes.length === 0) return "";

    // Gabungkan perubahan yang jaraknya paling banyak dua kali konteks menjadi satu hunk.
    var groups = [];
    var from = changes[0];
    var to = changes[0];
    for (var c = 1; c < changes.length; c++) {
      if (changes[c] - to <= 2 * CONTEXT) {
        to = changes[c];
      } else {
        groups.push([from, to]);
        from = changes[c];
        to = changes[c];
      }
    }
    groups.push([from, to]);

    var out = ["--- a/" + file, "+++ b/" + file];
    groups.forEach(function (g) {
      var start = Math.max(0, g[0] - CONTEXT);
      var end = Math.min(ops.length - 1, g[1] + CONTEXT);
      var origCount = 0;
      var newCount = 0;
      var body = [];
      for (var x = start; x <= end; x++) {
        if (ops[x].t !== "+") origCount++;
        if (ops[x].t !== "-") newCount++;
        body.push(ops[x].t + ops[x].s);
      }
      // Hunk yang tidak punya baris asli (atau baru) memakai nomor baris sebelumnya, sesuai konvensi unified diff.
      var origStart = origCount > 0 ? consumedA[start] + 1 : consumedA[start];
      var newStart = newCount > 0 ? consumedB[start] + 1 : consumedB[start];
      out.push("@@ -" + origStart + "," + origCount + " +" + newStart + "," + newCount + " @@");
      Array.prototype.push.apply(out, body);
    });
    return out.join("\n") + "\n";
  }

  /** Statistik diff memakai cara hitung yang sama dengan validatePatchDiff (baris dan byte). */
  function summarize(diff) {
    var added = 0;
    var removed = 0;
    String(diff)
      .split(/\r?\n/)
      .forEach(function (line) {
        if (line.indexOf("+++") === 0 || line.indexOf("---") === 0) return;
        if (line.charAt(0) === "+") added++;
        else if (line.charAt(0) === "-") removed++;
      });
    return {
      added: added,
      removed: removed,
      lines: String(diff).split(/\r?\n/).length,
      bytes: new TextEncoder().encode(String(diff)).length
    };
  }

  return { unifiedDiff: unifiedDiff, summarize: summarize, LIMITS: LIMITS };
});
