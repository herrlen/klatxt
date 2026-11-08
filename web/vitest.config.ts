import path from "node:path";
import { configDefaults, defineConfig } from "vitest/config";

export default defineConfig({
  resolve: { alias: { "@": path.join(import.meta.dirname, "src"), "server-only": path.join(import.meta.dirname, "test/server-only.ts") } },
  test: { exclude: [...configDefaults.exclude, "e2e/**"] },
});
