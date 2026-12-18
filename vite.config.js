import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

/*
 | Builds the assets that are published to public/vendor/translation.
 | The file names are fixed (no hashes), because the layout view references
 | js/app.js and css/main.css directly.
 */
export default defineConfig({
    plugins: [vue(), tailwindcss()],
    publicDir: false,
    resolve: {
        alias: {
            // The root component uses the Blade output as its template, which
            // requires the Vue build that includes the template compiler.
            vue: 'vue/dist/vue.esm-bundler.js',
        },
    },
    build: {
        outDir: 'public/assets',
        emptyOutDir: false,
        cssCodeSplit: false,
        rollupOptions: {
            input: 'resources/assets/js/app.js',
            output: {
                format: 'iife',
                entryFileNames: 'js/app.js',
                assetFileNames: 'css/main[extname]',
            },
        },
    },
});
