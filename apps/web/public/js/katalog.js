/*
 * Katalog tantangan: saringan tingkat dan status bekerja bersama. Tanpa JS semua baris tetap tampil.
 * Menyaring hanya menyembunyikan baris di peramban; data kemajuan dihitung dan dikirim oleh server.
 */
(function () {
  var level = document.getElementById("filter-skill-level");
  var status = document.getElementById("filter-status");
  var rows = document.querySelectorAll("[data-challenge-row]");
  var empty = document.getElementById("filtered-empty-state");
  if (!level || !status) return;

  function apply() {
    var shown = 0;
    rows.forEach(function (row) {
      var okLevel = level.value === "ALL" || row.getAttribute("data-skill-level") === level.value;
      var okStatus = status.value === "ALL" || row.getAttribute("data-status") === status.value;
      var visible = okLevel && okStatus;
      row.hidden = !visible;
      if (visible) shown++;
    });
    if (empty) empty.hidden = shown !== 0;
  }

  var mine = document.querySelector("[data-pl-tingkat-saya]");
  if (mine) {
    mine.addEventListener("click", function () {
      var want = mine.getAttribute("data-tingkat");
      level.value = Array.prototype.some.call(level.options, function (o) { return o.value === want; }) ? want : "ALL";
      apply();
    });
  }

  level.addEventListener("change", apply);
  status.addEventListener("change", apply);
})();
