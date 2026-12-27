import { existsSync } from 'node:fs'
import { describe, expect, test } from 'vitest'
import { screen, within } from '@testing-library/react'
import credits from '../assets/site-types/credits.json'
import { SITE_TYPES } from '../lib/sites.js'
import { CREDITS, examplePhotoOf } from '../lib/examplePhotos.js'
import { renderApp } from './app.jsx'

describe('credits.json', () => {
  test.each(credits.map((c) => [c.file, c]))('%s has a file, author, license and source', (file, credit) => {
    expect(existsSync(`src/assets/site-types/${file}`)).toBe(true)
    expect(credit.author.trim()).not.toBe('')
    expect(credit.license).toMatch(/^CC/)
    expect(credit.license_url).toMatch(/^https:\/\/creativecommons\.org\//)
    expect(credit.source_url).toMatch(/^https:\/\//)
    expect(credit.alt.trim()).not.toBe('')
    expect(CREDITS.find((c) => c.file === file).src).toContain(file)
  })

  test('every type has its own photo, only Other has none', () => {
    const files = SITE_TYPES.map(([type]) => examplePhotoOf(type)?.file)
    expect(SITE_TYPES.filter((_, i) => !files[i]).map(([type]) => type)).toEqual(['other'])
    expect(new Set(files.filter(Boolean)).size).toBe(15)
    expect(examplePhotoOf('landfill')).toMatchObject({ file: 'soil_landfill.jpg', name: 'landfill soil' })
    expect(examplePhotoOf('riverbed').file).toBe('sediment_riverbed.jpg')
  })
})

test('the credits page lists every photo and is linked from the footer', async () => {
  await renderApp('/photo-credits')
  expect(await screen.findByRole('heading', { level: 1, name: 'Photo credits' })).toBeTruthy()
  expect(screen.getByText(/were resized/)).toBeTruthy()
  expect(screen.getByText(/keep their own Creative Commons licenses/)).toBeTruthy()
  for (const credit of credits) {
    const item = within(screen.getByRole('img', { name: credit.alt }).closest('li'))
    expect(item.getByText(new RegExp(credit.author.replace(/[()]/g, '.')))).toBeTruthy()
    expect(item.getByRole('link', { name: new RegExp(`^${credit.license}`) }).getAttribute('href')).toBe(credit.license_url)
    expect(item.getByRole('link', { name: /^Source/ }).getAttribute('href')).toBe(credit.source_url)
  }
  expect(within(screen.getByRole('contentinfo')).getByRole('link', { name: 'Photo credits' }).getAttribute('href')).toBe('/photo-credits')
})
