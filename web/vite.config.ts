import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vitest/config'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.png', 'apple-touch-icon.png'],
      manifest: {
        name: 'ecohax',
        short_name: 'ecohax',
        description: 'Everyday eco-habits as quests. Do one in real life, tick it off, earn XP and grow your hero and your grove.',
        theme_color: '#0B1F14',
        background_color: '#F4F7F1',
        display: 'standalone',
        start_url: '/',
        icons: [
          { src: '/pwa-192.png', sizes: '192x192', type: 'image/png' },
          { src: '/pwa-512.png', sizes: '512x512', type: 'image/png' },
          { src: '/pwa-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      workbox: {
        globPatterns: ['**/*.{js,css,html,png,svg,woff2}'],
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//, /^\/actuator\//],
        runtimeCaching: [
          {
            urlPattern: ({ url }) => url.origin === 'https://fonts.googleapis.com' || url.origin === 'https://fonts.gstatic.com',
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'fonts' },
          },
          {
            // Grove, landing and hero art (WebP) and sounds are not precached; keep them once seen so the home screen works offline.
            urlPattern: ({ url, sameOrigin }) =>
              sameOrigin && (url.pathname.startsWith('/grove/') || url.pathname.startsWith('/landing/') || (url.pathname.startsWith('/brand/') && url.pathname.endsWith('.webp'))),
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'grove' },
          },
        ],
      },
    }),
  ],
  server: {
    // deploy/preview-business.sh points this at its own API container.
    proxy: { '/api': process.env.VITE_API_PROXY ?? 'http://127.0.0.1:8080' },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test-setup.ts'],
  },
})
