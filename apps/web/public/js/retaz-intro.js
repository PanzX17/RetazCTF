/*
 * Intro RetazCTF. Satu mesin keadaan (load -> lock -> wipe) dengan dua varian:
 *  - "penuh":   akses pertama ke landing, sekali per sesi (sessionStorage "retaz_intro_shown").
 *  - "singkat": setelah login berhasil (penanda sessionStorage "retaz_masuk" yang dipasang
 *               auth-modal hanya bila peladen menjawab ok), maksimal sekitar 1,5 detik.
 * Keduanya diakhiri event "retaz:ready", yang memicu animasi masuk konten ([data-reveal]).
 * Navigasi biasa tidak memutar apa pun. prefers-reduced-motion: tidak ada loader sama sekali.
 * Yang disimpan di sessionStorage hanya dua penanda boolean, tanpa data pengguna.
 */
(function () {
  "use strict";

  var KEY_SHOWN = "retaz_intro_shown";
  var KEY_LOGIN = "retaz_masuk";
  var html = document.documentElement;
  var script = document.currentScript;

  // Outline geometry in the 64-unit logo viewBox: stub = 2*sqrt(2), side = 29*sqrt(2).
  var OUTLINE_STUB = 2 * Math.SQRT2;
  var OUTLINE_SIDE = 29 * Math.SQRT2;

  var VARIAN = {
    penuh: {
      startP: 0,
      minTime: 2.6,
      waitForLoad: true,
      rate: 3.4,
      lockMs: 650,
      wipeMs: 950,
    },
    singkat: {
      startP: 70,
      minTime: 0.25,
      waitForLoad: false,
      rate: 9,
      lockMs: 250,
      wipeMs: 500,
    },
  };

  function store() {
    try {
      var s = window.sessionStorage;
      s.setItem("retaz_uji", "1");
      s.removeItem("retaz_uji");
      return s;
    } catch (e) {
      return null;
    }
  }

  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ---------- Animasi masuk konten, dipicu oleh retaz:ready ---------- */
  // Harus sama dengan daftar di /css/retaz-intro.css (html.retaz-tunggu ...).
  // Panel admin punya animasi masuk sendiri (/js/admin-motion.js) dan tidak memakai daftar ini.
  var REVEAL_TARGETS = ".v2-nav-wrap, .v2-side, #main-content > *, [data-reveal]";

  function markReveal() {
    if (document.querySelector(".admin-app-wrapper")) return;
    var list = document.querySelectorAll(REVEAL_TARGETS);
    for (var i = 0; i < list.length; i++) {
      list[i].setAttribute("data-reveal", "");
      list[i].style.setProperty("--reveal-i", String(Math.min(i, 12)));
    }
  }

  document.addEventListener("retaz:ready", function () {
    markReveal();
    html.classList.remove("retaz-tunggu");
    html.classList.add("retaz-siap");
  });

  /* ---------- Markup loader (statis, tanpa data pengguna) ---------- */
  var MARKUP =
    '<svg id="curtain" aria-hidden="true"><defs>' +
    '<pattern id="retaz-grid" width="56" height="56" patternUnits="userSpaceOnUse"><path d="M56 0H0V56" fill="none" stroke="#0E1A2E" stroke-width="1"/></pattern>' +
    '<pattern id="retaz-lines" width="4" height="4" patternUnits="userSpaceOnUse"><rect width="4" height="1" fill="rgba(0,0,0,.28)"/></pattern>' +
    '<radialGradient id="retaz-vig" cx="50%" cy="50%" r="75%"><stop offset="55%" stop-color="#000" stop-opacity="0"/><stop offset="100%" stop-color="#000" stop-opacity=".65"/></radialGradient>' +
    '<mask id="retaz-mask"><rect width="100%" height="100%" fill="#fff"/><polygon id="hole" fill="#000" points="0,0 0,0 0,0"/></mask>' +
    '</defs><g mask="url(#retaz-mask)">' +
    '<rect width="100%" height="100%" fill="#060B14"/><rect width="100%" height="100%" fill="url(#retaz-grid)"/>' +
    '<rect width="100%" height="100%" fill="url(#retaz-vig)"/><rect width="100%" height="100%" fill="url(#retaz-lines)"/>' +
    '</g><polygon id="edge" fill="none" stroke="#06B6D4" stroke-linejoin="miter" opacity="0" points="0,0 0,0 0,0"/></svg>' +
    '<div class="scan"></div>' +
    '<i class="corner tl"></i><i class="corner tr"></i><i class="corner bl"></i><i class="corner br"></i>' +
    '<div class="hud tl">RETAZ // BOOT</div><div class="hud tr" id="clock">T+00.00s</div>' +
    '<div class="hud bl">node.split &nbsp;gap=4</div>' +
    '<div id="stage"><div id="logo"><svg viewBox="0 0 64 64" aria-hidden="true"><defs><g id="retaz-mark">' +
    '<polygon points="32,3 61,32 32,61 3,32" fill="none" stroke="currentColor" stroke-width="4"/>' +
    '<polygon points="32,15 49,32 15,32" fill="currentColor"/><polygon points="19,37 45,37 32,50" fill="currentColor"/>' +
    "</g></defs>" +
    // Outline = two paths drawn from the apex in opposite directions toward the bottom vertex.
    // Each path starts with a short stub on the opposite edge, so the apex is a real miter join
    // (not two butt-capped ends) from the very first frame. The right path also ends with a stub
    // so the bottom vertex is a clean miter once drawing completes.
    '<g id="outline" fill="none" stroke="#06B6D4" stroke-width="4" stroke-linejoin="miter">' +
    '<path class="ol" d="M30,5 L32,3 L61,32 L32,61 L30,59" stroke-dasharray="0 1000"/>' +
    '<path class="ol" d="M34,5 L32,3 L3,32 L32,61" stroke-dasharray="0 1000"/>' +
    "</g>" +
    '<polygon id="triTop" points="32,15 49,32 15,32" fill="#00FF88" opacity="0"/>' +
    '<polygon id="triBottom" points="19,37 45,37 32,50" fill="#00FF88" opacity="0"/>' +
    '<use class="gl r" href="#retaz-mark"/><use class="gl c" href="#retaz-mark"/></svg></div>' +
    // Wordmark: satu span per huruf, --i mengatur urutan muncul.
    '<div id="wm" aria-hidden="true">' +
    "Retaz"
      .split("")
      .map(function (h, i) {
        return '<span class="huruf" style="--i:' + i + '">' + h + "</span>";
      })
      .join("") +
    '<span class="tag"><span>CTF</span></span></div></div>' +
    '<button type="button" class="lewati" data-lewati>Lewati</button>';

  /**
   * Memutar intro. opts.varian: "penuh" atau "singkat". opts.onFinish dipanggil sebelum retaz:ready.
   */
  function play(opts) {
    var cfg = VARIAN[opts.varian] || VARIAN.penuh;
    if (reduceMotion || !document.body) return false;

    var loader = document.createElement("div");
    loader.id = "loader";
    loader.setAttribute("role", "status");
    loader.setAttribute("aria-live", "polite");
    loader.setAttribute("aria-label", "Memuat RetazCTF");
    loader.setAttribute("data-varian", opts.varian);
    loader.innerHTML = MARKUP;
    html.classList.add("retaz-intro-aktif", "retaz-tunggu");
    document.body.insertBefore(loader, document.body.firstChild);

    function $(id) {
      return loader.querySelector("#" + id);
    }
    var hole = $("hole");
    var edge = $("edge");
    var curtain = $("curtain");
    var outline = $("outline");
    var outlinePaths = outline.querySelectorAll(".ol");
    var triTop = $("triTop");
    var triBot = $("triBottom");
    var clockEl = $("clock");
    var logoEl = $("logo");
    var skipBtn = loader.querySelector("[data-lewati]");

    var W = 0;
    var H = 0;
    var maxR = 0;
    var r0 = 0;
    var scale = 1;
    var cx = 0;
    var cy = 0;
    function measure() {
      W = window.innerWidth;
      H = window.innerHeight;
      curtain.setAttribute("viewBox", "0 0 " + W + " " + H);
      // Pusat wipe = pusat logo, supaya outline logo menyambung mulus jadi tepi wipe.
      var b = logoEl.getBoundingClientRect();
      scale = b.width / 64;
      r0 = 29 * scale;
      cx = b.left + b.width / 2;
      cy = b.top + b.height / 2;
      maxR = Math.max(cx, W - cx) + Math.max(cy, H - cy) + 60;
    }
    measure();
    window.addEventListener("resize", measure);

    function diamond(r) {
      return (
        cx +
        "," +
        (cy - r) +
        " " +
        (cx + r) +
        "," +
        cy +
        " " +
        cx +
        "," +
        (cy + r) +
        " " +
        (cx - r) +
        "," +
        cy
      );
    }
    function clamp(x, a, b) {
      return Math.max(a, Math.min(b, x));
    }
    function easeIO(k) {
      return k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2;
    }

    var ready = !cfg.waitForLoad || document.readyState === "complete";
    if (!ready) {
      window.addEventListener("load", function () {
        ready = true;
      });
    }

    var t0 = performance.now();
    var last = t0;
    var p = cfg.startP;
    var state = "load";
    var stateT = 0;
    var textT = 0;

    function render(pv) {
      // Outline muncul bertahap, selesai di sekitar 40%. Kedua sisi memakai progress yang sama.
      var k = Math.floor(clamp(pv / 40, 0, 1) * 14) / 14;
      var dash =
        k <= 0
          ? "0 1000"
          : k >= 1
            ? "none"
            : (OUTLINE_STUB + k * 2 * OUTLINE_SIDE).toFixed(2) + " 1000";
      for (var i = 0; i < outlinePaths.length; i++) {
        outlinePaths[i].setAttribute("stroke-dasharray", dash);
      }
      // Dua segitiga berjauhan lalu menyatu ke celah 4 unit.
      var e = Math.pow(pv / 100, 3);
      var off = 26 * (1 - e);
      var j = (1 - e) * 2.4;
      var jx = (Math.random() - 0.5) * j;
      var jy = (Math.random() - 0.5) * j;
      var vis = pv > 6 ? 1 : 0;
      triTop.setAttribute(
        "transform",
        "translate(" + jx.toFixed(2) + " " + (-off + jy).toFixed(2) + ")",
      );
      triBot.setAttribute(
        "transform",
        "translate(" + (-jx).toFixed(2) + " " + (off - jy).toFixed(2) + ")",
      );
      triTop.setAttribute("opacity", (vis * (1 - (1 - e) * 0.55 * Math.random())).toFixed(2));
      triBot.setAttribute("opacity", (vis * (1 - (1 - e) * 0.55 * Math.random())).toFixed(2));
    }

    function clock(el) {
      clockEl.textContent = "T+" + el.toFixed(2).padStart(5, "0") + "s";
    }

    function lock() {
      state = "lock";
      stateT = performance.now();
      loader.classList.add("lock", "granted");
      p = 100;
      render(100);
      triTop.setAttribute("transform", "translate(0 0)");
      triBot.setAttribute("transform", "translate(0 0)");
      triTop.setAttribute("opacity", "1");
      triBot.setAttribute("opacity", "1");
      clock((stateT - t0) / 1000);
    }

    function startWipe() {
      if (state === "wipe" || state === "done") return;
      state = "wipe";
      stateT = performance.now();
      measure();
      loader.classList.add("wipe");
      edge.setAttribute("opacity", "1");
      outline.setAttribute("opacity", "0"); // digantikan edge yang sama persis
    }

    function onKey(ev) {
      if (ev.key === "Escape") startWipe();
    }

    function finish() {
      state = "done";
      window.removeEventListener("resize", measure);
      document.removeEventListener("keydown", onKey);
      html.classList.remove("retaz-intro-aktif");
      loader.remove();
      if (typeof opts.onFinish === "function") opts.onFinish();
      document.dispatchEvent(new Event("retaz:ready"));
    }

    // Lewati: klik, atau Enter/Space (bawaan tombol), atau Escape di mana saja.
    skipBtn.addEventListener("click", startWipe);
    document.addEventListener("keydown", onKey);
    try {
      skipBtn.focus({ preventScroll: true });
    } catch (e) {
      /* fokus tidak wajib */
    }

    function tick(now) {
      var dt = Math.min(0.05, (now - last) / 1000);
      last = now;
      var el = (now - t0) / 1000;

      if (state === "load") {
        var done = ready && el > cfg.minTime;
        var target = done ? 100 : Math.max(cfg.startP, 92 * (1 - Math.exp(-el / 0.9)));
        p += (target - p) * (1 - Math.exp(-dt * (done ? cfg.rate : 5)));
        if (done && p > 99.5) {
          lock();
        } else {
          render(p);
          if (now - textT > 55) {
            textT = now;
            clock(el);
          }
        }
      } else if (state === "lock") {
        if (now - stateT > cfg.lockMs) startWipe();
      } else if (state === "wipe") {
        var k = clamp((now - stateT) / cfg.wipeMs, 0, 1);
        var r = r0 + (maxR - r0) * easeIO(k);
        var pts = diamond(r);
        hole.setAttribute("points", pts);
        edge.setAttribute("points", pts);
        edge.setAttribute("stroke-width", (4 * scale + (2 - 4 * scale) * k).toFixed(2));
        if (k > 0.85) edge.setAttribute("opacity", (1 - (k - 0.85) / 0.15).toFixed(2));
        if (k >= 1) {
          finish();
          return;
        }
      }
      window.requestAnimationFrame(tick);
    }
    render(p);
    clock(0);
    window.requestAnimationFrame(tick);
    return true;
  }

  window.RetazIntro = { play: play };

  /* ---------- Penentuan otomatis: varian mana, atau tidak sama sekali ---------- */
  var s = store();
  var mode = script ? script.getAttribute("data-intro") : "";
  // Penanda login berhasil: dari modal masuk (sessionStorage) atau dari peladen untuk login
  // Google dan TOTP admin (flash session sekali pakai, dirender sebagai data-retaz-masuk).
  var fromServer = script !== null && script.getAttribute("data-retaz-masuk") === "1";
  var loginPending = fromServer || (s !== null && s.getItem(KEY_LOGIN) === "1");

  if (loginPending) {
    if (s !== null) s.removeItem(KEY_LOGIN);
    play({
      varian: "singkat",
      onFinish: function () {
        if (s !== null) s.setItem(KEY_SHOWN, "1");
      },
    });
  } else if (mode === "penuh" && s !== null && s.getItem(KEY_SHOWN) !== "1") {
    // Tanpa sessionStorage intro tidak diputar, karena tidak bisa dijamin hanya sekali per sesi.
    play({
      varian: "penuh",
      onFinish: function () {
        s.setItem(KEY_SHOWN, "1");
      },
    });
  }
})();
