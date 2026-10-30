import { Link } from 'react-router-dom'

export default function NotFound() {
  return (
    <section className="mx-auto max-w-xl px-4 py-24 text-center">
      <p className="font-display text-7xl font-bold text-leaf-600">404</p>
      <h1 className="mt-4 font-display text-3xl font-semibold text-ink">Page not found</h1>
      <p className="mt-3 text-ink-soft">This sampling site doesn't exist on our map.</p>
      <Link to="/" className="mt-8 inline-flex rounded-full bg-leaf-600 px-6 py-3 font-semibold text-white hover:bg-leaf-700">
        Back to home
      </Link>
    </section>
  )
}
