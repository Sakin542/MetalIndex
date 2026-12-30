import { readFileSync } from 'node:fs'
import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { VitePWA } from 'vite-plugin-pwa'
import { contentSecurityPolicy } from './csp.js'

const policy = (env) => ({
  name: 'content-security-policy', apply: 'build',
  transformIndexHtml: () => [{ tag: 'meta', attrs: { 'http-equiv': 'Content-Security-Policy', content: contentSecurityPolicy(env) }, injectTo: 'head-prepend' }],
})

/**
 * Field Mode opens without a connection. Only the files of the app are stored here, never an answer of the API: the
 * data of the prepared visits is in IndexedDB (src/lib/field). The scope is /field, so the other pages work as before.
 */
const fieldMode = () => VitePWA({
  registerType: 'prompt', injectRegister: null, scope: '/field',
  manifest: {
    id: '/field', name: 'MetalIndex Field Mode', short_name: 'MetalIndex', description: 'Collect samples in the field, also without a connection.', start_url: '/field?start=1', scope: '/', display: 'standalone', background_color: '#ffffff', theme_color: '#ffffff',
    icons: [{ src: '/icon-192.png', sizes: '192x192', type: 'image/png' }, { src: '/icon-512.png', sizes: '512x512', type: 'image/png' }, { src: '/icon-maskable.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' }],
  },
  workbox: {
    globPatterns: ['index.html', 'assets/*.{js,css,wasm}'], globIgnores: ['**/{heic-to,borders,districts,mapCredits}-*.js'], maximumFileSizeToCacheInBytes: 3 * 1048576,
    navigateFallback: '/index.html', navigateFallbackAllowlist: [/^\/field/], cleanupOutdatedCaches: true, clientsClaim: true,
  },
})

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const backend = env.VITE_BACKEND_URL || 'http://127.0.0.1:8000'

  return {
    plugins: [react(), tailwindcss(), policy(env), fieldMode()],
    test: {
      environment: 'jsdom',
      setupFiles: './src/tests/setup.js',
      css: false,
    },
    server: {
      port: 5173,
      // The SPA calls /api and /sanctum on its own origin and Vite forwards them to
      // Laravel. Session and XSRF cookies are then first-party cookies of the SPA's
      // host (localhost:5173), which Sanctum's cookie authentication needs: a page on
      // localhost cannot use cookies set by 127.0.0.1 (a different site).
      proxy: {
        '/api': { target: backend, changeOrigin: true },
        '/sanctum': { target: backend, changeOrigin: true },
        // Live messages of Reverb: a page on HTTPS may only connect to wss.
        '^/app/': { target: env.PHONE_REVERB_URL || 'http://127.0.0.1:8090', ws: true },
      },
    },
    // `npm run preview` for a real phone in the same network (FIELD.md, section 2): it takes the proxy from above.
    preview: env.PHONE_HTTPS_CERT ? { host: true, port: 4173, strictPort: true, https: { cert: readFileSync(env.PHONE_HTTPS_CERT), key: readFileSync(env.PHONE_HTTPS_KEY) } } : {},
  }
})
