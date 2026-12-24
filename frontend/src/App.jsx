import { Routes, Route, Navigate } from 'react-router-dom'
import MainLayout from './layouts/MainLayout.jsx'
import Home from './pages/Home.jsx'
import AuthPage from './pages/AuthPage.jsx'
import NotFound from './pages/NotFound.jsx'
import DashboardLayout from './layouts/DashboardLayout.jsx'
import Dashboard from './pages/Dashboard.jsx'
import Projects from './pages/dash/Projects.jsx'
import Sites from './pages/dash/Sites.jsx'
import Samples from './pages/dash/Samples.jsx'
import LabData from './pages/dash/LabData.jsx'
import Analysis from './pages/dash/Analysis.jsx'
import Gis from './pages/dash/Gis.jsx'
import Indices from './pages/dash/Indices.jsx'
import Reports from './pages/dash/Reports.jsx'
import UsersPage from './pages/dash/UsersPage.jsx'
import ActivityPage from './pages/dash/ActivityPage.jsx'
import Settings from './pages/dash/Settings.jsx'

export default function App() {
  return (
    <Routes>
      <Route element={<MainLayout />}>
        <Route index element={<Home />} />
        <Route path="login" element={<AuthPage mode="login" />} />
        <Route path="register" element={<AuthPage mode="register" />} />
        <Route path="forgot-password" element={<AuthPage mode="forgot" />} />
        <Route path="reset-password" element={<AuthPage mode="reset" />} />
        <Route path="verify-email" element={<AuthPage mode="verify" />} />
        <Route path="*" element={<NotFound />} />
      </Route>
      <Route path="dashboard" element={<DashboardLayout />}>
        <Route index element={<Dashboard />} />
        <Route path="projects" element={<Projects />} />
        <Route path="sites" element={<Sites />} />
        <Route path="samples" element={<Samples />} />
        <Route path="lab-data" element={<LabData />} />
        <Route path="analysis" element={<Analysis />} />
        <Route path="gis" element={<Gis />} />
        <Route path="indices" element={<Indices />} />
        <Route path="reports" element={<Reports />} />
        <Route path="activity" element={<ActivityPage />} />
        <Route path="users" element={<UsersPage />} />
        <Route path="settings" element={<Settings />} />
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Route>
    </Routes>
  )
}
