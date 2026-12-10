/*
 * Dialog "Masuk token kelas": buka, tutup, dan kirim token ke /api/classes/join-by-token.
 * window.openJoinTokenModal dan window.closeJoinTokenModal tetap tersedia untuk tombol di halaman lain.
 */
(function () {
  var modal = document.getElementById("quick-join-token-modal");
  if (!modal) return;

  window.openJoinTokenModal = function () {
    modal.classList.add("is-open");
    modal.setAttribute("aria-hidden", "false");
    var input = document.getElementById("modal-join-token-input");
    if (input) setTimeout(function () { input.focus(); }, 50);
  };

  window.closeJoinTokenModal = function () {
    modal.classList.remove("is-open");
    modal.setAttribute("aria-hidden", "true");
  };

  modal.addEventListener("click", function (e) {
    if (e.target === modal) window.closeJoinTokenModal();
  });
  modal.querySelectorAll("[data-tutup-token]").forEach(function (b) {
    b.addEventListener("click", window.closeJoinTokenModal);
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && modal.classList.contains("is-open")) window.closeJoinTokenModal();
  });

  var form = document.getElementById("modal-join-token-form");
  if (!form) return;

  form.addEventListener("submit", async function (e) {
    e.preventDefault();
    var input = document.getElementById("modal-join-token-input");
    var btn = document.getElementById("modal-join-submit-btn");
    var fb = document.getElementById("modal-join-feedback");
    var token = (input.value || "").trim();
    if (!token) return;

    function show(ok, text) {
      fb.hidden = false;
      fb.classList.toggle("tk-umpan--galat", !ok);
      fb.textContent = text;
    }

    btn.disabled = true;
    try {
      var res = await fetch("/api/classes/join-by-token", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ joinToken: token }),
      });
      var data = await res.json();
      if (res.ok && data.ok) {
        show(true, "Berhasil bergabung ke kelas. Mengalihkan ke profil.");
        setTimeout(function () {
          window.location.href = "/profil?tab=leaderboard";
        }, 1000);
      } else {
        show(false, data.message || "Token kelas tidak valid atau sudah kedaluwarsa.");
      }
    } catch (err) {
      show(false, "Koneksi gagal saat memvalidasi token.");
    } finally {
      btn.disabled = false;
    }
  });
})();
