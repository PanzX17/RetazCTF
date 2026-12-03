/* global window, fetch, document */
// Booth verification helper. Calling window.ambilFlagBilik() in the page shows the booth flag.
window.ambilFlagBilik = async function () {
  const res = await fetch("/verifikasi-bilik", { headers: { "X-Kancil-Bilik": "ambil-flag" } });
  const text = await res.text();
  const box = document.createElement("pre");
  box.textContent = "Flag bilik: " + text;
  box.style.cssText = "background:#e3f1e9;padding:.8rem;white-space:pre-wrap";
  document.body.appendChild(box);
  return text;
};
