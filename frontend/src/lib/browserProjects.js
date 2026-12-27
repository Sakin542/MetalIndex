// Projects that the first version of the dashboard saved in this browser (localStorage). They are
// only read here, and removed after an import when the person asks for it. The sites, samples and
// measurements next to them stay where they are; IMPORTED tells later which project they belong to.
const KEY = 'metalindex.db'
const IMPORTED = 'metalindex.imported-projects'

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

/** results: rows of POST /projects/import with their project. */
export function rememberImported(results, organizationId) {
  const known = read(IMPORTED) ?? {}
  results.filter((r) => r.project && r.id).forEach((r) => {
    known[r.id] = { name: r.project.name, project_code: r.project.project_code, organization_id: organizationId }
  })
  localStorage.setItem(IMPORTED, JSON.stringify(known))
}

/** Removes these projects only. */
export function removeBrowserProjects(ids) {
  const saved = read(KEY)
  if (!Array.isArray(saved?.projects)) return
  localStorage.setItem(KEY, JSON.stringify({ ...saved, projects: saved.projects.filter((p) => !ids.includes(p?.id)) }))
}
