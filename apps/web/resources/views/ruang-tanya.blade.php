@extends('layouts.base')

@section('title', 'Ruang Tanya - Pemandu '.config('identitas.nama'))

@section('body')
<div style="min-height: 100vh; display: flex; flex-direction: column; width: 100%; background-color: var(--kertas);">
  <!-- Bilah Navigasi Atas Universal -->
  @include('partials.universal-navbar', ['activeNav' => 'ruang-tanya'])

  <!-- Modal Masuk Token Kelas -->
  @include('partials.join-token-modal')

  <!-- Konten Utama Ruang Tanya -->
  <main id="main-content" style="flex: 1; width: 100%; max-width: 980px; margin: 0 auto; padding: 36px 24px 64px; display: flex; flex-direction: column; gap: 20px;">
  <div>
    <h1 class="heading-lg" style="margin-bottom: 4px;">Ruang Tanya</h1>
    <p class="text-sm text-muted" style="margin: 0;">
      Konsultasi dan eksplorasi konsep keamanan siber, pemrograman aman, dan rekayasa jaringan bersama Pemandu AI {{ config('identitas.nama') }}.
    </p>
  </div>

  <!-- Peringatan Etika & Kebijakan Dual-Use -->
  <div class="panel" style="border-left: 4px solid var(--aksen); background: var(--latar-kartu);">
    <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
      <div>
        <div class="text-sm" style="font-weight: 600; color: var(--aksen); margin-bottom: 4px;">
          Pemberitahuan Etika dan Kebijakan Pembelajaran
        </div>
        <p class="text-sm text-muted" style="margin: 0;">
          Jawaban AI dapat mengandung kekeliruan. Selalu verifikasi konsep dan uji secara mandiri di bilik praktikum. Pemandu menegakkan kebijakan dual-use: pembahasan konsep pertahanan dan deteksi celah diizinkan, namun permintaan instruksi operasional penyerangan sistem pihak ketiga nyata dilarang keras (UU ITE Pasal 30 dan 32).
        </p>
      </div>
      <div style="display: flex; gap: 8px; align-items: center;">
        <span class="stamp-badge" id="quota-badge" data-testid="quota-badge">
          Sisa Kuota: {{ $quotaStatus['remainingMessages'] }} pesan
        </span>
      </div>
    </div>
  </div>

  <!-- Kontainer Percakapan -->
  <div class="panel" style="display: flex; flex-direction: column; min-height: 440px; max-height: 600px; padding: 0;">
    <div class="workspace-pane-header" style="padding: 12px 16px; border-bottom: 1px solid var(--garis);">
      <span class="heading-md">Riwayat Percakapan</span>
      <span class="text-sm text-muted font-mono" id="messages-count-label">{{ count($initialMessages) }} pesan</span>
    </div>

    <div
      id="ruang-tanya-messages"
      data-testid="ruang-tanya-messages"
      style="flex: 1; overflow-y: auto; padding: 16px; display: flex; flex-direction: column; gap: 16px;"
    >
      @if (count($initialMessages) === 0)
        <div id="empty-state-notice" class="text-sm text-muted" style="text-align: center; margin: auto; padding: 32px 16px;">
          Belum ada percakapan. Silakan ajukan pertanyaan pertama Anda seputar keamanan siber atau pemrograman aman di bawah ini.
        </div>
      @endif

      @foreach ($initialMessages as $msg)
        <div
          class="chat-bubble {{ $msg['role'] === 'user' ? 'chat-bubble-user' : 'chat-bubble-assistant' }}"
          style="
            align-self: {{ $msg['role'] === 'user' ? 'flex-end' : 'flex-start' }};
            max-width: 80%;
            padding: 12px 16px;
            border-radius: var(--radius-md);
            border: 1px solid var(--garis);
            background: {{ $msg['role'] === 'user' ? 'var(--latar-kartu)' : 'var(--latar-elevasi)' }};
          "
        >
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 4px;">
            <strong class="text-sm" style="color: {{ $msg['role'] === 'user' ? 'var(--tinta)' : 'var(--aksen)' }};">
              {{ $msg['role'] === 'user' ? 'Mahasiswa' : 'Pemandu AI' }}
            </strong>
            <span class="text-sm text-muted font-mono" style="font-size: 11px;">
              {{ \Carbon\CarbonImmutable::parse($msg['created_at'])->format('H:i') }}
            </span>
          </div>
          <div class="text-body" style="white-space: pre-wrap; word-break: break-word;">{{ $msg['content'] }}</div>
        </div>
      @endforeach
    </div>

    <!-- Banner Notifikasi Galat / Penolakan Guardrail -->
    <div
      id="ruang-tanya-error"
      data-testid="ruang-tanya-error"
      class="notice-box notice-box-error"
      style="display: none; margin: 0 16px 12px;"
    ></div>

    <!-- Formulir Input Chat dengan PromptBar Modern -->
    <div style="padding: 16px; border-top: 1px solid var(--garis); background: var(--latar-kartu);">
      @include('partials.prompt-bar', [
        'id' => 'ruang-tanya-prompt-bar',
        'placeholder' => 'Tanyakan konsep celah keamanan, mitigasi, arsitektur, atau analisis kode... (Ketik @ untuk modul/sumber, / untuk perintah)',
        'textareaId' => 'ruang-tanya-input',
        'sendBtnId' => 'ruang-tanya-send-btn',
        'showModels' => true,
        'showEffort' => true,
        'showAttach' => true,
        'showDictate' => false
      ])
    </div>
  </div>
</div>

<script>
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
      emptyNotice.style.display = "none";
    }

    var bubble = document.createElement("div");
    bubble.className = "chat-bubble " + (role === "user" ? "chat-bubble-user" : "chat-bubble-assistant");
    bubble.style.alignSelf = role === "user" ? "flex-end" : "flex-start";
    bubble.style.maxWidth = "80%";
    bubble.style.padding = "12px 16px";
    bubble.style.borderRadius = "var(--radius-md)";
    bubble.style.border = "1px solid var(--garis)";
    bubble.style.background = role === "user" ? "var(--latar-kartu)" : "var(--latar-elevasi)";

    var now = new Date();
    var timeStr = (now.getHours() < 10 ? "0" : "") + now.getHours() + ":" + (now.getMinutes() < 10 ? "0" : "") + now.getMinutes();

    var header = document.createElement("div");
    header.style.display = "flex";
    header.style.alignItems = "center";
    header.style.justifyContent = "space-between";
    header.style.gap = "12px";
    header.style.marginBottom = "4px";

    var sender = document.createElement("strong");
    sender.className = "text-sm";
    sender.style.color = role === "user" ? "var(--tinta)" : "var(--aksen)";
    sender.textContent = role === "user" ? "Mahasiswa" : "Pemandu AI";

    var time = document.createElement("span");
    time.className = "text-sm text-muted font-mono";
    time.style.fontSize = "11px";
    time.textContent = timeStr;

    header.appendChild(sender);
    header.appendChild(time);

    var body = document.createElement("div");
    body.className = "text-body";
    body.style.whiteSpace = "pre-wrap";
    body.style.wordBreak = "break-word";
    body.textContent = content;

    bubble.appendChild(header);
    bubble.appendChild(body);
    messagesBox.appendChild(bubble);

    scrollToBottom();
  }

  var isSending = false;
  async function handleSend(promptOverride) {
    if (isSending) return;
    var prompt = (typeof promptOverride === "string" ? promptOverride : (input ? input.value : "")).trim();
    if (!prompt) return;
    isSending = true;

    if (errorBox) {
      errorBox.style.display = "none";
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
    thinkingBubble.className = "message-row message-assistant";
    thinkingBubble.innerHTML =
      '<div class="message-bubble font-sans" style="display: flex; flex-direction: column; gap: 8px; padding: 14px 18px; border-color: rgba(59, 130, 246, 0.3); background: rgba(59, 130, 246, 0.05); border-radius: var(--radius-md);">' +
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
            errorBox.style.display = "block";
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
          errorBox.style.display = "block";
        }
      }
    } catch (err) {
      if (thoughtLine) thoughtLine.settle();
      setTimeout(function() {
        thinkingBubble.remove();
      }, 500);
      if (errorBox) {
        errorBox.textContent = "Terjadi gangguan jaringan ke peladen {{ config('identitas.nama') }}.";
        errorBox.style.display = "block";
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
</script>
  </main>
</div>
@endsection
