import { beforeEach, expect, test, vi } from 'vitest'
import { clearDrafts, readDraft, writeDraft } from '../lib/drafts.js'

beforeEach(() => { localStorage.clear() })

test('a draft belongs to one person, organization and form', () => {
  writeDraft({ values: { weather: 'Rain' } }, 1, 7, 'sample-new')
  expect(readDraft(1, 7, 'sample-new').values.weather).toBe('Rain')
  expect([readDraft(2, 7, 'sample-new'), readDraft(1, 8, 'sample-new'), readDraft(1, 7, 'sample-3')]).toEqual([null, null, null])
  writeDraft(null, 1, 7, 'sample-new')
  expect(readDraft(1, 7, 'sample-new')).toBeNull()
})

test('clearing keeps other things on the device, and the drafts of one person when asked', () => {
  localStorage.setItem('other', 'x')
  writeDraft({ a: 1 }, 1, 7, 'sample-new')
  writeDraft({ a: 1 }, 12, 7, 'sample-new')
  clearDrafts(1)
  expect([readDraft(1, 7, 'sample-new'), readDraft(12, 7, 'sample-new')]).toEqual([{ a: 1 }, null])
  clearDrafts()
  expect(Object.keys(localStorage)).toEqual(['other'])
})

test('a broken draft or a blocked storage does not stop the form', () => {
  localStorage.setItem('metalindex.draft.1.7.sample-new', '{')
  expect(readDraft(1, 7, 'sample-new')).toBeNull()
  const full = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('full') })
  expect(() => writeDraft({ a: 1 }, 1, 7, 'sample-new')).not.toThrow()
  full.mockRestore()
})
