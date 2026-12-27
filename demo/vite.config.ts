import react from '@vitejs/plugin-react';
import { copyFileSync } from 'node:fs';
import { defineConfig } from 'vite';

const BASE_PATH = '/order-bridge';

export default defineConfig({
    root: import.meta.dirname,
    base: `${BASE_PATH}/`,
    define: { 'import.meta.env.VITE_BASE_PATH': JSON.stringify(BASE_PATH) },
    build: { outDir: 'dist', emptyOutDir: true, target: 'es2023' },
    plugins: [
        react(),
        {
            // GitHub Pages serves 404.html for an address like /orders/W-1007, so the router can read it.
            name: 'pages-fallback',
            closeBundle: () => copyFileSync(`${import.meta.dirname}/dist/index.html`, `${import.meta.dirname}/dist/404.html`),
        },
    ],
});
