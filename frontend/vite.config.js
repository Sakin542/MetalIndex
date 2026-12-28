import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { contentSecurityPolicy } from './csp.js'

const policy = (env) => ({
  name: 'content-security-policy', apply: 'build',
  transformIndexHtml: () => [{ tag: 'meta', attrs: { 'http-equiv': 'Content-Security-Policy', content: contentSecurityPolicy(env) }, injectTo: 'head-prepend' }],
})

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const backend = env.VITE_BACKEND_URL || 'http://127.0.0.1:8000'

  return {
    plugins: [react(), tailwindcss(), policy(env)],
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
      },
    },
  }
})
