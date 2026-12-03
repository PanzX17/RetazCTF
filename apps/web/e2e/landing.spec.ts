import { test, expect } from "@playwright/test";

// T-36 / D2: profil publik dengan identitas v2. Tanpa gulir horizontal, tanpa galat JS, dan tombol utama terlihat di terang dan gelap,
// pada lebar desktop dan ponsel.
for (const scheme of ["light", "dark"] as const) {
  for (const [name, viewport] of [
    ["desktop", { width: 1280, height: 900 }],
    ["ponsel", { width: 390, height: 844 }],
  ] as const) {
    test(`landing publik: ${scheme}, ${name}`, async ({ page }) => {
      const errors: string[] = [];
      page.on("pageerror", (e) => errors.push(e.message));
      page.on("console", (m) => {
        if (m.type() === "error") errors.push(m.text());
      });
      await page.setViewportSize(viewport);
      await page.emulateMedia({ colorScheme: scheme, reducedMotion: "reduce" });

      await page.goto("/");

      await expect(page.getByRole("heading", { level: 1 })).toContainText(
        "Laboratorium virtual keamanan siber",
      );
      await expect(page.getByTestId("hero-register-btn")).toBeVisible();
      await expect(page.getByTestId("hero-login-btn")).toBeVisible();
      for (const id of ["#alur", "#jaminan", "#tantangan", "#faq"]) {
        await expect(page.locator(id)).toBeVisible();
      }
      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
      );
      expect(overflow, "tidak boleh ada gulir horizontal").toBeLessThanOrEqual(0);
      expect(errors, errors.join("\n")).toEqual([]);
    });
  }
}

test("landing publik: tidak memuat klaim yang dibuang", async ({ page }) => {
  await page.goto("/");
  const text = await page.locator("main").innerText();
  for (const claim of ["100%", "BSSN", "CSIRT", "Live Threat Intel"]) {
    expect(text).not.toContain(claim);
  }
});

test("landing publik: mega-menu dan menu aktif bisa dipakai dengan keyboard", async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto("/");

  const toggle = page.locator("[data-mega-toggle]");
  await expect(toggle).toHaveAttribute("aria-expanded", "false");

  await toggle.focus();
  await page.keyboard.press("Enter");
  await expect(toggle).toHaveAttribute("aria-expanded", "true");
  await expect(page.locator(".v2-mega__item").first()).toBeVisible();

  await page.keyboard.press("Escape");
  await expect(toggle).toHaveAttribute("aria-expanded", "false");
  await expect(toggle).toBeFocused();

  await page.locator("#alur").scrollIntoViewIfNeeded();
  await expect(page.locator('[data-spy="alur"]')).toHaveAttribute("aria-current", "location");
});

test("landing publik: menu ponsel dibuka lewat hamburger", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/");

  const burger = page.locator("[data-nav-toggle]");
  await expect(burger).toHaveAttribute("aria-expanded", "false");
  await expect(page.locator("#v2-nav-panel")).toBeHidden();
  await burger.click();
  await expect(burger).toHaveAttribute("aria-expanded", "true");
  await expect(page.locator("#v2-nav-panel")).toBeVisible();
  await page.keyboard.press("Escape");
  await expect(burger).toHaveAttribute("aria-expanded", "false");
});

test("landing publik: tidak memuat jawaban atau flag", async ({ page }) => {
  await page.goto("/");
  const html = await page.content();
  for (const needle of ["referenceSolution", "KANCIL{", "sha256:"]) {
    expect(html).not.toContain(needle);
  }
});
