import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, URL } from 'node:url';

function pwaServiceWorkerPlugin() {
    let outDir = 'dist';

    return {
        name: 'ojt-pwa-service-worker',
        apply: 'build',
        configResolved(config) {
            outDir = path.resolve(config.root, config.build.outDir);
        },
        writeBundle() {
            const swPath = path.join(outDir, 'sw.js');
            const indexPath = path.join(outDir, 'index.html');
            if (!fs.existsSync(swPath) || !fs.existsSync(indexPath)) return;

            const indexHtml = fs.readFileSync(indexPath, 'utf8');
            const assetsDir = path.join(outDir, 'assets');
            const coreAssets = [];

            if (fs.existsSync(assetsDir)) {
                for (const name of fs.readdirSync(assetsDir)) {
                    const isEntryOrFont =
                        /^(index-.+\.(js|css)|.*\.woff2)$/.test(name) ||
                        indexHtml.includes(`/assets/${name}`);
                    if (isEntryOrFont) {
                        coreAssets.push(`/assets/${name}`);
                    }
                }
            }

            const precacheUrls = Array.from(
                new Set([
                    '/',
                    '/index.html',
                    '/manifest.webmanifest',
                    '/theme-init.js',
                    '/icons/icon.svg',
                    '/icons/icon-192.png',
                    '/icons/icon-512.png',
                    '/icons/apple-touch-icon.png',
                    ...coreAssets.sort(),
                ]),
            );

            const buildId = createHash('sha256')
                .update(indexHtml)
                .update(precacheUrls.join('|'))
                .digest('hex')
                .slice(0, 10);

            const swSource = fs
                .readFileSync(swPath, 'utf8')
                .replace('__OJT_BUILD_ID__', buildId)
                .replace('__OJT_PRECACHE_URLS__', JSON.stringify(precacheUrls));

            fs.writeFileSync(swPath, swSource, 'utf8');
        },
    };
}

// Standalone Vue 3 SPA. The Laravel API lives in ../backend and is reached
// through VITE_API_BASE_URL (see .env.development / .env.production).
export default defineConfig({
    plugins: [vue(), tailwindcss(), pwaServiceWorkerPlugin()],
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
