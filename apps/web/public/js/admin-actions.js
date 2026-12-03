/*
 * Event delegation for the admin dashboard. The admin Content-Security-Policy blocks inline
 * handlers (onclick=...), so the views use data attributes and this one file runs the actions.
 *
 *   data-click="fn"            click calls the global function fn(...args)
 *   data-args='[...]'          JSON array of arguments for data-click / data-backdrop-click
 *   data-backdrop-click="fn"   calls fn only when the element itself (the backdrop) was clicked
 *   data-change="fn"           change calls fn(element.value)
 *   data-change-submit         change submits the surrounding form
 *   data-confirm="text"        on a form: ask before submitting
 *   data-submit="fn"           on a form: do not submit, call fn() instead
 *   data-display="id:value"    click sets the display style of element #id
 */
(function () {
  "use strict";

  function resolve(name) {
    return String(name).split(".").reduce(function (obj, key) { return obj && obj[key]; }, window);
  }

  function args(el) {
    var raw = el.getAttribute("data-args");
    if (!raw) return [];
    try {
      var parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  }

  function call(name, argv) {
    var fn = resolve(name);
    if (typeof fn === "function") return fn.apply(null, argv);
  }

  document.addEventListener("click", function (event) {
    var target = event.target;
    if (!(target instanceof Element)) return;

    if (target.hasAttribute("data-backdrop-click")) {
      call(target.getAttribute("data-backdrop-click"), args(target));
      return;
    }

    var action = target.closest("[data-click]");
    if (action) {
      call(action.getAttribute("data-click"), args(action));
      return;
    }

    var display = target.closest("[data-display]");
    if (display) {
      var parts = display.getAttribute("data-display").split(":");
      var node = document.getElementById(parts[0]);
      if (node) node.style.display = parts[1] || "";
    }
  });

  document.addEventListener("change", function (event) {
    var target = event.target;
    if (!(target instanceof Element)) return;

    var change = target.closest("[data-change]");
    if (change) call(change.getAttribute("data-change"), [change.value]);

    var submit = target.closest("[data-change-submit]");
    if (submit && submit.form) submit.form.submit();
  });

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    var message = form.getAttribute("data-confirm");
    if (message && !window.confirm(message)) {
      event.preventDefault();
      return;
    }

    var handler = form.getAttribute("data-submit");
    if (handler) {
      event.preventDefault();
      call(handler, []);
    }
  });
})();
