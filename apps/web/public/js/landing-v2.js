/*
 * Landing publik (identitas v2): menu aktif mengikuti scroll, mega-menu Tantangan, dan hamburger.
 * Tidak ada animasi di sini (itu tahap D4) dan tidak menyimpan apa pun di storage peramban.
 */
(function () {
  var nav = document.querySelector("[data-nav]");
  if (!nav) return;

  var burger = nav.querySelector("[data-nav-toggle]");
  var megaBtn = nav.querySelector("[data-mega-toggle]");
  var mega = nav.querySelector("[data-mega]");
  var narrow = window.matchMedia("(max-width: 859px)");

  function setMega(open, returnFocus) {
    if (!megaBtn || !mega) return;
    megaBtn.setAttribute("aria-expanded", open ? "true" : "false");
    mega.setAttribute("data-open", open ? "true" : "false");
    if (!open && returnFocus) megaBtn.focus();
  }

  function setNav(open, returnFocus) {
    if (!burger) return;
    nav.setAttribute("data-open", open ? "true" : "false");
    burger.setAttribute("aria-expanded", open ? "true" : "false");
    burger.setAttribute("aria-label", open ? "Tutup menu" : "Buka menu");
    if (!open) setMega(false, false);
    if (!open && returnFocus) burger.focus();
  }

  if (megaBtn) {
    megaBtn.addEventListener("click", function () {
      setMega(megaBtn.getAttribute("aria-expanded") !== "true", false);
    });
  }
  if (burger) {
    burger.addEventListener("click", function () {
      setNav(burger.getAttribute("aria-expanded") !== "true", false);
    });
  }

  document.addEventListener("keydown", function (ev) {
    if (ev.key !== "Escape") return;
    if (megaBtn && megaBtn.getAttribute("aria-expanded") === "true") {
      setMega(false, true);
    } else if (burger && burger.getAttribute("aria-expanded") === "true") {
      setNav(false, true);
    }
  });

  document.addEventListener("click", function (ev) {
    if (!nav.contains(ev.target)) {
      setMega(false, false);
      if (narrow.matches) setNav(false, false);
      return;
    }
    if (ev.target.closest("[data-mega-item]")) setMega(false, false);
    if (
      narrow.matches &&
      ev.target.closest("a.v2-nav__link, .v2-nav__login, .v2-nav__cta, [data-mega-item]")
    ) {
      setNav(false, false);
    }
  });

  narrow.addEventListener("change", function () {
    setNav(false, false);
  });

  // Menu aktif: bagian yang memotong garis tengah layar.
  var links = Array.prototype.slice.call(nav.querySelectorAll("[data-spy]"));
  var sections = links
    .map(function (el) {
      return document.getElementById(el.getAttribute("data-spy"));
    })
    .filter(Boolean);

  function markActive(id) {
    links.forEach(function (el) {
      if (el.getAttribute("data-spy") === id) el.setAttribute("aria-current", "location");
      else el.removeAttribute("aria-current");
    });
  }

  if ("IntersectionObserver" in window && sections.length) {
    var io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) markActive(en.target.id);
        });
      },
      { rootMargin: "-45% 0px -50% 0px", threshold: 0 },
    );
    sections.forEach(function (el) {
      io.observe(el);
    });
  }
  markActive("beranda");
})();
