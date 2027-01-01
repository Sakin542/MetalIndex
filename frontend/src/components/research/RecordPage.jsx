import { useCallback, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Archive, Download, FileUp, Pencil, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api, apiError } from '../../lib/api.js'
import { can, humanize } from '../../lib/access.js'
import { STATUS } from '../../lib/research.js'
import { BTN, BTN_GHOST, DataTable, Empty, ICON_BTN, INPUT, Modal, PageHeader, PANEL, SearchBox, TD, TH } from '../dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Pagination, StatusBadge } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { useWorkspace } from './context.js'
import { Details, RecordField, startValues, toBody } from './fields.jsx'
import Files from './Files.jsx'

export const Status = ({ value }) => (value ? <StatusBadge map={STATUS} value={value} /> : '–')
export const LINK = 'text-left font-semibold text-[#0b7a86] hover:underline'

/** Projects as a filter. Without projects.view the list stays closed. */
export function ProjectFilter({ value, onChange, all = 'All projects', required = false }) {
  const { data } = useApi('/projects', { per_page: 100 })
  return (
    <select aria-label="Project" value={value} onChange={(e) => onChange(e.target.value)} className={`${INPUT} ${required ? '' : 'sm:w-52'}`}>
      <option value="">{required ? 'Choose a project' : all}</option>
      {(data ?? []).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
    </select>
  )
}

/** Create or edit. fixed fields are chosen once. */
export function RecordForm({ config, row, preset, onDone, onClose }) {
  const workspace = useWorkspace()
  const fields = config.fields.filter((f) => (row ? !f.fixed && !f.onlyNew : !f.onlyEdit) && (!f.when || f.when(row, workspace)))
  const initial = startValues(fields, row, { ...config.preset?.(workspace), ...preset })
  return (
    <FormDialog
      title={row ? `Edit ${config.one}` : `New ${config.one}`} submitLabel={config.submitLabel && !row ? config.submitLabel : 'Save'} wide={fields.length > 4} initial={initial}
      send={(values) => {
        const body = toBody(config.clean?.(values) ?? values)
        return row ? api.put(`/${config.path}/${row.id}`, body) : api.post(config.createPath ?? `/${config.path}`, body, { timeout: 120000 })
      }}
      onDone={onDone} onClose={onClose}
    >
      {(form) => (
        <div className="grid gap-3.5 sm:grid-cols-2">
          {fields.filter((f) => !f.show || f.show(form.values)).map((f) => <RecordField key={f.key} field={f} form={form} row={row} />)}
        </div>
      )}
    </FormDialog>
  )
}

/** Rows of a CSV file. The API checks every row first and saves all or nothing. */
function ImportDialog({ config, onDone, onClose }) {
  const [errors, setErrors] = useState([])
  const { path, columns, example, title } = config.import
  const template = `data:text/csv;charset=utf-8,${encodeURIComponent(`${columns.join(',')}\n${example}\n`)}`
  return (
    <FormDialog
      title={title} submitLabel="Import" wide initial={{ project_id: '', file: null }}
      send={(values) => {
        setErrors([])
        return api.post(path, toBody(values), { timeout: 120000 }).catch((err) => {
          setErrors(err.response?.data?.errors?.file ?? [])
          throw err
        })
      }}
      onDone={onDone} onClose={onClose}
    >
      {(form) => (
        <>
          <p className="text-[13px] text-ink/75">A CSV file with these columns: <code className="wrap-anywhere">{columns.join(', ')}</code>. Up to 1,000 rows; if one row has a mistake, nothing is saved. <a href={template} download={`${config.path}-template.csv`} className="font-semibold text-[#0b7a86] underline">Download a template</a></p>
          <RecordField field={PROJECT} form={form} />
          <RecordField field={{ key: 'file', label: 'CSV file', type: 'file', accept: '.csv,text/csv', required: true }} form={errors.length > 1 ? { ...form, errors: { ...form.errors, file: undefined } } : form} />
          {errors.length > 1 && <ul role="alert" className="max-h-40 list-disc space-y-0.5 overflow-y-auto rounded-xl bg-red-50 py-2.5 pl-8 pr-4 text-[12.5px] text-red-700">{errors.map((text) => <li key={text}>{text}</li>)}</ul>}
        </>
      )}
    </FormDialog>
  )
}

export const PROJECT = { key: 'project_id', label: 'Project', type: 'record', required: true, fixed: true, record: { path: () => '/projects', name: (x) => x.name, relation: 'project', empty: 'Ask a project manager to add you to a project.' } }

function Opened({ config, id, onClose }) {
  const workspace = useWorkspace()
  const request = useApi(`/${config.path}/${id}`)
  return (
    <Modal title={humanize(config.one)} wide onClose={onClose}>
      <Loadable request={request}>
        {(row) => (
          <>
            <Details rows={config.details(row, workspace)} />
            {config.more?.(row, workspace)}
            {config.attach && <Files type={config.attach} id={row.id} />}
          </>
        )}
      </Loadable>
    </Modal>
  )
}

/** One step of a record, e.g. receive or sign off: { key, label, icon, can, title, text, danger, fields, send(row, values), submitLabel } */
function StepDialog({ step, row, onDone, onClose }) {
  if (!step.fields) {
    return (
      <ConfirmDialog title={step.title(row)} consequences={step.text} confirmLabel={step.submitLabel ?? step.label} danger={step.danger} onConfirm={async () => onDone((await step.send(row, {})).data)} onClose={onClose} />
    )
  }
  return (
    <FormDialog title={step.title(row)} submitLabel={step.submitLabel ?? step.label} initial={startValues(step.fields, null)} send={(values) => step.send(row, toBody(values))} onDone={onDone} onClose={onClose}>
      {(form) => (
        <>
          {step.text && <p className="text-[13px] text-ink/75">{step.text.join(' ')}</p>}
          {step.fields.filter((f) => !f.show || f.show(form.values)).map((f) => <RecordField key={f.key} field={f.required instanceof Function ? { ...f, required: f.required(form.values) } : f} form={form} />)}
        </>
      )}
    </FormDialog>
  )
}

/** Workflow buttons of a row (can: name in row.can, or a function); onDone(body) after each. A step with now(row) has no dialog, e.g. a download. */
export function Steps({ steps, row, onDone, onFail }) {
  const [open, setOpen] = useState(null)
  const start = (step) => (step.now ? step.now(row).then((r) => r?.data?.message && onDone(r.data), (err) => onFail?.(apiError(err).message)) : setOpen(step))
  return (
    <>
      {steps.filter((s) => (s.can instanceof Function ? s.can(row) : row.can?.[s.can])).map((s) => (
        <button key={s.key} type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={s.title(row)} onClick={() => start(s)}>
          <s.icon className="h-4 w-4" aria-hidden="true" /> {s.label}
        </button>
      ))}
      {open && <StepDialog step={open} row={row} onDone={(body) => { setOpen(null); onDone(body) }} onClose={() => setOpen(null)} />}
    </>
  )
}

/** The rows with their buttons and dialogs. onDone(body) after something was saved. */
export function RecordTable({ config, rows, onDone, onFail }) {
  const { p } = useWorkspace()
  const [dialog, setDialog] = useState(null)
  const close = () => setDialog(null)
  const done = (body) => {
    close()
    onDone(body)
  }
  const first = (row, content) => {
    if (config.href) return <Link to={config.href(row)} className={LINK}>{content}</Link>
    return config.details ? <button type="button" className={LINK} onClick={() => setDialog({ kind: 'open', row })}>{content}</button> : content
  }
  return (
    <>
      <div className="overflow-x-auto">
        <DataTable className="min-w-260">
          <thead className="border-b border-ink/8">
            <tr>{[...config.columns.map(([label]) => label), ...(config.noActions ? [] : ['Actions'])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr>
          </thead>
          <tbody className="divide-y divide-ink/6">
            {rows.map((row) => (
              <tr key={row.id}>
                {config.columns.map(([label, render], i) => <td key={label} className={TD}>{i === 0 ? first(row, render(row, p)) : (render(row, p) ?? '–')}</td>)}
                {!config.noActions && (
                  <td className={TD}>
                    <span className="flex flex-wrap items-center gap-1">
                      <Steps steps={config.steps ?? []} row={row} onDone={done} onFail={onFail} />
                      {row.can?.update && config.fields && <button type="button" className={ICON_BTN} title="Edit" aria-label={`Edit ${config.name(row)}`} onClick={() => setDialog({ kind: 'form', row })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>}
                      {row.can?.delete && <button type="button" className={ICON_BTN} title="Archive" aria-label={`Archive ${config.name(row)}`} onClick={() => setDialog({ kind: 'archive', row })}><Archive className="h-4 w-4" aria-hidden="true" /></button>}
                    </span>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </DataTable>
      </div>
      {dialog?.kind === 'form' && <RecordForm config={config} row={dialog.row} onDone={done} onClose={close} />}
      {dialog?.kind === 'open' && <Opened config={config} id={dialog.row.id} onClose={close} />}
      {dialog?.kind === 'archive' && (
        <ConfirmDialog
          title={`Archive ${config.name(dialog.row)}?`} confirmLabel="Archive" danger consequences={['It disappears from the lists. Its history is kept.']}
          onConfirm={async () => done((await api.delete(`/${config.path}/${dialog.row.id}`)).data)} onClose={close}
        />
      )}
    </>
  )
}

/**
 * List of one kind of research record with search, filters, forms and its steps.
 * The buttons follow `can` of each row and `can_create`: the API decides (see modules.jsx for the configs).
 */
export default function RecordPage({ config, header, embedded = false, fixedParams = {} }) {
  const workspace = useWorkspace()
  const { user, summary, readOnly } = workspace
  const navigate = useNavigate()
  const [query] = useSearchParams()
  const [params, setParams] = useListParams({ search: '', ...(config.project ? { project_id: '' } : {}), ...Object.fromEntries((config.filters ?? []).map(({ key }) => [key, ''])) })
  const request = useApi(`/${config.path}`, { ...params, ...fixedParams })
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const close = () => setDialog(null)
  const fail = (message) => setResult({ ok: false, message })
  const done = ({ message }) => {
    close()
    setResult({ ok: true, message })
    request.reload()
    summary.reload()
  }
  const exportCsv = async () => {
    const { page: _page, ...filters } = params
    try {
      await downloadFromApi(`/${config.path}/export`, { ...filters, ...fixedParams }, `${config.path}.csv`)
    } catch (err) {
      fail(apiError(err).message)
    }
  }
  const mayCreate = config.fields && (config.creates ? can(user, config.creates) && !readOnly : request.meta?.can_create)
  const tools = (
    <>
      {header?.(params)}
      {request.data?.length > 0 && <button type="button" className={BTN_GHOST} onClick={exportCsv}><Download className="h-4 w-4" aria-hidden="true" /> Export CSV</button>}
      {config.import && can(user, config.import.permission) && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setDialog('import')}><FileUp className="h-4 w-4" aria-hidden="true" /> Import CSV</button>}
      {mayCreate && <button type="button" className={BTN} onClick={() => setDialog('form')}><Plus className="h-4 w-4" aria-hidden="true" /> {config.newLabel ?? `New ${config.one}`}</button>}
    </>
  )

  return (
    <div className={embedded ? 'space-y-4' : 'space-y-5 p-4 sm:p-6'}>
      {!embedded && <PageHeader icon={config.icon} title={config.title} desc={config.desc}>{tools}</PageHeader>}
      {config.Follow && <config.Follow refresh={request.refresh} />}
      <Notice ok={result.ok}>{result.message}</Notice>
      <section className={PANEL} aria-label={config.title}>
        <div className="filter-row border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder={`Search ${config.title.toLowerCase()}`} />
          {config.project && !fixedParams.project_id && <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />}
          {(config.filters ?? []).map(({ key, all, options }) => (
            <select key={key} aria-label={all.replace(/^All /, '')} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={`${INPUT} sm:w-44`}>
              <option value="">{all}</option>
              <Options list={options} />
            </select>
          ))}
          {embedded && <span className="contents">{tools}</span>}
        </div>
        <Loadable request={request} empty={<Empty icon={config.icon} title={`No ${config.title.toLowerCase()} found`}>{mayCreate ? config.empty : 'Records appear here when somebody in your projects adds them.'}</Empty>}>
          {(rows) => <RecordTable config={config} rows={rows} onDone={done} onFail={fail} />}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>

      {(dialog === 'form' || (query.get('new') && mayCreate)) && (
        <RecordForm
          config={config} preset={{ ...(params.project_id ? { project_id: Number(params.project_id) } : {}), ...fixedParams }}
          onDone={(body) => { setParams({ new: null }); done(body); if (config.after) navigate(config.after(body.data)) }} onClose={() => { setParams({ new: null }); close() }}
        />
      )}
      {dialog === 'import' && <ImportDialog config={config} onDone={done} onClose={close} />}
    </div>
  )
}

/** Several lists on one page. The filters of a list are dropped when another one opens. tabs: [key, label, content] */
export function Tabs({ label, tabs }) {
  const [query] = useSearchParams()
  const open = tabs.find(([key]) => key === query.get('tab')) ?? tabs[0]
  return (
    <>
      <nav aria-label={label} className="flex gap-1 overflow-x-auto border-b border-ink/12 print:hidden">
        {tabs.map(([key, text]) => (
          <Link key={key} to={`?tab=${key}`} aria-current={key === open[0] ? 'page' : undefined} className={`whitespace-nowrap border-b-2 px-3.5 py-2 text-[13.5px] font-semibold focus-visible:-outline-offset-2 ${key === open[0] ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/65 hover:text-ink'}`}>{text}</Link>
        ))}
      </nav>
      <div key={open[0]}>{open[2]}</div>
    </>
  )
}
