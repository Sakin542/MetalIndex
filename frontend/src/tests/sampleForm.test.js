import { describe, expect, it } from 'vitest'
import { blankSample, copyOf, mergeSample, missingOf, needsReason, nextOf, sampleBody, sampleValues } from '../lib/sampleForm.js'
import { fromZoned, toZoned } from '../lib/zones.js'

const GROUND = { value: 'groundwater', water: true, needs_depth: false, fields: [{ key: 'well_type', kind: 'choice' }, { key: 'purged', kind: 'yes_no' }, { key: 'purge_minutes', kind: 'number', needs: 'purged' }] }
const SOIL = { value: 'soil', water: false, needs_depth: true, fields: [{ key: 'texture', kind: 'choice' }] }
const saved = {
  id: 7, sample_code: 'MI-1', status: 'stored', version: 3, field_code: 'B12', sampling_site: { id: 4 }, sampling_visit: null, sample_type: 'groundwater', qc_kind: 'normal', collection_kind: 'grab', collector: { id: 2 }, team: [{ id: 5 }],
  collection_date: '2026-03-02', collection_time: '09:30', collected_timezone: 'Asia/Dhaka', weather: 'Dry', is_filtered: true, details: { well_type: 'tube_well', purged: true }, depth_top: 10, depth_bottom: null, depth_unit: 'm', depth_reference: 'ground',
  latitude: 23.7, longitude: 90.4, gps_accuracy: 4, containers: [{ id: 1, number: 1, type: 'hdpe_bottle', amount: 250, unit: 'mL', preservation_method: 'acidified', preservation_ph: 1.8, preserved_at: '2026-03-02T04:00:00Z' }],
  readings: [{ parameter: 'ph', value: 7.1, unit: 'pH', instrument: 'Meter 3', measured_at: '2026-03-02T03:31:00Z' }], related: [],
}

describe('time zones', () => {
  it('reads and writes the clock of the place', () => {
    expect(toZoned('2026-03-02T18:30:00Z', 'Asia/Dhaka')).toBe('2026-03-03T00:30')
    expect(fromZoned('2026-03-03T00:30', 'Asia/Dhaka')).toBe('2026-03-02T18:30:00.000Z')
    expect(fromZoned('2026-07-01T12:00', 'America/New_York')).toBe('2026-07-01T16:00:00.000Z')
    expect(fromZoned('2026-03-08T03:15', 'America/New_York')).toBe('2026-03-08T07:15:00.000Z') // right after the clocks changed
    expect(fromZoned('', 'UTC')).toBeNull()
  })
})

describe('what is sent', () => {
  it('leaves out what does not belong to the type', () => {
    const values = { ...sampleValues(saved), sample_type: 'soil', details: { well_type: 'tube_well', texture: 'loam' }, is_filtered: 'yes' }
    const body = sampleBody(values, SOIL)
    expect(body.details).toEqual({ texture: 'loam' })
    expect(body.is_filtered).toBeNull()
    expect(body).not.toHaveProperty('readings')
  })
  it('sends the purging time only when the well was purged', () => {
    const values = { ...blankSample('UTC', 1), sample_type: 'groundwater', details: { purged: 'no', purge_minutes: '5' } }
    expect(sampleBody(values, GROUND).details).toEqual({ purged: false })
    expect(sampleBody({ ...values, details: { purged: 'yes', purge_minutes: '5' } }, GROUND).details).toEqual({ purged: true, purge_minutes: '5' })
  })
  it('sends readings only when they changed, with the time in UTC', () => {
    const base = sampleValues(saved)
    expect(sampleBody(base, GROUND, base)).not.toHaveProperty('readings')
    const changed = { ...base, readings: { ...base.readings, ph: { ...base.readings.ph, value: '7.2' } } }
    expect(sampleBody(changed, GROUND, base).readings).toEqual([{ parameter: 'ph', value: '7.2', unit: 'pH', instrument: 'Meter 3', measured_at: '2026-03-02T03:31:00.000Z' }])
  })
  it('sends no time of collection and no containers for a planned sample', () => {
    const body = sampleBody({ ...blankSample('UTC', 1), status: 'planned', collection_date: '2026-01-01', containers: [{ type: 'glass_jar' }] }, SOIL)
    expect([body.collection_date, body.containers]).toEqual([null, []])
  })
})

describe('what is still needed', () => {
  it('asks a collected soil sample for its time, depth and container, but not a blank for its depth', () => {
    const values = { ...blankSample('UTC', 1), sampling_site_id: '4', sample_type: 'soil', collection_date: '2026-01-01' }
    expect(Object.keys(missingOf(values, SOIL))).toEqual(['collection_time', 'depth_top', 'containers'])
    expect(Object.keys(missingOf({ ...values, qc_kind: 'field_blank', time_unknown: true }, SOIL, 1))).toEqual(['time_unknown_reason'])
    expect(missingOf({ ...values, status: 'planned' }, SOIL)).toEqual({})
  })
  it('asks for a reason when a field of the collection changes', () => {
    const base = sampleValues(saved)
    expect(needsReason({ ...base, weather: 'Rain' }, base)).toBe(false)
    expect(needsReason({ ...base, depth_top: '11' }, base)).toBe(true)
  })
})

describe('copy', () => {
  it('leaves out the ID, times, place, readings', () => {
    const copy = copyOf(saved, 'UTC')
    expect([copy.field_code, copy.collection_date, copy.collection_time, copy.latitude, copy.readings.ph.value]).toEqual(['', '', '', '', ''])
    expect([copy.sampling_site_id, copy.depth_top, copy.details.well_type]).toEqual(['4', '10', 'tube_well'])
    expect(copy.containers).toEqual([expect.objectContaining({ type: 'hdpe_bottle', amount: '250', preservation_method: 'acidified', preservation_ph: '', preserved_at: '' })])
  })
  it('keeps only the visit, site and people for the next sample', () => {
    const next = nextOf(sampleValues(saved))
    expect([next.sampling_site_id, next.team, next.weather]).toEqual(['4', [5], 'Dry'])
    expect([next.field_code, next.depth_top, next.containers]).toEqual(['', '', []])
  })
})

describe('somebody else saved first', () => {
  const base = sampleValues(saved)
  it('takes their change where nothing was typed and never overwrites what was typed', () => {
    const mine = { ...base, weather: 'Rain', details: { ...base.details, well_type: 'dug_well' } }
    const theirs = { ...base, weather: 'Fog', notes: 'Pump broken', details: { ...base.details, purged: 'no' } }
    const { values, taken, conflicts } = mergeSample(base, mine, theirs)
    expect(values.weather).toBe('Rain')
    expect(values.details).toEqual({ well_type: 'dug_well', purged: 'no' })
    expect(values.notes).toBe('Pump broken')
    expect(taken.sort()).toEqual(['details.purged', 'notes'])
    expect(conflicts).toEqual([{ path: 'weather', mine: 'Rain', theirs: 'Fog' }])
  })
  it('has nothing to ask when both wrote the same', () => {
    expect(mergeSample(base, { ...base, weather: 'Fog' }, { ...base, weather: 'Fog' }).conflicts).toEqual([])
  })
})
