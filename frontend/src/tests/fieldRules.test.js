import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { clean, number, recordText } from '../lib/field/record.js'
import { blocking, checkSample, checkVisit, freePoint } from '../lib/field/rules.js'

// The same files as backend/tests/Feature/Field/SharedRulesTest.php, so the phone and the server cannot disagree.
const fixture = (name) => JSON.parse(readFileSync(`../backend/tests/Fixtures/${name}.json`, 'utf8'))
const { package: view, names, now, record, problems } = fixture('field-package')
const { base, cases } = fixture('field-rules')
const NOW = Date.parse(now)
const named = (value) => (Array.isArray(value) ? value.map(named) : value && typeof value === 'object' ? Object.fromEntries(Object.entries(value).map(([k, v]) => [k, named(v)])) : names[value] ?? value)

describe('the rules of the phone', () => {
  it.each(cases.map((c) => [c.name, c]))('%s', (_, { change, expected }) => {
    const body = named(Object.fromEntries(Object.entries({ ...base, ...change }).filter(([, v]) => v !== null)))
    const rows = checkSample(body, view, { now: NOW })
    expect(rows.map((r) => `${r.level} ${r.rule} ${r.field ?? '-'}`).sort()).toEqual([...expected].sort())
  })

  it('find the same problems in the whole visit, in the same words', () => {
    const rows = checkVisit(view, { now: NOW })
    expect(rows.map(({ rule, level, field, reason, sample_id, site_id }) => ({ rule, level, field, reason, sample_id, sampling_site_id: site_id }))).toEqual(problems)
    expect(rows.map((r) => r.message)).toEqual(view.problems.map((p) => p.message))
    expect(blocking(rows)).toHaveLength(9)
  })

  it('know which samples the plan has a place for', () => {
    expect(freePoint(view, '#2')).toBeNull()
    expect(freePoint(view, '#3')?.label).toBe('P002')
    expect(freePoint({ ...view, samples: view.samples.map((s) => ({ ...s, status: 'cancelled' })) }, '#2')?.label).toBe('P001')
  })
})

describe('the signed text', () => {
  it('is the one of the server, letter by letter', () => {
    expect(recordText(view)).toBe(record)
  })

  it('writes numbers like the server', () => {
    expect([12.5, '12.500', -0.0000000001, 0, 100, 1.00005, 0.1 + 0.2, -3.25].map((v) => number(v, 4))).toEqual(['12.5', '12.5', '0', '0', '100', '1.0001', '0.3', '-3.25'])
    expect([number(null, 2), number('', 2), clean('  a\r\nb\u202e '), clean(' ')]).toEqual([null, null, 'a\nb', null])
  })
})
