import { defineConfig } from "vitest/config";
import path from "node:path";

export default defineConfig({
  test: {
    globals: true,
    environment: "node",
    include: [
      "packages/**/tests/**/*.test.ts",
      "services/**/tests/**/*.test.ts",
      "apps/web/tests/**/*.test.ts",
      "tests/**/*.test.ts",
    ],
    exclude: ["**/node_modules/**", "**/e2e/**"],
    // Test-only secrets for the orchestrator; production code has no defaults.
    setupFiles: ["services/orchestrator/tests/setup-env.ts"],
    fileParallelism: false,
    testTimeout: 15000,
  },
  resolve: {
    alias: {
      "@kancil/shared": path.resolve(__dirname, "packages/shared/src/index.ts"),
    },
  },
});
