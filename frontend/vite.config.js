import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';

// Standalone Vue 3 SPA. The Laravel API lives in ../backend and is reached
// through VITE_API_BASE_URL (see .env.development / .env.production).
export default defineConfig({
    plugins: [vue(), tailwindcss()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./src', import.meta.url)),
        },
    },
    server: {
        host: 'localhost',
        port: 5173,
        strictPort: true,
    },
    preview: {
        host: 'localhost',
        port: 4173,
        strictPort: true,
        // Same-origin preview of the production build, mirroring the nginx proxy.
        proxy: {
            '/api': {
                target: 'http://localhost:8000',
                changeOrigin: false,
            },
        },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
    },
});
