/**
 * Tailwind build for the admin area only. The admin pages used the Play CDN with its default
 * configuration, so this keeps the defaults (no theme changes, preflight on) and only tells the
 * compiler which files to scan for class names.
 *
 * @type {import('tailwindcss').Config}
 */
module.exports = {
  content: [
    "./resources/views/admin/**/*.blade.php",
    "./resources/views/partials/reflective-card.blade.php",
    "./resources/views/partials/theme-toggle.blade.php",
    "./resources/views/partials/wordmark.blade.php",
    "./public/js/admin-actions.js",
  ],
  theme: { extend: {} },
  plugins: [],
};
