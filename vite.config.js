import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    build: {
        outDir: "public/build",
        emptyOutDir: true,
    },
    css: {
        // Vite 8 minifies CSS with LightningCSS, which rejects the legacy IE
        // "@media (min-width: 0\0)" hack shipped in flatpickr's stylesheet.
        // errorRecovery strips those rules instead of failing the build.
        lightningcss: {
            errorRecovery: true,
        },
    },
    plugins: [
        tailwindcss(),
        laravel({
            input: ["resources/js/app.js"],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: true,
                },
            },
        }),
    ],
    resolve: {
        alias: {
            vue: "vue/dist/vue.esm-bundler.js",
        },
    },
});