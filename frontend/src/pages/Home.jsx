import Hero from '../components/home/Hero.jsx'
import Features from '../components/home/Features.jsx'
import Coverage from '../components/home/Coverage.jsx'
import Workflow from '../components/home/Workflow.jsx'
import MapSection from '../components/home/MapSection.jsx'
import Explore from '../components/home/Explore.jsx'
import About from '../components/home/About.jsx'

// Navbar links scroll to these sections: #analysis, #data, #projects, #map, #reports, #about.
export default function Home() {
  return (
    <>
      <Hero />
      <Features />
      <Coverage />
      <Workflow />
      <MapSection />
      <Explore />
      <About />
    </>
  )
}
