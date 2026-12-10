/*
 * Halaman Belajar: saringan tingkat untuk daftar modul. Tanpa JS semua modul tetap tampil.
 * Menyaring hanya menyembunyikan kartu di peramban; tidak ada data yang dikirim atau disimpan.
 */
(function () {
  var buttons = document.querySelectorAll("[data-filter-tingkat]");
  var cards = document.querySelectorAll("[data-modul-tingkat]");
  var empty = document.getElementById("modul-kosong");
  if (!buttons.length) return;

  buttons.forEach(function (btn) {
    btn.addEventListener("click", function () {
      var want = btn.getAttribute("data-filter-tingkat");
      var shown = 0;
      buttons.forEach(function (b) {
        b.setAttribute("aria-pressed", b === btn ? "true" : "false");
      });
      cards.forEach(function (card) {
        var visible = want === "semua" || card.getAttribute("data-modul-tingkat") === want;
        card.hidden = !visible;
        if (visible) shown++;
      });
      if (empty) empty.hidden = shown !== 0;
    });
  });
})();
