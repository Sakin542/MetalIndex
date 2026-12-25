import { expect, test } from 'vitest'
import { bars, encode, PATTERNS } from '../lib/code128.js'

const sum = (digits) => digits.reduce((a, b) => a + b, 0)

test('the table follows the rules of Code 128', () => {
  expect(PATTERNS).toHaveLength(107)
  expect(new Set(PATTERNS).size).toBe(107)
  PATTERNS.forEach((pattern, i) => {
    const digits = [...pattern].map(Number)
    expect(sum(digits)).toBe(i === 106 ? 13 : 11)
    if (i !== 106) expect(sum(digits.filter((_, n) => n % 2 === 0)) % 2).toBe(0) // the bars have even parity
  })
})

test('adds start, check digit and stop', () => {
  // 104 + 1*48 + 2*42 + 3*42 + 4*17 + 5*18 + 6*19 + 7*35 = 879, 879 mod 103 = 55
  expect(encode('PJJ123C')).toEqual([104, 48, 42, 42, 17, 18, 19, 35, 55, 106])
  expect(bars('PJJ123C').width).toBe(9 * 11 + 13)
})

test('says when a text cannot be printed', () => {
  expect(encode('নমুনা')).toBeNull()
  expect(bars('')).toBeNull()
})
