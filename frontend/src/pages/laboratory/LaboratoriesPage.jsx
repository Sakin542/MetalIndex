import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { BadgeCheck, Download, FileText, Landmark, Microscope, Pencil, Plus, Ruler, Search } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { api } from '../../lib/api.js'
import { countryOf } from '../../lib/metals.js'
import { LAB_ROLES, LAB_STATES, LAB_TYPES, labPath, METHOD_KINDS, OFFERED_TYPES, publishedPath, typesText } from '../../lib/laboratory.js'
import { labelOf } from '../../lib/research.js'
import { useCountries } from '../../data/countries.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, Table } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { LINK, Tabs } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick } from '../../components/samples/parts.jsx'
import { Check, useMessage } from '../../components/custody/parts.jsx'
import { MetalSelect, useMetalNames } from '../../components/metals/select.jsx'
import { CapabilityList, FactsNote } from '../../components/laboratory/CapabilityList.jsx'
import ProfileDialog from '../../components/laboratory/ProfileDialog.jsx'
import PublishedDialog from '../../components/laboratory/PublishedDialog.jsx'
import { EditDialog, LabState, NotSet, SourceLine } from '../../components/laboratory/parts.jsx'
import { exportList, ReportTable } from '../../components/laboratory/ReportTable.jsx'

const Filters = ({ children }) => <div className="flex flex-wrap items-center gap-2.5 [&>select]:w-full sm:[&>select]:w-auto">{children}</div>

function List() {
  const { readOnly } = useWorkspace()
  const navigate = useNavigate()
  const [f, set] = useListParams({ search: '', status: '', type: '' })
  const [text, setText] = useDebouncedInput(f.search, (search) => set({ search }))
  const request = useApi('/laboratories', f)
  const live = useLaboratoryLive(request.refresh, (m) => m.kind !== 'report')
  const [adding, setAdding] = useState(false)
  const create = request.meta?.can_create && !readOnly
  const add = create && <button type="button" className={BTN} onClick={() => setAdding(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New laboratory</button>
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Filters><SearchBox value={text} onChange={setText} placeholder="Search name, code or city" /><Pick label="State" all="All states" value={f.status} list={LAB_STATES} onChange={(status) => set({ status })} /><Pick label="Type" all="All types" value={f.type} list={LAB_TYPES} onChange={(type) => set({ type })} /></Filters>
        <span className="flex flex-wrap items-center gap-3"><LiveState live={live} />{add}</span>
      </div>
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={Microscope} title={f.search || f.status || f.type ? 'No laboratory matches' : 'No laboratories yet'}>{f.search || f.status || f.type ? 'Change the filters.' : create ? 'Add the laboratory that analyses your samples. It starts as a draft.' : 'An owner or admin of the organization adds them.'}</Empty>}>
          {(rows) => (
            <>
              <Table
                heads={['Laboratory', 'State', 'Type', 'City', 'Accepts', 'People', 'Instruments', 'Methods', 'Your role']}
                rows={rows.map((l) => [l.id, [
                  <span key="n"><Link to={labPath(l.id)} className={`${LINK} wrap-anywhere`}>{l.name}</Link><span className="block text-[12px] text-ink/70">{[l.laboratory_code, l.name_bn].filter(Boolean).join(', ')}</span></span>, <LabState key="s" value={l.status} />, l.type ? labelOf(LAB_TYPES, l.type) : <NotSet key="t" />,
                  [l.city, l.country && countryOf(l.country)].filter(Boolean).join(', '), typesText(l.sample_types) || <NotSet key="a" />, l.people_count, l.instruments_count, l.methods_count, l.role && labelOf(LAB_ROLES, l.role),
                ]])}
              />
              <Pagination meta={request.meta} onPage={(page) => set({ page })} />
            </>
          )}
        </Loadable>
      </section>
      {adding && <ProfileDialog onClose={() => setAdding(false)} onDone={({ data }) => navigate(labPath(data.id))} />}
    </div>
  )
}

/** Which laboratory can measure this metal in this sample type? */
function Capabilities() {
  const [f, set] = useListParams({ metal: '', sample_type: '', date: '' })
  const ready = f.metal && f.sample_type
  const request = useApi(ready ? '/capabilities' : null, { metal_id: f.metal, sample_type: f.sample_type, date: f.date }, `${f.metal}-${f.sample_type}-${f.date}`)
  const live = useLaboratoryLive(request.refresh, (m) => m.kind !== 'report' && m.kind !== 'member')
  return (
    <Section icon={Search} title="Which laboratory can measure this?" action={<LiveState live={live} />}>
      <div className="grid gap-3.5 border-b border-ink/8 p-4 sm:grid-cols-3 sm:p-5">
        <MetalSelect label="Metal or form" value={f.metal} onChange={(metal) => set({ metal })} empty="Choose a metal" hint="Chromium VI is not total chromium. Each needs its own method." />
        <Field label="Sample type"><select value={f.sample_type} onChange={(e) => set({ sample_type: e.target.value })} className={INPUT}><option value="">Choose</option><Options list={OFFERED_TYPES} /></select></Field>
        <Field label="Date of the test" hint="Accreditation is looked up for this day. Empty: today."><input type="date" value={f.date} onChange={(e) => set({ date: e.target.value })} className={INPUT} /></Field>
      </div>
      {!ready ? <Empty icon={Search} title="Choose a metal and a sample type" /> : <Loadable request={request}>{(rows) => <><CapabilityList rows={rows} />{rows.length > 0 && <FactsNote />}</>}</Loadable>}
    </Section>
  )
}

/** The published methods. That one is listed says nothing about a laboratory. */
function Catalogue() {
  const { readOnly } = useWorkspace()
  const [f, set] = useListParams({ search: '', metal_id: '' })
  const [text, setText] = useDebouncedInput(f.search, (search) => set({ search }))
  const request = useApi('/analytical-methods', f)
  const live = useLaboratoryLive(request.refresh, (m) => m.kind === 'method')
  const names = useMetalNames()
  const [adding, setAdding] = useState(false)
  const { say, notice } = useMessage()
  const filtered = f.search || f.metal_id
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Filters><SearchBox value={text} onChange={setText} placeholder="Search code, title or technique" /><MetalSelect filter label="Metal" value={f.metal_id} onChange={(metal_id) => set({ metal_id })} className="sm:w-auto!" /></Filters>
        <span className="flex flex-wrap items-center gap-3"><LiveState live={live} />{request.meta?.can_create && !readOnly && <button type="button" className={BTN} onClick={() => setAdding(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New published method</button>}</span>
      </div>
      <p className="max-w-[80ch] text-[13px] text-ink/75">Published methods are a reference. That a method is listed here does not mean that a laboratory uses it or is accredited for it.</p>
      {notice}
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={Ruler} title={filtered ? 'No method matches' : 'No published method yet'}>{filtered ? 'Change the filters.' : 'They are added with their official document.'}</Empty>}>
          {(rows) => (
            <>
              <Table
                free heads={['Method', 'Title', 'Type', 'Revision', 'Metals in the document', 'Source']}
                rows={rows.map((m) => [m.id, [
                  <Link key="c" to={publishedPath(m.id)} className={`${LINK} whitespace-nowrap`}>{m.method_code}</Link>, <span key="n" className="wrap-anywhere">{m.name}<span className="block text-[12px] text-ink/70">{m.technique}</span></span>, labelOf(METHOD_KINDS, m.kind),
                  [m.revision, m.published].filter(Boolean).join(', '), m.metals.length ? names(m.metals.map((x) => x.id)) || m.metals.map((x) => x.symbol).join(', ') : <NotSet key="m" />, <SourceLine key="s" row={m} />,
                ]])}
              />
              <Pagination meta={request.meta} onPage={(page) => set({ page })} />
            </>
          )}
        </Loadable>
      </section>
      {adding && <PublishedDialog onClose={() => setAdding(false)} onDone={({ message }) => { setAdding(false); say(message); request.refresh() }} />}
    </div>
  )
}

function Reports() {
  const [f, set] = useListParams({ search: '', state: '' })
  const [text, setText] = useDebouncedInput(f.search, (search) => set({ search }))
  const request = useApi('/laboratory-reports', f)
  const live = useLaboratoryLive(request.refresh, (m) => m.kind === 'report')
  const { say, notice } = useMessage()
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Filters><SearchBox value={text} onChange={setText} placeholder="Search number or customer" /><ReportTable.States value={f.state} onChange={(state) => set({ state })} /></Filters>
        <span className="flex flex-wrap items-center gap-3"><LiveState live={live} /><button type="button" className={BTN_GHOST} onClick={() => exportList(f, say)}><Download className="h-4 w-4" aria-hidden="true" /> CSV</button></span>
      </div>
      {notice}
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={FileText} title={f.search || f.state ? 'No report matches' : 'No laboratory reports yet'}>{f.search || f.state ? 'Change the filters.' : 'A laboratory adds them on its own page, under Reports.'}</Empty>}>
          {(rows) => <><ReportTable rows={rows} /><Pagination meta={request.meta} onPage={(page) => set({ page })} /></>}
        </Loadable>
      </section>
    </div>
  )
}

const bodyForm = (b = {}) => ({ ...Object.fromEntries(['name', 'short_name', 'country', 'source_name', 'source_url'].map((key) => [key, b[key] ?? ''])), checked: false })
const BODY_LABELS = { name: 'Name', short_name: 'Short name', country: 'Country', source_name: 'Source', source_url: 'Official page', checked: 'I checked it' }
const bodyBody = (v) => Object.fromEntries(Object.entries(v).map(([key, value]) => [key, value === '' ? null : value]))
function BodyFields({ form }) {
  const { errors, bind } = form
  const countries = useCountries()
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Name" required error={errors.name}><input maxLength={255} {...bind('name')} /></Field><Field label="Short name" error={errors.short_name}><input maxLength={40} {...bind('short_name')} /></Field>
        <Field label="Country" error={errors.country} hint="Empty: international."><select {...bind('country')}><option value="">International</option><Options list={countries} /></select></Field><Field label="Source" error={errors.source_name}><input maxLength={255} {...bind('source_name')} /></Field>
      </div>
      <Field label="Official page" error={errors.source_url}><input type="url" maxLength={500} {...bind('source_url')} /></Field>
      <Check form={form} name="checked">I opened the official page today and compared the name with it.</Check>
    </>
  )
}
function Bodies() {
  const { readOnly } = useWorkspace()
  const request = useApi('/accreditation-bodies')
  const live = useLaboratoryLive(request.refresh, (m) => m.kind === 'accreditation' && m.laboratory_id === null)
  const [open, setOpen] = useState(null)
  const { say, notice } = useMessage()
  const change = request.meta?.can_create && !readOnly
  const props = { onClose: () => setOpen(null), onDone: ({ message }) => { setOpen(null); say(message); request.refresh() } }
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-[80ch] text-[13px] text-ink/75">Who accredits laboratories. On 1 January 2026 ILAC and IAF became one organization, Global Accreditation Cooperation Incorporated. Older certificates can still show the ILAC MRA mark.</p>
        <span className="flex flex-wrap items-center gap-3"><LiveState live={live} />{change && <button type="button" className={BTN} onClick={() => setOpen({})}><Plus className="h-4 w-4" aria-hidden="true" /> New body</button>}</span>
      </div>
      {notice}
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={Landmark} title="No accreditation body yet">{change ? 'Add one with its official page, for example the accreditation board of your country.' : 'Quality people and managers of a laboratory add them.'}</Empty>}>
          {(rows) => <Table free heads={['Name', 'Country', 'Source', ...(change ? ['Edit'] : [])]} rows={rows.map((b) => [b.id, [<span key="n" className="font-semibold wrap-anywhere">{b.name}{b.short_name && ` (${b.short_name})`}</span>, countryOf(b.country), <SourceLine key="s" row={b} />, ...(change ? [<button key="e" type="button" className={BTN_GHOST} aria-label={`Edit ${b.name}`} onClick={() => setOpen(b)}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>] : [])]])} />}
        </Loadable>
      </section>
      {open && (open.id ? (
        <EditDialog {...props} title={`Edit ${open.name}`} row={open} formOf={bodyForm} labels={BODY_LABELS} url={`/accreditation-bodies/${open.id}`} load={async () => (await api.get('/accreditation-bodies')).data.data.find((b) => b.id === open.id)} toBody={bodyBody}>{(form) => <BodyFields form={form} />}</EditDialog>
      ) : <FormDialog {...props} clear title="New accreditation body" submitLabel="Add" initial={bodyForm()} send={(v) => api.post('/accreditation-bodies', bodyBody(v))}>{(form) => <BodyFields form={form} />}</FormDialog>)}
    </div>
  )
}

export default function LaboratoriesPage() {
  const options = useLaboratoryOptions().data
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Microscope} title="Laboratories" desc="Who works there, which instruments and methods they use, what they are accredited for and which reports they issued." />
      <Tabs
        label="Laboratories"
        tabs={[['laboratories', 'Laboratories', <List key="l" />], ['capabilities', 'Capability search', <Capabilities key="c" />], ['reports', 'Reports', <Reports key="r" />], ['methods', 'Published methods', <Catalogue key="m" />], ['bodies', 'Accreditation bodies', <Bodies key="b" />]]}
      />
      {options && !options.virus_scanner && <p className="flex items-start gap-2 text-[12.5px] text-ink/70"><BadgeCheck className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> No virus scanner is set up for this MetalIndex. New files are marked “Not scanned for viruses”.</p>}
    </div>
  )
}
