/*
 * Gerak panel admin: animasi masuk bertahap, angka statistik yang menghitung naik, dan sidebar
 * ciut/perluas. Murni tampilan. Bila intro RetazCTF sedang diputar (kelas retaz-tunggu), animasi
 * menunggu event retaz:ready. prefers-reduced-motion: semua langsung tampil final.
 * Yang disimpan di localStorage hanya bendera boolean sidebar ciut, tanpa data pengguna.
 */
(function () {
  "use strict";

  var html = document.documentElement;
  var reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var KEY_SIDE = "admin-side-ciut";
  var STEP_MS = 60;

  /* ---------- Sidebar ciut/perluas ---------- */
  var toggle = document.querySelector("[data-admin-side-toggle]");
  if (toggle) {
    var sync = function () {
      var ciut = html.getAttribute("data-admin-side") === "ciut";
      toggle.setAttribute("aria-expanded", ciut ? "false" : "true");
      toggle.setAttribute("aria-label", ciut ? "Perluas sidebar" : "Ciutkan sidebar");
    };
    sync();
    toggle.addEventListener("click", function () {
      var ciut = html.getAttribute("data-admin-side") !== "ciut";
      if (ciut) html.setAttribute("data-admin-side", "ciut");
      else html.removeAttribute("data-admin-side");
      try {
        localStorage.setItem(KEY_SIDE, ciut ? "1" : "0");
      } catch (e) {
        /* tanpa penyimpanan: keadaan berlaku untuk halaman ini saja */
      }
      sync();
    });
  }

  /* ---------- Urutan animasi masuk ---------- */
  function isGrid(el) {
    var d = window.getComputedStyle(el).display;
    return (d === "grid" || d === "inline-grid") && el.children.length > 1;
  }

  // Urutan: sidebar dan bar atas, lalu isi utama dari atas ke bawah. Grid (kartu statistik,
  // dua kartu bawah) dipecah per kartu agar masing-masing muncul bergantian.
  function targets() {
    var list = [];
    var side = document.querySelector(".admin-sidebar");
    var top = document.querySelector(".admin-topbar");
    if (side) list.push([side, 0]);
    if (top) list.push([top, 0]);
    var main = document.querySelector(".admin-main");
    var i = 1;
    if (main) {
      Array.prototype.forEach.call(main.children, function (child) {
        if (child.tagName === "SCRIPT" || child.tagName === "STYLE") return;
        if (isGrid(child)) {
          Array.prototype.forEach.call(child.children, function (card) {
            list.push([card, i++]);
          });
          child.style.opacity = "1";
        } else {
          list.push([child, i++]);
        }
      });
    }
    return list;
  }

  /* ---------- Angka statistik menghitung naik ---------- */
  function countUp(el, delayMs) {
    var finalText = el.textContent.trim();
    var digits = finalText.replace(/[^0-9]/g, "");
    if (digits === "") return;
    var target = parseInt(digits, 10);
    var sep = /\d[.,]\d{3}/.test(finalText) ? finalText.match(/\d([.,])\d{3}/)[1] : "";
    var format = function (n) {
      var s = String(n);
      return sep ? s.replace(/\B(?=(\d{3})+(?!\d))/g, sep) : s;
    };
    el.textContent = format(0);
    var DURATION = 1000;
    window.setTimeout(function () {
      var start = performance.now();
      var step = function (now) {
        var k = Math.min(1, (now - start) / DURATION);
        var eased = 1 - Math.pow(1 - k, 3);
        el.textContent = format(Math.round(target * eased));
        if (k < 1) window.requestAnimationFrame(step);
        else el.textContent = finalText;
      };
      window.requestAnimationFrame(step);
    }, delayMs);
  }

  function run() {
    if (html.classList.contains("admin-anim-jalan")) return;
    var list = targets();
    list.forEach(function (pair) {
      pair[0].setAttribute("data-masuk", "");
      pair[0].style.setProperty("--masuk-i", String(pair[1]));
    });
    html.classList.add("admin-anim-jalan");

    document.querySelectorAll("[data-hitung]").forEach(function (el) {
      var card = el.closest("[data-masuk]");
      var i = card ? Number(card.style.getPropertyValue("--masuk-i")) || 0 : 0;
      // Mulai sedikit setelah kartunya muncul.
      countUp(el, i * STEP_MS + 250);
    });
  }

  if (reduce || !html.classList.contains("admin-anim")) {
    html.classList.add("admin-anim-jalan");
    return;
  }

  if (html.classList.contains("retaz-tunggu")) {
    document.addEventListener("retaz:ready", run, { once: true });
  } else if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", run, { once: true });
  } else {
    run();
  }
})();
