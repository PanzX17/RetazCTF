/*
 * Dashboard peserta (identitas v2): sidebar ciut dan perluas, saklar mode malam yang menandai aria-checked.
 * Satu-satunya yang disimpan di peramban adalah bendera boolean keadaan ciut (dalam try/catch);
 * tidak ada data pengguna.
 */
(function () {
  var side = document.querySelector("[data-side]");
  if (!side) return;

  var toggle = side.querySelector("[data-side-toggle]");
  var narrow = window.matchMedia("(max-width: 859px)");
  var KEY = "v2-side-collapsed";

  function setCollapsed(collapsed, persist) {
    side.setAttribute("data-collapsed", collapsed ? "true" : "false");
    toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
    toggle.setAttribute("aria-label", collapsed ? "Perluas sidebar" : "Ciutkan sidebar");
    if (persist && !narrow.matches) {
      try {
        localStorage.setItem(KEY, collapsed ? "1" : "0");
      } catch (e) {
        /* penyimpanan tidak tersedia: keadaan hanya berlaku untuk halaman ini */
      }
    }
  }

  var initial = narrow.matches;
  if (!narrow.matches) {
    try {
      initial = localStorage.getItem(KEY) === "1";
    } catch (e) {
      initial = false;
    }
  }
  setCollapsed(initial, false);

  toggle.addEventListener("click", function () {
    setCollapsed(side.getAttribute("data-collapsed") !== "true", true);
  });

  narrow.addEventListener("change", function () {
    setCollapsed(narrow.matches, false);
  });

  // Di layar sempit sidebar yang terbuka menutupi isi: Esc dan klik di luar menciutkannya.
  document.addEventListener("keydown", function (ev) {
    if (ev.key === "Escape" && narrow.matches && side.getAttribute("data-collapsed") === "false") {
      setCollapsed(true, false);
      toggle.focus();
    }
  });
  document.addEventListener("click", function (ev) {
    if (
      narrow.matches &&
      side.getAttribute("data-collapsed") === "false" &&
      !side.contains(ev.target)
    ) {
      setCollapsed(true, false);
    }
  });
})();
