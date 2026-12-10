/*
 * Profil: pergantian tab (tanpa memuat ulang halaman) dan penyimpanan data diri lewat /api/profile/update.
 * Panel disembunyikan dengan atribut hidden; tanpa JS, tab yang dipilih server tetap tampil.
 */
(function () {
  var buttons = document.querySelectorAll(".pf-tab__btn");
  var panes = document.querySelectorAll(".pf-pane");

  function switchTab(tabId) {
    buttons.forEach(function (btn) {
      var on = btn.getAttribute("data-tab") === tabId;
      btn.classList.toggle("active", on);
      btn.setAttribute("aria-selected", on ? "true" : "false");
    });
    panes.forEach(function (pane) {
      pane.hidden = pane.id !== "tab-pane-" + tabId;
    });
    if (window.history && window.history.replaceState) {
      window.history.replaceState({}, "", window.location.pathname + "?tab=" + tabId);
    }
  }

  buttons.forEach(function (btn) {
    btn.addEventListener("click", function () {
      switchTab(btn.getAttribute("data-tab"));
    });
  });

  var form = document.getElementById("profile-update-form");
  if (!form) return;

  form.addEventListener("submit", async function (e) {
    e.preventDefault();
    var btn = document.getElementById("profile-save-btn");
    var fb = document.getElementById("profile-feedback-box");

    function show(ok, text) {
      fb.hidden = false;
      fb.classList.toggle("pf-umpan--galat", !ok);
      fb.textContent = text;
    }

    btn.disabled = true;
    try {
      var res = await fetch("/api/profile/update", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          fullName: document.getElementById("prof-fullname").value,
          profession: document.getElementById("prof-profession").value,
          researchConsent: document.getElementById("prof-consent").checked,
        }),
      });
      var data = await res.json();
      if (res.ok && data.ok) {
        show(true, data.message || "Perubahan profil berhasil disimpan.");
        setTimeout(function () {
          fb.hidden = true;
        }, 4000);
      } else {
        show(false, data.message || "Gagal menyimpan profil.");
      }
    } catch (err) {
      show(false, "Terjadi kesalahan jaringan saat menyimpan profil.");
    } finally {
      btn.disabled = false;
    }
  });
})();
