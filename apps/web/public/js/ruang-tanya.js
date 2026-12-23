/*
 * Ruang Tanya: kirim pertanyaan ke Pemandu lewat /api/ruang-tanya/chat dan tampilkan balasan.
 * Isi pesan dipasang lewat textContent; tidak ada HTML dari pengguna atau model yang dirender.
 */
(function() {
  var input = document.getElementById("ruang-tanya-input");
  var sendBtn = document.getElementById("ruang-tanya-send-btn");
  var messagesBox = document.getElementById("ruang-tanya-messages");
  var emptyNotice = document.getElementById("empty-state-notice");
  var errorBox = document.getElementById("ruang-tanya-error");
  var quotaBadge = document.getElementById("quota-badge");
  var countLabel = document.getElementById("messages-count-label");

  var promptBarEl = document.getElementById("ruang-tanya-prompt-bar");
  var promptBar = promptBarEl ? window.KancilPromptBar.init(promptBarEl, {
    maxRows: 5,
    onSend: function(text) {
      handleSend(text);
    }
  }) : null;

  function scrollToBottom() {
    if (messagesBox) {
      messagesBox.scrollTop = messagesBox.scrollHeight;
    }
  }

  function appendMessage(role, content) {
    if (emptyNotice) {
      emptyNotice.hidden = true;
    }

    var bubble = document.createElement("div");
    bubble.className = "rt-gelembung " + (role === "user" ? "rt-gelembung--user" : "rt-gelembung--asisten");

    var now = new Date();
    var timeStr = (now.getHours() < 10 ? "0" : "") + now.getHours() + ":" + (now.getMinutes() < 10 ? "0" : "") + now.getMinutes();

    var header = document.createElement("div");
    header.className = "rt-gelembung__kepala";

    var sender = document.createElement("strong");
    sender.className = "rt-gelembung__nama";
    sender.textContent = role === "user" ? "Mahasiswa" : "Pemandu";

    var time = document.createElement("span");
    time.className = "rt-gelembung__waktu";
    time.textContent = timeStr;

    header.appendChild(sender);
    header.appendChild(time);

    var body = document.createElement("div");
    body.className = "rt-gelembung__isi";
    body.textContent = content;

    bubble.appendChild(header);
    bubble.appendChild(body);
    messagesBox.appendChild(bubble);
    if (countLabel) {
      countLabel.textContent = messagesBox.querySelectorAll(".rt-gelembung--user, .rt-gelembung--asisten").length + " pesan";
    }

    scrollToBottom();
  }

  var isSending = false;
  async function handleSend(promptOverride) {
    if (isSending) return;
    var prompt = (typeof promptOverride === "string" ? promptOverride : (input ? input.value : "")).trim();
    if (!prompt) return;
    isSending = true;

    if (errorBox) {
      errorBox.hidden = true;
      errorBox.textContent = "";
    }

    if (promptBar) {
      promptBar.setBusy(true);
    } else if (input) {
      input.value = "";
    }
    if (sendBtn) {
      sendBtn.disabled = true;
    }

    appendMessage("user", prompt);

    var thinkingBubble = document.createElement("div");
    thinkingBubble.className = "rt-berpikir";
    thinkingBubble.innerHTML =
      '<div class="rt-berpikir__isi">' +
        '<div class="thought-line" data-working data-open="true">' +
          '<button type="button" class="thought-line__head" data-toggle="true" aria-expanded="true">' +
            '<span class="thought-line__glyph" aria-hidden="true">' +
              '<svg width="100%" height="100%" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
                '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/>' +
              '</svg>' +
            '</span>' +
            '<span class="thought-line__label" aria-hidden="true">' +
              '<span class="thought-line__text" data-active="true">' +
                '<span class="thought-line__breath" data-shimmer="true">Pemandu menganalisis pertanyaan...</span>' +
              '</span>' +
              '<span class="thought-line__text thought-line__text--done">Menalar selama</span>' +
            '</span>' +
            '<span class="thought-line__timer" aria-hidden="true">0.0s</span>' +
            '<span class="thought-line__chevron" data-on="true" aria-hidden="true">' +
              '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' +
                '<polyline points="6 9 12 15 18 9"></polyline>' +
              '</svg>' +
            '</span>' +
            '<span class="thought-line__sr" role="status">Pemandu menganalisis pertanyaan...</span>' +
          '</button>' +
          '<div class="thought-line__trace" data-open="true" aria-hidden="false">' +
            '<div class="thought-line__fold">' +
              '<div class="thought-line__steps">' +
                '<div class="thought-line__step">' +
                  '<span class="thought-line__mark" aria-hidden="true"><i class="thought-line__pulse"></i></span>' +
                  '<span class="thought-line__step-text">Membaca pertanyaan &amp; konteks pembelajaran</span>' +
                '</div>' +
                '<div class="thought-line__step">' +
                  '<span class="thought-line__mark" aria-hidden="true"><i class="thought-line__pulse"></i></span>' +
                  '<span class="thought-line__step-text">Memeriksa kepatuhan etika &amp; batasan dual-use</span>' +
                '</div>' +
                '<div class="thought-line__step">' +
                  '<span class="thought-line__mark" aria-hidden="true"><i class="thought-line__pulse"></i></span>' +
                  '<span class="thought-line__step-text">Menyusun bimbingan sokratik bertingkat</span>' +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +
        '</div>' +
      '</div>';
    messagesBox.appendChild(thinkingBubble);
    messagesBox.scrollTop = messagesBox.scrollHeight;

    var thoughtLine = window.KancilThoughtLine
      ? window.KancilThoughtLine.init(thinkingBubble.querySelector(".thought-line"), {
          label: "Pemandu menganalisis pertanyaan...",
          doneLabel: "Menalar selama",
          steps: [
            "Membaca pertanyaan & konteks pembelajaran",
            "Memeriksa kepatuhan etika & batasan dual-use",
            "Menyusun bimbingan sokratik bertingkat"
          ],
          collapsible: true,
          collapseOnSettle: true,
          showTimer: true
        })
      : null;

    try {
      var res = await fetch("/api/ruang-tanya/chat", {
        method: "POST",
        headers: { "content-type": "application/json" },
        body: JSON.stringify({ prompt: prompt })
      });

      var data = await res.json();
      if (res.ok && data.ok) {
        if (thoughtLine) thoughtLine.settle();
        setTimeout(function() {
          thinkingBubble.remove();
          appendMessage("assistant", data.reply);
          if (data.rejected && errorBox) {
            errorBox.textContent = data.reply;
            errorBox.hidden = false;
          }
          if (quotaBadge && typeof data.remainingMessages === "number") {
            quotaBadge.textContent = "Sisa Kuota: " + data.remainingMessages + " pesan";
          }
        }, 300);
      } else {
        if (thoughtLine) thoughtLine.settle();
        setTimeout(function() {
          thinkingBubble.remove();
        }, 500);
        var errMsg = data.message || "Gagal memproses pertanyaan.";
        if (errorBox) {
          errorBox.textContent = errMsg;
          errorBox.hidden = false;
        }
      }
    } catch (err) {
      if (thoughtLine) thoughtLine.settle();
      setTimeout(function() {
        thinkingBubble.remove();
      }, 500);
      if (errorBox) {
        errorBox.textContent = "Terjadi gangguan jaringan ke peladen " + (messagesBox.getAttribute("data-nama") || "") + ".";
        errorBox.hidden = false;
      }
    } finally {
      isSending = false;
      if (promptBar) {
        promptBar.setBusy(false);
      }
      if (sendBtn) {
        sendBtn.disabled = false;
      }
      if (input) {
        input.focus();
      }
    }
  }

  if (promptBarEl) {
    promptBarEl.addEventListener("kancil:send", function(ev) {
      if (ev.detail && ev.detail.text) {
        handleSend(ev.detail.text);
      }
    });
  }

  if (sendBtn) {
    sendBtn.addEventListener("click", function() {
      if (!promptBar) handleSend();
    });
  }

  if (input) {
    input.addEventListener("keydown", function(e) {
      if (!promptBar && e.key === "Enter" && (e.ctrlKey || e.metaKey)) {
        e.preventDefault();
        handleSend();
      }
    });
  }

  scrollToBottom();
})();
