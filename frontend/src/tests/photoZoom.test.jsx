import { describe, expect, test, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

const photos = { src: 'blob:photo' }
vi.mock('../lib/photos.js', () => ({ loadPhoto: () => Promise.resolve(photos.src), clearPhotos: () => {} }))
const { makeUser, renderApp } = await import('./app.jsx')
const { Avatar } = await import('../components/access/ui.jsx')
const { default: PhotoZoom, place } = await import('../components/access/PhotoZoom.jsx')

describe('photo zoom', () => {
  test('keeps the photo in its box', () => {
    const tall = { width: 500, height: 1000 }
    expect(place(tall, { zoom: 1, x: 3, y: 3 })).toEqual({ zoom: 1, x: 0, y: 0 })
    expect(place(tall, { zoom: 3, x: 9, y: -9 })).toEqual({ zoom: 3, x: 0.25, y: -1 })
    expect(place(tall, { zoom: 99, x: 0, y: 0 }).zoom).toBe(5)
  })

  test('opens large, zooms with buttons, wheel and keys, and goes back', async () => {
    render(<PhotoZoom name="Rahim" photoUrl="/photo/1" onUse={() => {}} />)
    await userEvent.click(screen.getByRole('button', { name: /open the photo of rahim/i }))
    await screen.findByRole('img', { name: /photo of rahim/i })
    const save = screen.getByRole('button', { name: /save this view/i })
    expect(save.disabled).toBe(true)
    await userEvent.click(screen.getByRole('button', { name: 'Zoom in' }))
    expect(screen.getByRole('status').textContent).toBe('125%')
    expect(save.disabled).toBe(false)
    const box = screen.getByRole('group', { name: /^photo/i })
    fireEvent.keyDown(box, { key: '+' })
    expect(screen.getByRole('status').textContent).toBe('150%')
    fireEvent.wheel(box, { deltaY: 100 })
    expect(screen.getByRole('status').textContent).toBe('130%')
    await userEvent.click(screen.getByRole('button', { name: /whole photo/i }))
    expect(screen.getByRole('status').textContent).toBe('100%')
  })

  test('cannot be changed by others, and shows initials without a photo', async () => {
    const { rerender } = render(<PhotoZoom name="Rahim Ali" photoUrl="/photo/1" />)
    await userEvent.click(screen.getByRole('button', { name: /open the photo/i }))
    expect(screen.queryByRole('button', { name: /save this view/i })).toBeNull()
    rerender(<PhotoZoom name="Rahim Ali" photoUrl={null} />)
    expect(screen.getByText('RA')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /open the photo/i })).toBeNull()
  })

  test('the photo in the top bar opens the zoom, the name opens the account menu', async () => {
    await renderApp('/dashboard/profile', { ...makeUser('researcher', []), photo_url: '/photo/1' })
    const bar = within(await screen.findByRole('banner'))
    await userEvent.click(bar.getByRole('button', { name: /open the photo/i }))
    // Outside the bar: its blur would trap a fixed window.
    expect(screen.getByRole('banner').contains(screen.getByRole('dialog'))).toBe(false)
    expect(screen.queryByRole('menu')).toBeNull()
    await userEvent.click(screen.getAllByRole('button', { name: 'Close' }).at(-1))
    await userEvent.click(bar.getByRole('button', { name: 'Account menu' }))
    expect(screen.getByRole('menuitem', { name: 'Log out' })).toBeTruthy()
  })

  test('an avatar whose photo was cleared from memory loads it again, a broken file shows initials', async () => {
    const { container } = render(<Avatar name="Rahim Ali" photoUrl="/photo/1" />)
    await waitFor(() => expect(container.querySelector('img')?.src).toBe('blob:photo'))
    photos.src = 'blob:again'
    fireEvent.error(container.querySelector('img'))
    await waitFor(() => expect(container.querySelector('img').src).toBe('blob:again'))
    fireEvent.error(container.querySelector('img'))
    expect(await screen.findByText('RA')).toBeTruthy()
    photos.src = 'blob:photo'
  })
})
