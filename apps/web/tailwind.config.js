/**
 * Tailwind build for the admin area only. The admin views keep their Tailwind class names; this
 * config replaces the default palette so every colour resolves to a project token (KEPUTUSAN 29:
 * one dark green theme). The channels live in public/css/globals.css as --*-rgb variables, so
 * opacity modifiers such as bg-slate-800/80 keep working.
 *
 * A colour name that is not mapped here produces no CSS at all, so check new classes against the
 * tables below. Red and rose are for danger only; blue and violet are not allowed (StaffStylesTest).
 *
 * @type {import('tailwindcss').Config}
 */
const c = (name) => `rgb(var(--${name}-rgb) / <alpha-value>)`;

/** Tailwind shade steps for one status role: light text, core, mid fill, border, background tint. */
const role = (name) => ({
  50: c(`${name}-terang`),
  100: c(`${name}-terang`),
  200: c(`${name}-terang`),
  300: c(`${name}-terang`),
  400: c(name),
  500: c(`${name}-tengah`),
  600: c(`${name}-tengah`),
  700: c(`${name}-garis`),
  800: c(`${name}-garis`),
  900: c(`${name}-garis`),
  950: c(`${name}-tint`),
});

/** Neutral surfaces and text. 950 is the page, 900 panels, 800 cards, 700/600 borders. */
const slate = {
  50: c("tinta"),
  100: c("tinta"),
  200: c("tinta"),
  300: c("tinta-2"),
  400: c("tinta-2"),
  500: c("tinta-redup"),
  600: c("garis"),
  700: c("garis"),
  800: c("kertas-3"),
  900: c("kertas-2"),
  950: c("kertas"),
};

module.exports = {
  content: [
    "./resources/views/admin/**/*.blade.php",
    "./resources/views/partials/reflective-card.blade.php",
    "./resources/views/partials/wordmark.blade.php",
    "./public/js/admin-actions.js",
  ],
  theme: {
    colors: {
      transparent: "transparent",
      current: "currentColor",
      inherit: "inherit",
      white: c("tinta"),
      black: c("kertas"),
      slate,
      gray: slate,
      emerald: role("ok"),
      amber: role("peringatan"),
      orange: role("peringatan"),
      yellow: role("peringatan"),
      rose: role("darurat"),
      red: role("darurat"),
      sky: role("info"),
      cyan: role("info"),
      purple: role("netral"),
    },
    borderColor: ({ theme }) => ({ ...theme("colors"), DEFAULT: c("garis") }),
    // Tailwind only honours ringColor.DEFAULT when it can parse the colour, and a var() channel is not
    // parseable, so it would fall back to its blue default. Literal copy of --aksen (globals.css).
    ringColor: ({ theme }) => ({ ...theme("colors"), DEFAULT: "#a8f0dc" }),
    extend: {},
  },
  plugins: [],
};
