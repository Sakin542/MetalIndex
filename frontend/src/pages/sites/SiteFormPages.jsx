import { useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { MapPin, MapPinPlus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { PageHeader } from '../../components/dashboard/ui.jsx'
import { Notice } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { SITES_HOME, WithSite } from '../../components/site/frame.jsx'
import Attach from '../../components/site/Attach.jsx'
import { usePhotoQueue } from '../../components/site/PhotoQueue.jsx'
import SiteForm from '../../components/site/SiteForm.jsx'

const SAVED = { state: { saved: true } } // see LeaveGuard

function Register({ preset, onAgain }) {
  const { summary } = useWorkspace()
  const navigate = useNavigate()
  const queue = usePhotoQueue()
  const [project, setProject] = useState(preset)
  const [saved, setSaved] = useState(null)
  const finish = ({ site, button }) => (button === 'again' ? onAgain(site, project) : navigate(`${SITES_HOME}/${site.id}`, { ...SAVED, replace: true }))
  const onSaved = ({ data: site }, button, values) => {
    summary.reload()
    const note = values.note_body.trim() ? { category: values.note_category, body: values.note_body.trim() } : null
    const result = { site, button, note }
    if (note || queue.items.length) setSaved(result)
    else finish(result)
  }
  if (saved) return <Attach id={saved.site.id} message={`Site ${saved.site.site_code} is registered. Its photos and note are being added.`} note={saved.note} queue={queue} onDone={() => finish(saved)} />
  return <SiteForm project={project} onProject={setProject} queue={queue} onSaved={onSaved} buttons={[['save', 'Register site'], ['again', 'Save and add another']]} onCancel={() => navigate(SITES_HOME)} />
}

export function NewSite() {
  const [query] = useSearchParams()
  const id = query.get('project_id')
  const request = useApi(id ? `/projects/${id}` : null, {}, null, { live: false })
  const [again, setAgain] = useState({ round: 0, site: null, project: null })
  const preset = again.project ?? (request.data?.can.add_sites ? request.data : null)
  const top = useRef(null)
  const onAgain = (site, project) => {
    setAgain((a) => ({ round: a.round + 1, site, project }))
    top.current.scrollIntoView({ block: 'start' })
  }
  return (
    <div ref={top} className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapPinPlus} title="Register site" desc="A name, a project, a type and coordinates are enough. Everything else can be added later." />
      {again.site && <Notice ok>Site {again.site.site_code} ({again.site.site_name}) is registered. <Link to={`${SITES_HOME}/${again.site.id}`} className="font-semibold underline">Open it</Link></Notice>}
      {request.data && !preset && <Notice>Sites cannot be added to {request.data.name}. Choose another project.</Notice>}
      {id && request.loading ? <p role="status" className="py-10 text-center text-[13px] text-ink/70">Loading the project…</p> : <Register key={again.round} preset={preset} onAgain={onAgain} />}
    </div>
  )
}

function Edit({ site, reload }) {
  const { summary } = useWorkspace()
  const navigate = useNavigate()
  const home = `${SITES_HOME}/${site.id}`
  if (!site.can.update) return <Navigate to={home} replace />
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapPin} title={`Edit ${site.site_name}`} desc={`${site.site_code}, ${site.project.name}. Photos and notes are changed on the page of the site.`} />
      <SiteForm key={site.version} site={site} onSaved={() => { summary.reload(); navigate(home, { ...SAVED, replace: true }) }} onReload={reload} onCancel={() => navigate(home)} />
    </div>
  )
}

/** Not live: the form starts from this version, and the API refuses to overwrite a newer one. */
export function EditSite() {
  return <WithSite live={false}>{(context) => <Edit {...context} />}</WithSite>
}
