import { defineConfig, type Plugin } from "vite";
import react from "@vitejs/plugin-react";
import { resolve } from "node:path";
import { writeFileSync } from "node:fs";

function standaloneIndex(): Plugin {
  return {
    name: "calc-static-standalone-index",
    closeBundle() {
      writeFileSync(
        resolve(__dirname, "dist/index.html"),
        `<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Calculator</title>
    <style>
      html, body, #root { height: 100%; margin: 0; }
      body { background: #f8fafc; }
    </style>
  </head>
  <body>
    <div id="root"></div>
    <script type="module">
      import { mount } from "./ui/calc-static.js";
      mount(document.getElementById("root"), { path: "/" });
    </script>
  </body>
</html>
`,
      );
    },
  };
}

export default defineConfig(({ command }) => {
  const isServe = command === "serve";

  return {
    base: "./",
    plugins: isServe ? [react()] : [react(), standaloneIndex()],
    define: {
      "process.env.NODE_ENV": JSON.stringify(
        isServe ? "development" : "production",
      ),
    },
    build: {
      outDir: "dist",
      emptyOutDir: true,
      lib: {
        entry: resolve(__dirname, "src/gatedock-entry.tsx"),
        formats: ["es"],
        fileName: () => "ui/calc-static.js",
      },
      rollupOptions: {
        external: [],
      },
    },
  };
});
