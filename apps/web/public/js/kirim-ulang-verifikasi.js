/*
 * Turns the "minta tautan baru" phrase of the EMAIL_NOT_VERIFIED login error into a button that
 * calls POST /api/auth/resend-verification. The endpoint answers the same for every address,
 * so nothing here reveals whether an account exists.
 */
(function () {
  var PHRASE = "minta tautan baru";

  function postResend(email) {
    return fetch("/api/auth/resend-verification", {
      method: "POST",
      headers: { "content-type": "application/json", "x-requested-with": "XMLHttpRequest" },
      body: JSON.stringify({ email: email }),
    }).then(function (res) {
      return res.json().catch(function () { return {}; });
    });
  }

  /**
   * @param {HTMLElement} textEl  element that holds the error text
   * @param {object} data         parsed login response ({ code, message })
   * @param {string} email        address typed in the login form
   */
  function render(textEl, data, email) {
    if (!textEl) return;
    var message = String((data && data.message) || "");
    if (!data || data.code !== "EMAIL_NOT_VERIFIED" || !email) {
      textEl.textContent = message;
      return;
    }

    var idx = message.lastIndexOf(PHRASE);
    var head = idx >= 0 ? message.slice(0, idx) : message + " ";
    var tail = idx >= 0 ? message.slice(idx + PHRASE.length) : "";

    var button = document.createElement("button");
    button.type = "button";
    button.textContent = PHRASE;
    button.setAttribute("data-testid", "resend-verification");
    button.style.cssText =
      "background:none;border:0;padding:0;font:inherit;color:inherit;text-decoration:underline;cursor:pointer;";

    textEl.textContent = "";
    textEl.appendChild(document.createTextNode(head));
    textEl.appendChild(button);
    textEl.appendChild(document.createTextNode(tail));

    button.addEventListener("click", function () {
      button.disabled = true;
      button.style.cursor = "default";
      button.textContent = "mengirim...";
      // The box keeps its "ditolak" label, so the answer follows the reason for the refusal.
      var reason = message.split(". ")[0] + ". ";
      postResend(email)
        .then(function (body) {
          textEl.textContent =
            reason + ((body && body.message) || "Permintaan tidak dapat diproses. Coba lagi beberapa saat.");
        })
        .catch(function () {
          textEl.textContent = reason + "Tidak dapat menghubungi peladen. Coba lagi beberapa saat.";
        });
    });
  }

  window.RetazVerifikasi = { render: render };
})();
