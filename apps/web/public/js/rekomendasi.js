/*
 * Mencatat klik pada saran tantangan di beranda. Navigasi tidak ditahan: tautan tetap berjalan, pencatatan
 * memakai fetch keepalive. Token CSRF ditambahkan oleh csrf.js.
 */
(function () {
  var box = document.querySelector("[data-rekomendasi]");
  var link = box && box.querySelector("[data-rekomendasi-buka]");
  if (!box || !link) return;
  link.addEventListener("click", function () {
    try {
      fetch("/api/rekomendasi/klik", {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        headers: { "content-type": "application/json", accept: "application/json" },
        body: JSON.stringify({
          challengeId: box.getAttribute("data-tantangan"),
          method: box.getAttribute("data-metode"),
        }),
      });
    } catch (e) {
      /* pencatatan gagal tidak boleh menghalangi navigasi */
    }
  });
})();
