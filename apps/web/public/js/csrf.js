/*
 * Adds the CSRF token to every same-origin state-changing fetch().
 * The token comes from <meta name="csrf-token"> rendered by the layouts.
 */
(function () {
  var meta = document.querySelector('meta[name="csrf-token"]');
  if (!meta || typeof window.fetch !== "function") return;

  var token = meta.getAttribute("content");
  var originalFetch = window.fetch.bind(window);
  var SAFE_METHODS = ["GET", "HEAD", "OPTIONS"];

  function isSameOrigin(url) {
    if (!url) return true;
    if (url.indexOf(window.location.origin) === 0) return true;
    return !/^([a-z][a-z0-9+.-]*:)?\/\//i.test(url);
  }

  window.fetch = function (input, init) {
    var options = init ? Object.assign({}, init) : {};
    var method = String(options.method || (input && input.method) || "GET").toUpperCase();
    var url = typeof input === "string" ? input : (input && input.url) || "";

    if (SAFE_METHODS.indexOf(method) === -1 && isSameOrigin(url)) {
      var headers = new Headers(options.headers || (input && input.headers) || {});
      if (!headers.has("X-CSRF-TOKEN")) headers.set("X-CSRF-TOKEN", token);
      options.headers = headers;
    }

    return originalFetch(input, options);
  };
})();
