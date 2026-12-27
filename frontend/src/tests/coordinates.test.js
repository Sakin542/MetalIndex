import { expect, test } from 'vitest'
import { parseCoordinate, suggestArea, toDms } from '../lib/coordinates.js'
import { lostFields } from '../lib/sites.js'

// The same cases as backend/tests/Unit/Sites/CoordinateTest.php: page and API must read alike.
test.each([
  ['23.7104167', 'latitude', 23.7104167], ['-23.7104167', 'latitude', -23.7104167], ['23.71041666', 'latitude', 23.7104167],
  ['23°42\'37.5"N', 'latitude', 23.7104167], ['23°42\'37.5"S', 'latitude', -23.7104167], ['90°24\'26.8"E', 'longitude', 90.4074444], ['90°24\'26.8"W', 'longitude', -90.4074444],
  ['N 23°42\'37.5"', 'latitude', 23.7104167], ['23 42 37.5 n', 'latitude', 23.7104167], ['23° 42′ 37.5″ S', 'latitude', -23.7104167], ['90°24.446667\'E', 'longitude', 90.4074445], ['23.5 S', 'latitude', -23.5],
  ['-0', 'latitude', 0], ['91', 'latitude', 91],
])('%s is read as a %s', (text, axis, expected) => expect(parseCoordinate(text, axis)).toBe(expected))

test.each([
  ['near the bridge', 'latitude'], ['23°42\'37.5"E', 'latitude'], ['90 24 26 N', 'longitude'], ['-23.5 S', 'latitude'], ['N 23.5 N', 'latitude'], ['23°60\'00"N', 'latitude'], ['23°42\'60"N', 'latitude'],
  ['23.7, 90.4', 'latitude'], ['23,71', 'latitude'], ['1e1', 'latitude'], ['', 'latitude'],
])('%s is not guessed', (text, axis) => expect(parseCoordinate(text, axis)).toBeNull())

test('degrees, minutes and seconds in all four directions, there and back', () => {
  expect(toDms(23.7104167, 'latitude')).toBe('23°42\'37.50"N')
  expect(toDms(-23.7104167, 'latitude')).toBe('23°42\'37.50"S')
  expect(toDms(90.4074444, 'longitude')).toBe('90°24\'26.80"E')
  expect(toDms(-90.4074444, 'longitude')).toBe('90°24\'26.80"W')
  expect(toDms(23.9999999, 'latitude')).toBe('24°00\'00.00"N') // never 60 seconds
  expect(parseCoordinate(toDms(-33.8567844, 'latitude'), 'latitude')).toBeCloseTo(-33.8567844, 5)
})

test('the area is suggested from borders in the project, without asking a service', async () => {
  expect(await suggestArea({ lat: 23.7046, lng: 90.4066 })).toEqual({ division: 'Dhaka', district: 'Dhaka' })
  expect(await suggestArea({ lat: 48.2, lng: 16.4 })).toBeNull()
})

test('a new type names the filled fields it does not have', () => {
  const values = { site_type: 'river', type_description: '', details: { water_name: 'Turag', flow_direction: '' } }
  expect(lostFields(values, 'canal')).toEqual([])
  expect(lostFields(values, 'tube_well')).toEqual(['water_name'])
  expect(lostFields({ site_type: 'other', type_description: 'Spring', details: {} }, 'river')).toEqual(['type_description'])
})
