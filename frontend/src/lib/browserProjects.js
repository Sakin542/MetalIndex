// Projects and sites that the first version of the dashboard saved in this browser (localStorage). They
// are only read here, and removed after an import when the person asks for it. The samples and measurements
// next to them stay where they are; the two maps tell later which project and site they belong to.
const KEY = 'metalindex.db'
const IMPORTED = 'metalindex.imported-projects'
const IMPORTED_SITES = 'metalindex.imported-sites'

const read = (key) => {
  try {
    return JSON.parse(localStorage.getItem(key))
  } catch {
    return null // damaged, or storage is blocked
  }
}

/** [{ record, example }]. Examples came with the old dashboard. */
export function browserProjects() {
  const saved = read(KEY)
  if (!Array.isArray(saved?.projects)) return []
  return saved.projects.map((record) => ({ record, example: saved.sample === true && /^prj-[1-5]$/.test(record?.id) }))
}

const remember = (key, entries) => localStorage.setItem(key, JSON.stringify({ ...read(key), ...Object.fromEntries(entries) }))

/** Removes these records only. */
function remove(kind, ids) {
  const saved = read(KEY)
  if (!Array.isArray(saved?.[kind])) return
  localStorage.setItem(KEY, JSON.stringify({ ...saved, [kind]: saved[kind].filter((record) => !ids.includes(record?.id)) }))
}

/** results: rows of POST /projects/import with their project. */
export const rememberImported = (results, organizationId) =>
  remember(IMPORTED, results.filter((r) => r.project && r.id).map((r) => [r.id, { name: r.project.name, project_code: r.project.project_code, organization_id: organizationId }]))

export const removeBrowserProjects = (ids) => remove('projects', ids)

/**
 * The sites, grouped by the project they had in this browser: [{ key, name, code, found: [{ record, example }] }].
 * code: of the project it became, when that was imported into this organization.
 */
export function browserSites(organizationId) {
  const saved = read(KEY)
  if (!Array.isArray(saved?.sites)) return []
  const became = read(IMPORTED) ?? {}
  const groups = new Map()
  saved.sites.forEach((record) => {
    const key = String(record?.projectId ?? '')
    const target = became[key]?.organization_id === organizationId ? became[key] : null
    if (!groups.has(key)) groups.set(key, { key, name: saved.projects?.find?.((p) => p?.id === record?.projectId)?.name ?? became[key]?.name ?? 'Without a project', code: target?.project_code ?? null, found: [] })
    groups.get(key).found.push({ record, example: saved.sample === true && /^site-[1-7]$/.test(record?.id) })
  })
  return [...groups.values()]
}

/** results: rows of POST /projects/{id}/sites/import with their site. */
export const rememberImportedSites = (results, organizationId) =>
  remember(IMPORTED_SITES, results.filter((r) => r.site && r.id).map((r) => [r.id, { ...r.site, organization_id: organizationId }]))

export const removeBrowserSites = (ids) => remove('sites', ids)
