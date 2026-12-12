import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import Navbar from '../components/Navbar.jsx'
import Footer from '../components/Footer.jsx'
import LeafTilesBackground from '../components/LeafTilesBackground.jsx'

export default function MainLayout() {
  const { pathname, hash, key } = useLocation()

  // Scroll to the homepage section named in the hash (sections use scroll-mt to clear the sticky navbar).
  useEffect(() => {
    if (!hash) {
      window.scrollTo({ top: 0, behavior: pathname === '/' ? 'smooth' : 'auto' })
      return
    }
    const frame = requestAnimationFrame(() => {
      document.getElementById(hash.slice(1))?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    })
    return () => cancelAnimationFrame(frame)
  }, [pathname, hash, key])

  return (
    <div className="relative isolate flex min-h-screen flex-col">
      <LeafTilesBackground />
      <Navbar />
      <main className="flex-1">
        <Outlet />
      </main>
      <Footer />
    </div>
  )
}
