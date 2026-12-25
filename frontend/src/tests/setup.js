import { afterEach, vi } from 'vitest'
import { cleanup } from '@testing-library/react'

window.scrollTo = () => {}
window.matchMedia = () => ({ matches: true, addEventListener() {}, removeEventListener() {} })
URL.createObjectURL = () => 'blob:test'
URL.revokeObjectURL = () => {}

afterEach(() => {
  cleanup()
  vi.resetModules() // auth.js keeps the signed-in user in module state
  localStorage.clear()
  window.history.replaceState(null, '', '/')
})
