import { afterEach, vi } from 'vitest'
import { cleanup, configure } from '@testing-library/react'

configure({ asyncUtilTimeout: 3000 }) // large forms need more than a second while the computer is busy

window.scrollTo = () => {}
Element.prototype.scrollIntoView = () => {}
window.matchMedia = () => ({ matches: true, addEventListener() {}, removeEventListener() {} })
// jsdom has no layout: observers never report, and Leaflet needs this to choose SVG over canvas.
window.IntersectionObserver = class { observe() {} unobserve() {} disconnect() {} }
window.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} }
SVGSVGElement.prototype.createSVGRect = () => ({})
URL.createObjectURL = () => 'blob:test'
URL.revokeObjectURL = () => {}

afterEach(() => {
  cleanup()
  vi.resetModules() // auth.js keeps the signed-in user in module state
  localStorage.clear()
  sessionStorage.clear()
  window.history.replaceState(null, '', '/')
})
