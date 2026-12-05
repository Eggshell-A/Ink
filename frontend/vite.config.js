// Build the app and its scoped service worker for the Ink hosting directory.
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
  base: '/ink/',
  plugins: [
    react(),
    VitePWA({
      // The existing manifest and icons are served from assets/.
      manifest: false,
      injectRegister: 'inline',
      scope: '/ink/',
      workbox: {
        cacheId: 'ink',
        dontCacheBustURLsMatching: /index-[A-Za-z0-9_-]+\.js$/,
        inlineWorkboxRuntime: true,
        clientsClaim: true,
        directoryIndex: '',
        navigateFallback: null,
        globPatterns: ['index.html', 'assets/*.{js,css,png,webmanifest,html}'],
        runtimeCaching: [
          {
            // Timeline results depend on the viewer and their block list.
            urlPattern: ({ sameOrigin, url }) =>
              sameOrigin && url.pathname.startsWith('/ink/api/'),
            handler: 'NetworkOnly',
          },
          {
            urlPattern: ({ request, sameOrigin, url }) =>
              sameOrigin &&
              request.mode === 'navigate' &&
              url.pathname.startsWith('/ink/'),
            handler: 'NetworkOnly',
            options: {
              // Always check connectivity even when the browser has a fresh HTML copy.
              plugins: [
                {
                  requestWillFetch: async ({ request }) =>
                    new globalThis.Request(request, { cache: 'no-store' }),
                },
              ],
              precacheFallback: { fallbackURL: '/ink/assets/offline.html' },
            },
          },
        ],
      },
    }),
  ],
});
