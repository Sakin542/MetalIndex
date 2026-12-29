import { expect, test } from 'vitest'
import { ALPHABET, newestOnly, readCode, readScan, scanWarnings } from '../lib/tracking.js'

/** Made by the API (CodeFormat::make). */
const code = 'YY3UZK79T27'

test('a code is read with spaces, hyphens and small letters', () => {
  expect(readCode(`${code.slice(0, 4)} ${code.slice(4, 8)}-${code.slice(8)}`.toLowerCase())).toBe(code)
  expect(readCode(code.slice(0, 10))).toBeNull()
  expect(readCode('')).toBeNull()
})

test('every single wrong character is found', () => {
  for (let i = 0; i < 11; i += 1) for (const letter of ALPHABET) if (letter !== code[i]) expect(readCode(code.slice(0, i) + letter + code.slice(i + 1))).toBeNull()
  for (const letter of '01OIL') expect(readCode(letter + code.slice(1))).toBeNull()
})

test('only links to this app are read', () => {
  const app = 'https://metalindex.example'
  expect(readScan(`${app}/s/${code}`, app)).toBe(code)
  expect(readScan(code, app)).toBe(code)
  for (const foreign of [`https://evil.example/s/${code}`, `http://metalindex.example/s/${code}`, `https://metalindex.example@evil.example/s/${code}`, `https://metalindex.example.evil.example/s/${code}`, `${app}/login?next=/s/${code}`, `javascript:alert("${code}")`, `${app}/s/%E0%A4%A`, 'WIFI:T:WPA;S:x;;']) {
    expect(readScan(foreign, app)).toBeNull()
  }
})

test('repeated and older messages are ignored', () => {
  const isNew = newestOnly()
  expect(isNew({ id: 3, type: 'custody', version: 8 })).toBe(true)
  expect(isNew({ id: 3, type: 'custody', version: 8 })).toBe(false)
  expect(isNew({ id: 3, type: 'custody', version: 7 })).toBe(false)
  expect(isNew({ id: 4, type: 'custody', version: 7 })).toBe(true)
  expect(isNew({ id: 3, type: 'code', version: 1 })).toBe(true)
  expect(isNew({ id: null, type: 'custody', version: 1 })).toBe(true)
})

test('warnings about a replaced label and a sample that is gone', () => {
  const container = { removed: false, last_condition: 'leaking', sample: { status: 'lost' } }
  expect(scanWarnings({ code: { status: 'replaced', replace_reason: 'Torn' }, container })).toHaveLength(3)
  expect(scanWarnings({ code: { status: 'active' }, container: { ...container, last_condition: null, sample: { status: 'collected' } } })).toEqual([])
})
