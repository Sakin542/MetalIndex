import { lazy, Suspense } from 'react'
import { Routes, Route, Navigate } from 'react-router-dom'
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

// Loaded on demand: the map library and its borders are large.
const MapPage = lazy(() => import('./pages/MapPage.jsx'))

export default function App() {
  return (
    <Routes>
      <Route element={<MainLayout />}>
        <Route index element={<Home />} />
        <Route path="map" element={<Suspense fallback={<p className="grid min-h-[70vh] place-items-center text-sm text-ink/70" role="status">Loading the map…</p>}><MapPage /></Suspense>} />
        <Route path="data" element={<DataPage />} />
        <Route path="login" element={<AuthPage mode="login" />} />
        <Route path="register" element={<AuthPage mode="register" />} />
        <Route path="forgot-password" element={<AuthPage mode="forgot" />} />
        <Route path="reset-password" element={<AuthPage mode="reset" />} />
        <Route path="verify-email" element={<AuthPage mode="verify" />} />
        <Route path="accept-invitation" element={<AuthPage mode="invite" />} />
        <Route path="*" element={<NotFound />} />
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
        {/* The research pages in pages/dash (projects, samples, ...) are browser-only
            demos. They get their routes back when their step connects them to the API. */}
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Route>
    </Routes>
  )
}
