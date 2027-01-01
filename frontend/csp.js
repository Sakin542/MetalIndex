/**
 * The built page may load only what it needs: itself, the API, the fonts and the maps. Not in development, where Vite
 * adds scripts of its own. frame-ancestors is not possible here; the web server has to send it.
 */
export function contentSecurityPolicy(env) {
  const origin = (address) => {
    try {
      return new URL(address.replace('{s}', '*').replace(/[{}]/g, '')).origin
    } catch {
      return '' // a path like /api/v1: the page's own server
    }
  }
  const maps = ['https://tile.openstreetmap.org', 'https://*.tile.opentopomap.org', 'https://server.arcgisonline.com', 'https://gibs.earthdata.nasa.gov', origin(env.VITE_MAP_STREET_URL ?? ''), origin(env.VITE_MAP_SATELLITE_URL ?? '')]
  // The live updates (SPATIAL.md), e.g. wss://live.example.org.
  const live = /^wss?:\/\/[\w.-]+(:\d+)?$/.test(env.VITE_LIVE_URL ?? '') ? env.VITE_LIVE_URL : ''
  const list = (...sources) => [...new Set(sources.filter(Boolean))].join(' ')
  return [
    "default-src 'self'", "script-src 'self' 'wasm-unsafe-eval'", "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com", "font-src 'self' data: https://fonts.gstatic.com",
    `img-src ${list("'self'", 'data:', 'blob:', origin(env.VITE_API_URL ?? ''), ...maps)}`, `connect-src ${list("'self'", origin(env.VITE_API_URL ?? ''), 'https://gibs.earthdata.nasa.gov', live)}`,
    "frame-src blob:", "object-src 'none'", "base-uri 'self'", "form-action 'self'",
  ].join('; ')
}
