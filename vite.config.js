import fs from "node:fs";
import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import tailwindcss from "@tailwindcss/vite";

const certKey = "docker/certs/finance.terra-key.pem";
const certCrt = "docker/certs/finance.terra.pem";
const hasCerts = fs.existsSync(certKey) && fs.existsSync(certCrt);

export default defineConfig({
    plugins: [
        laravel({
            input: [
                "resources/css/app.css",
                "resources/js/app.js",
                "resources/css/filament/finance/theme.css",
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        host: "0.0.0.0",
        cors: true,
        allowedHosts: ["dev.finance.terra", "localhost"],
        hmr: {
            host: "dev.finance.terra",
        },
        https: hasCerts
            ? {
                  key: fs.readFileSync(certKey),
                  cert: fs.readFileSync(certCrt),
              }
            : undefined,
    },
});
