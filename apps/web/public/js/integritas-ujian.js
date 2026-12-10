/*
 * Exam-mode proxy signals, loaded only on pages of a class-token challenge. It reports three things to the
 * server for a lecturer to read: the tab was hidden or shown again, fullscreen was left (when the challenge
 * requires it), and page text was copied. It cannot detect screenshots, never blocks anything, and never sends
 * what was copied. Copying inside a form field, such as pasting a flag, is not reported.
 *
 * When the challenge requires fullscreen it also offers a thin note with a button to enter it. The note only
 * invites: it is part of the page flow, can be dismissed, and comes back only after the student has left
 * fullscreen. No camera, no screen capture, no blocking of right click, keys, or leaving the page.
 */
(function () {
  "use strict";
  var script = document.currentScript;
  if (!script || !script.dataset.examChallenge || typeof window.fetch !== "function") return;

  var challengeId = script.dataset.examChallenge;
  var fullscreenRequired = script.dataset.examFullscreen === "1";
  var url = "/api/challenges/" + encodeURIComponent(challengeId) + "/integrity-event";
  var MIN_GAP_MS = 2000; // one event per kind per two seconds; the server enforces the same gap
  var lastSent = {};
  var hiddenSince = null;

  function send(kind, extra) {
    var now = Date.now();
    if (lastSent[kind] && now - lastSent[kind] < MIN_GAP_MS) return;
    lastSent[kind] = now;
    var body = Object.assign({ kind: kind }, extra || {});
    window.fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(body),
      credentials: "same-origin",
      keepalive: true,
    }).catch(function () {});
  }

  document.addEventListener("visibilitychange", function () {
    if (document.hidden) {
      hiddenSince = Date.now();
      send("tab_hidden");
    } else if (hiddenSince !== null) {
      var duration = Math.min(Date.now() - hiddenSince, 86400000);
      hiddenSince = null;
      send("tab_visible", { durationMs: duration });
    }
  });

  var invite = null;

  function hideInvite() {
    if (invite && invite.parentNode) invite.parentNode.removeChild(invite);
    invite = null;
  }

  function showInvite() {
    var tpl = document.getElementById("ajakan-layar-penuh");
    var root = document.documentElement;
    if (invite || !tpl || !tpl.content || typeof root.requestFullscreen !== "function" || document.fullscreenElement) return;
    invite = tpl.content.firstElementChild.cloneNode(true);
    var enter = invite.querySelector("[data-ajakan-masuk]");
    var later = invite.querySelector("[data-ajakan-nanti]");
    if (enter) {
      enter.addEventListener("click", function () {
        var result = root.requestFullscreen();
        if (result && typeof result.catch === "function") result.catch(function () {});
        hideInvite();
      });
    }
    if (later) later.addEventListener("click", hideInvite);
    var skip = document.querySelector(".skip-link");
    if (skip && skip.parentNode) skip.parentNode.insertBefore(invite, skip.nextSibling);
    else document.body.insertBefore(invite, document.body.firstChild);
  }

  if (fullscreenRequired) {
    showInvite();
    document.addEventListener("fullscreenchange", function () {
      if (!document.fullscreenElement) {
        send("fullscreen_exit");
        showInvite();
      } else {
        hideInvite();
      }
    });
  }

  document.addEventListener("copy", function () {
    var selection = window.getSelection && window.getSelection();
    var node = selection && selection.anchorNode;
    var el = node && (node.nodeType === 1 ? node : node.parentElement);
    if (!el || el.closest("input, textarea, [data-exam-flag]")) return;
    send("copy_task", { target: "soal" });
  });
})();
