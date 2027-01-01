import { lazy, Suspense } from 'react'
import { Routes, Route, Navigate, useParams } from 'react-router-dom'
import MainLayout from './layouts/MainLayout.jsx'
import Home from './pages/Home.jsx'
import DataPage from './pages/DataPage.jsx'
import AuthPage from './pages/AuthPage.jsx'
import NotFound from './pages/NotFound.jsx'
import DashboardLayout from './layouts/DashboardLayout.jsx'
import RequirePermission from './components/access/RequirePermission.jsx'
import Overview from './pages/dash/Overview.jsx'
import UsersPage from './pages/dash/UsersPage.jsx'
import UserDetails from './pages/dash/UserDetails.jsx'
import InvitationsPage from './pages/dash/InvitationsPage.jsx'
import RoleRequestsPage from './pages/dash/RoleRequestsPage.jsx'
import RolesPage from './pages/dash/RolesPage.jsx'
import ActivityLogPage from './pages/dash/ActivityLogPage.jsx'
import ProfilePage from './pages/dash/ProfilePage.jsx'
import SecurityPage from './pages/dash/SecurityPage.jsx'
import AccessDenied from './pages/dash/AccessDenied.jsx'
import OrganizationHome from './pages/org/OrganizationHome.jsx'
import OrganizationsPage from './pages/org/OrganizationsPage.jsx'
import OrganizationLayout from './pages/org/OrganizationLayout.jsx'
import OrgOverview from './pages/org/OrgOverview.jsx'
import OrgMembers from './pages/org/OrgMembers.jsx'
import OrgInvitations from './pages/org/OrgInvitations.jsx'
import OrgDepartments from './pages/org/OrgDepartments.jsx'
import OrgDepartment from './pages/org/OrgDepartment.jsx'
import OrgTeams from './pages/org/OrgTeams.jsx'
import OrgTeam from './pages/org/OrgTeam.jsx'
import OrgSettings from './pages/org/OrgSettings.jsx'
import OrgRoles from './pages/org/OrgRoles.jsx'
import RequestRolePage from './pages/dash/RequestRolePage.jsx'
import WorkspaceGate from './components/organization/WorkspaceGate.jsx'
import { permissionsOf } from './layouts/nav.js'

// Loaded on demand: the map library and its borders are large.
const MapPage = lazy(() => import('./pages/MapPage.jsx'))
const PhotoCreditsPage = lazy(() => import('./pages/PhotoCreditsPage.jsx'))
const FieldLayout = lazy(() => import('./layouts/FieldLayout.jsx'))
const page = (load, name = 'default') => lazy(() => load().then((module) => ({ default: module[name] })))
const ListPage = page(() => import('./pages/research/ListPages.jsx'), 'ListPage')
const inbox = () => import('./pages/research/InboxPages.jsx')
const reports = () => import('./pages/research/ReportPages.jsx')
const analyses = () => import('./pages/research/AnalysesPages.jsx')
const ProjectsPage = page(() => import('./pages/projects/ProjectsPage.jsx'))
const wizard = () => import('./pages/projects/ProjectWizard.jsx')
const NewProject = page(wizard, 'NewProject')
const ProjectSetup = page(wizard, 'ProjectSetup')
const ProjectLayout = page(() => import('./pages/projects/ProjectLayout.jsx'))
const ProjectOverview = page(() => import('./pages/projects/ProjectOverview.jsx'))
const sections = () => import('./pages/projects/sections.jsx')
const siteForms = () => import('./pages/sites/SiteFormPages.jsx')
const NewSite = page(siteForms, 'NewSite')
const ImportSites = page(() => import('./pages/sites/ImportSites.jsx'))
const sampleForms = () => import('./pages/samples/SampleForm.jsx')
const NewSample = page(sampleForms, 'NewSample')
const ImportSamples = page(() => import('./pages/samples/ImportSamples.jsx'))
const planBuilder = () => import('./pages/sampling/PlanBuilder.jsx')
const labMethods = () => import('./pages/laboratory/MethodPage.jsx')
const trackingLists = () => import('./pages/tracking/ListPages.jsx')
const trackingLabels = () => import('./pages/tracking/LabelPages.jsx')
const ScanPage = page(() => import('./pages/tracking/ScanPage.jsx'))
const transferForm = () => import('./pages/custody/TransferForm.jsx')
const receipts = () => import('./pages/custody/ReceiptPages.jsx')
const storage = () => import('./pages/custody/StoragePages.jsx')
const custodyBoards = () => import('./pages/custody/BoardPages.jsx')
const NewPlan = page(planBuilder, 'NewPlan')
const metalForms = () => import('./pages/metals/MetalFormPages.jsx')
const metalSettings = () => import('./pages/metals/SettingsPages.jsx')
const NewMetal = page(metalForms, 'NewMetal')
const EditMetal = page(metalForms, 'EditMetal')
const StandardMetals = page(() => import('./pages/metals/StandardMetals.jsx'))
const StandardMetalForm = page(metalForms, 'StandardMetalForm')
const maps = () => import('./pages/gis/MapPages.jsx')
const mapLayers = () => import('./pages/gis/LayerPages.jsx')
const UploadLayer = page(mapLayers, 'UploadLayer')
const spatialBuilder = () => import('./pages/spatial/SpatialBuilder.jsx')
const NewSpatial = page(spatialBuilder, 'NewSpatial')
const EditSpatial = page(spatialBuilder, 'EditSpatial')
/** Field Mode: its own app for phones, which also works offline. */
const FIELD = Object.entries({
  'visits/:id': page(() => import('./pages/field/Visit.jsx')), 'visits/:id/sites/new': page(() => import('./pages/field/NewSite.jsx')), 'visits/:id/sites/:ref': page(() => import('./pages/field/Site.jsx')),
  'visits/:id/samples/:ref': page(() => import('./pages/field/Sample.jsx')), 'visits/:id/map': page(() => import('./pages/field/VisitMap.jsx')), 'visits/:id/review': page(() => import('./pages/field/Review.jsx')),
  scan: page(() => import('./pages/field/Scan.jsx')), transfer: page(() => import('./pages/field/Transfer.jsx')), sync: page(() => import('./pages/field/Sync.jsx')), phone: page(() => import('./pages/field/Phone.jsx')),
})
const FieldToday = page(() => import('./pages/field/Today.jsx'))
const PROJECT_SECTIONS = Object.entries({
  objectives: 'ObjectivesPage', 'study-area': 'StudyAreaPage', researchers: 'ResearchersPage', timeline: 'TimelinePage', activity: 'ActivityPage', settings: 'SettingsPage',
}).map(([path, name]) => [path, page(sections, name)]).concat([['target-metals', page(() => import('./pages/projects/TargetMetals.jsx'))]])

/** Page in the sidebar -> { its address: component }. Who may open it stands in layouts/nav.js. */
const FieldRecord = page(() => import('./pages/fieldwork/RecordPage.jsx'))
const RESEARCH = {
  ...Object.fromEntries(['tasks', 'measurements', 'qaqc', 'research-notes', 'citations', 'datasets'].map((path) => [path, { [path]: () => <ListPage page={path} /> }])),
  'sampling-plans': {
    'sampling-plans': page(() => import('./pages/sampling/PlansPage.jsx')), 'sampling-plans/compare': page(() => import('./pages/sampling/ComparePlans.jsx')), 'sampling-plans/:id': page(() => import('./pages/sampling/PlanPage.jsx')),
    'sampling-plans/:id/edit': page(planBuilder, 'EditPlan'), 'sampling-plans/:id/sheet': page(() => import('./pages/sampling/FieldSheet.jsx')),
  },
  field: { field: page(() => import('./pages/fieldwork/MonitorPage.jsx')) },
  schedule: { schedule: page(() => import('./pages/sampling/SchedulePage.jsx')) },
  'sampling-sites': {
    'sampling-sites': page(() => import('./pages/sites/SitesPage.jsx')), 'sampling-sites/:id': page(() => import('./pages/sites/SiteDetails.jsx')), 'sampling-sites/:id/edit': page(siteForms, 'EditSite'),
  },
  samples: {
    samples: page(() => import('./pages/samples/SamplesPage.jsx')), 'samples/transfers': page(() => import('./pages/samples/SampleTransfers.jsx')), 'samples/:id': page(() => import('./pages/samples/SampleDetails.jsx')),
    'samples/:id/edit': page(sampleForms, 'EditSample'), 'samples/:id/record': page(() => import('./pages/samples/SampleRecord.jsx')),
  },
  'sample-board': { 'sample-board': page(() => import('./pages/samples/SampleBoard.jsx')) },
  'preservation-rules': { 'preservation-rules': page(() => import('./pages/samples/PreservationRules.jsx')) },
  scan: { scan: ScanPage, 'scan/:code': ScanPage },
  'batch-scan': { 'batch-scan': page(trackingLists, 'Batches'), 'batch-scan/:id': page(trackingLists, 'Batch') },
  'check-lists': { 'check-lists': page(trackingLists, 'CheckLists'), 'check-lists/:id': page(trackingLists, 'CheckList') },
  'tracking-board': { 'tracking-board': page(() => import('./pages/tracking/BoardPage.jsx')) },
  labels: { labels: page(trackingLabels, 'PrintLabels') },
  'preprinted-labels': { 'preprinted-labels': page(trackingLabels, 'PreprintedLabels') },
  'custody/board': { 'custody/board': page(custodyBoards, 'CustodyBoard') },
  'custody/mine': { 'custody/mine': page(custodyBoards, 'MyCustody') },
  'custody/transfers': { 'custody/transfers': page(() => import('./pages/custody/TransfersPage.jsx')), 'custody/transfers/:id': page(() => import('./pages/custody/TransferPage.jsx')), 'custody/transfers/:id/edit': page(transferForm, 'EditTransfer') },
  'custody/new-transfer': { 'custody/new-transfer': page(transferForm, 'NewTransfer') },
  'custody/receipt': { 'custody/receipt': page(receipts, 'ReceiptsPage'), 'custody/receipt/:id': page(receipts, 'ReceiptPage') },
  'custody/storage': { 'custody/storage': page(storage, 'StoragePage'), 'custody/storage/:id': page(storage, 'PlacePage') },
  'custody/stock-checks': { 'custody/stock-checks': page(storage, 'StockChecksPage'), 'custody/stock-checks/:id': page(trackingLists, 'StockCheck') },
  'custody/disposal': { 'custody/disposal': page(() => import('./pages/custody/DisposalPage.jsx')) },
  'custody/laboratories': { 'custody/laboratories': page(() => import('./pages/custody/LaboratoriesPage.jsx')) },
  laboratories: {
    laboratories: page(() => import('./pages/laboratory/LaboratoriesPage.jsx')),
    'laboratories/:id': page(() => import('./pages/laboratory/LaboratoryPage.jsx')),
    'laboratories/instruments/:id': page(() => import('./pages/laboratory/InstrumentPage.jsx')),
    'laboratories/methods/:id': page(labMethods, 'LaboratoryMethodPage'),
    'laboratories/catalogue/:id': page(labMethods, 'PublishedMethodPage'),
    'laboratories/reports/:id': page(() => import('./pages/laboratory/ReportPage.jsx')),
  },
  anomalies: { anomalies: page(inbox, 'AnomaliesPage') },
  reviews: { reviews: page(inbox, 'ReviewsPage') },
  notifications: { notifications: page(inbox, 'NotificationsPage') },
  indices: { indices: page(analyses, 'IndicesPage') },
  predictions: { predictions: page(analyses, 'PredictionsPage') },
  analyses: { analyses: page(analyses, 'AnalysesPage'), 'analyses/:id': page(() => import('./pages/research/AnalysisPage.jsx')) },
  gis: { gis: page(() => import('./pages/research/GisPage.jsx')) },
  'project-map': { 'project-map': page(maps, 'ProjectMap') },
  'organization-map': { 'organization-map': page(maps, 'OrganizationMap') },
  'map-layers': { 'map-layers': page(mapLayers, 'LayersPage'), 'map-layers/:id': page(mapLayers, 'LayerPage') },
  spatial: { spatial: page(() => import('./pages/spatial/SpatialPage.jsx')), 'spatial/compare': page(() => import('./pages/spatial/SpatialCompare.jsx')), 'spatial/:id': page(() => import('./pages/spatial/SpatialDetails.jsx')) },
  compare: { compare: page(() => import('./pages/research/ComparePage.jsx')) },
  metals: {
    metals: page(() => import('./pages/metals/MetalsPage.jsx')), 'metals/compare': page(() => import('./pages/metals/CompareMetals.jsx')), 'metals/groups': page(metalSettings, 'MetalGroups'), 'metals/order': page(metalSettings, 'MetalOrder'),
    'metals/:id': page(() => import('./pages/metals/MetalPage.jsx')),
  },
  standards: { standards: page(() => import('./pages/research/StandardsPage.jsx')) },
  papers: { papers: page(() => import('./pages/research/PapersPage.jsx')) },
  reports: { reports: page(reports, 'ReportsPage'), 'reports/:id': page(reports, 'ReportPage') },
  ai: { ai: page(() => import('./pages/research/AiPage.jsx')) },
}

/** The address in the QR code of a label. The dashboard asks for the login first and comes back. */
function OpenCode() {
  const { code } = useParams()
  return <Navigate to={`/dashboard/scan/${encodeURIComponent(code)}`} replace />
}

export default function App() {
  return (
    <Routes>
      <Route path="s/:code" element={<OpenCode />} />
      <Route element={<MainLayout />}>
        <Route index element={<Home />} />
        <Route path="map" element={<Suspense fallback={<p className="grid min-h-[70vh] place-items-center text-sm text-ink/70" role="status">Loading the map…</p>}><MapPage /></Suspense>} />
        <Route path="data" element={<DataPage />} />
        <Route path="photo-credits" element={<Suspense fallback={<p className="grid min-h-[70vh] place-items-center text-sm text-ink/70" role="status">Loading the photo credits…</p>}><PhotoCreditsPage /></Suspense>} />
        <Route path="login" element={<AuthPage mode="login" />} />
        <Route path="register" element={<AuthPage mode="register" />} />
        <Route path="forgot-password" element={<AuthPage mode="forgot" />} />
        <Route path="reset-password" element={<AuthPage mode="reset" />} />
        <Route path="verify-email" element={<AuthPage mode="verify" />} />
        <Route path="accept-invitation" element={<AuthPage mode="invite" />} />
        <Route path="*" element={<NotFound />} />
      </Route>
      <Route path="field" element={<Suspense fallback={<p className="grid min-h-dvh place-items-center" role="status">Opening Field Mode…</p>}><FieldLayout /></Suspense>}>
        <Route index element={<FieldToday />} />
        {FIELD.map(([path, Page]) => <Route key={path} path={path} element={<Page />} />)}
        <Route path="*" element={<Navigate to="/field" replace />} />
      </Route>
      <Route path="dashboard" element={<DashboardLayout />}>
        <Route index element={<Overview />} />
        <Route path="profile" element={<ProfilePage />} />
        <Route path="security" element={<SecurityPage />} />
        <Route path="access-denied" element={<AccessDenied />} />
        <Route element={<RequirePermission any={['users.view']} />}>
          <Route path="users" element={<UsersPage />} />
          <Route path="users/:id" element={<UserDetails />} />
        </Route>
        <Route element={<RequirePermission any={['users.invite']} />}>
          <Route path="invitations" element={<InvitationsPage />} />
        </Route>
        <Route element={<RequirePermission any={['role_requests.review']} />}>
          <Route path="role-requests" element={<RoleRequestsPage />} />
        </Route>
        <Route element={<RequirePermission any={['roles.view']} />}>
          <Route path="roles" element={<RolesPage />} />
        </Route>
        <Route element={<RequirePermission any={['activity_logs.view', 'login_history.view']} />}>
          <Route path="activity" element={<ActivityLogPage />} />
        </Route>
        {/* any={[]}: only the email address must be verified. Access to one organization is decided by the API. */}
        <Route element={<RequirePermission any={[]} />}>
          <Route path="organization" element={<OrganizationHome />} />
          <Route path="organizations/:orgId" element={<OrganizationLayout />}>
            <Route index element={<OrgOverview />} />
            <Route path="members" element={<OrgMembers />} />
            <Route path="invitations" element={<OrgInvitations />} />
            <Route path="departments" element={<OrgDepartments />} />
            <Route path="departments/:id" element={<OrgDepartment />} />
            <Route path="teams" element={<OrgTeams />} />
            <Route path="teams/:id" element={<OrgTeam />} />
            <Route path="settings" element={<OrgSettings />} />
            <Route path="roles" element={<OrgRoles />} />
          </Route>
        </Route>
        <Route element={<RequirePermission any={['organizations.view']} />}>
          <Route path="organizations" element={<OrganizationsPage />} />
        </Route>
        <Route path="settings" element={<Navigate to="/dashboard/profile" replace />} />
        <Route element={<RequirePermission any={permissionsOf('request-role')} />}>
          <Route path="request-role" element={<RequestRolePage />} />
        </Route>
        <Route element={<RequirePermission any={permissionsOf('projects')} />}>
          <Route element={<WorkspaceGate />}>
            <Route path="projects" element={<ProjectsPage />} />
            <Route path="projects/:id/setup" element={<ProjectSetup />} />
            <Route path="projects/:id" element={<ProjectLayout />}>
              <Route index element={<ProjectOverview />} />
              {PROJECT_SECTIONS.map(([path, Page]) => <Route key={path} path={path} element={<Page />} />)}
            </Route>
            <Route element={<RequirePermission any={['projects.create']} />}>
              <Route path="projects/new" element={<NewProject />} />
            </Route>
          </Route>
        </Route>
        {Object.entries(RESEARCH).map(([path, pages]) => (
          <Route key={path} element={<RequirePermission any={permissionsOf(path)} />}>
            <Route element={<WorkspaceGate />}>
              {Object.entries(pages).map(([address, Page]) => <Route key={address} path={address} element={<Page />} />)}
            </Route>
          </Route>
        ))}
        <Route element={<RequirePermission any={['sampling_plans.view']} />}>
          <Route element={<WorkspaceGate />}><Route path="field/visits/:id" element={<FieldRecord />} /></Route>
        </Route>
        <Route element={<RequirePermission any={['samples.create']} />}>
          <Route element={<WorkspaceGate />}><Route path="samples/new" element={<NewSample />} /></Route>
        </Route>
        <Route element={<RequirePermission any={['field_data.import']} />}>
          <Route element={<WorkspaceGate />}><Route path="samples/import" element={<ImportSamples />} /></Route>
        </Route>
        <Route element={<RequirePermission any={['metals.propose', 'metals.create']} />}>
          <Route element={<WorkspaceGate />}>
            <Route path="metals/new" element={<NewMetal />} />
            <Route path="metals/:id/edit" element={<EditMetal />} />
          </Route>
        </Route>
        <Route element={<RequirePermission any={permissionsOf('standard-metals')} />}>
          <Route path="standard-metals" element={<StandardMetals />} />
          <Route path="standard-metals/new" element={<StandardMetalForm />} />
          <Route path="standard-metals/:id/edit" element={<StandardMetalForm />} />
        </Route>
        <Route element={<RequirePermission any={['sampling_plans.create']} />}>
          <Route element={<WorkspaceGate />}><Route path="sampling-plans/new" element={<NewPlan />} /></Route>
        </Route>
        <Route element={<RequirePermission any={['gis.layers.upload']} />}>
          <Route element={<WorkspaceGate />}><Route path="map-layers/new" element={<UploadLayer />} /></Route>
        </Route>
        <Route element={<RequirePermission any={['gis.analyze']} />}>
          <Route element={<WorkspaceGate />}>
            <Route path="spatial/new" element={<NewSpatial />} />
            <Route path="spatial/:id/edit" element={<EditSpatial />} />
          </Route>
        </Route>
        <Route element={<RequirePermission any={['sampling_sites.create']} />}>
          <Route element={<WorkspaceGate />}>
            <Route path="sampling-sites/new" element={<NewSite />} />
            <Route path="sampling-sites/import" element={<ImportSites />} />
          </Route>
        </Route>
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Route>
    </Routes>
  )
}
