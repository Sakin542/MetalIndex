import {
  Activity, AlertTriangle, Barcode, Bell, BookOpen, Bot, Building2, Calculator, CalendarDays, ChartScatter, ClipboardCheck, ClipboardList, Database, FileText, FlaskConical, FolderKanban, GitCompare, Grid3x3, Home, KeyRound, Landmark, Layers, LineChart, ListChecks, ListTodo, Lock,
  MailPlus, Map, MapPin, MapPinned, Microscope, NotebookPen, Quote, Radar, Radio, Ruler, ScanLine, Search, ShieldCheck, Smartphone, Snowflake, SquareKanban, StickyNote, TestTube, TrendingUp, UserRound, Users, Waypoints,
} from 'lucide-react'

/** Section -> [label, icon, path below /dashboard or one that starts with /, permissions (any of them)]. App.jsx guards the research pages with the same permissions. */
export const NAV = [
  [null, [
    ['Dashboard', Home, ''],
    ['My Organization', Building2, 'organization'],
    ['Notifications', Bell, 'notifications', ['notifications.update_preferences', 'alerts.view']],
  ]],
  ['Projects and sampling', [
    ['Projects', FolderKanban, 'projects', ['projects.view']],
    ['Tasks', ClipboardList, 'tasks', ['projects.view']],
    ['Sampling plans', Grid3x3, 'sampling-plans', ['sampling_plans.view']],
    ['Schedule', CalendarDays, 'schedule', ['sampling_plans.view']],
    ['Field Mode', Smartphone, '/field', ['field.collect']],
    ['Field monitor', Radio, 'field', ['field.manage']],
    ['Sampling sites', MapPin, 'sampling-sites', ['sampling_sites.view']],
    ['Samples', TestTube, 'samples', ['samples.view']],
    ['Status board', SquareKanban, 'sample-board', ['samples.view']],
    ['Preservation rules', Snowflake, 'preservation-rules', ['samples.view']],
  ]],
  ['Tracking', [
    ['Scan', ScanLine, 'scan', ['samples.view']],
    ['Batch scan', ListChecks, 'batch-scan', ['samples.view']],
    ['Check lists', ListTodo, 'check-lists', ['samples.view']],
    ['Tracking board', Radar, 'tracking-board', ['samples.view']],
    ['Print labels', Barcode, 'labels', ['samples.print_labels']],
    ['Pre-printed labels', StickyNote, 'preprinted-labels', ['samples.manage_codes']],
  ]],
  ['Laboratory', [
    ['Laboratories', Microscope, 'laboratories', ['laboratories.view']],
    ['Measurements', FlaskConical, 'measurements', ['measurements.view']],
    ['QA/QC', ShieldCheck, 'qaqc', ['qaqc.view']],
    ['Unusual results', AlertTriangle, 'anomalies', ['anomalies.review']],
  ]],
  ['Analysis', [
    ['Pollution indices', Calculator, 'indices', ['indices.view']],
    ['Project map', Map, 'project-map', ['gis.view']],
    ['Organization map', MapPinned, 'organization-map', ['gis.view']],
    ['Map layers', Layers, 'map-layers', ['gis.view']],
    ['Maps and GIS', Waypoints, 'gis', ['gis.view']],
    ['Spatial analysis', ChartScatter, 'spatial', ['gis.view']],
    ['Analyses', LineChart, 'analyses', ['analyses.view']],
    ['Compare data', GitCompare, 'compare', ['analyses.compare']],
    ['Predictions', TrendingUp, 'predictions', ['ai.predictions.run']],
    ['Standards', Ruler, 'standards', ['standards.view']],
  ]],
  ['Research', [
    ['Research notes', NotebookPen, 'research-notes', ['research_notes.view']],
    ['Citations', Quote, 'citations', ['citations.manage']],
    ['Paper search', Search, 'papers', ['ai.documents.search']],
    ['Datasets', Database, 'datasets', ['datasets.view']],
    ['Reports', FileText, 'reports', ['reports.view']],
    ['Reviews', ClipboardCheck, 'reviews', ['measurements.approve', 'reports.approve']],
    ['AI assistant', Bot, 'ai', ['ai.assistant.use', 'ai.summaries.view', 'ai.agents.run', 'ai.ocr.use']],
  ]],
  ['Administration', [
    ['Users', Users, 'users', ['users.view']],
    ['Organizations', Landmark, 'organizations', ['organizations.view']],
    ['Invitations', MailPlus, 'invitations', ['users.invite']],
    ['Role Requests', KeyRound, 'role-requests', ['role_requests.review']],
    ['Roles & Permissions', BookOpen, 'roles', ['roles.view']],
    ['Activity Log', Activity, 'activity', ['activity_logs.view', 'login_history.view']],
  ]],
  ['My account', [
    ['My Profile', UserRound, 'profile'],
    ['Request a higher role', KeyRound, 'request-role', ['role_requests.create']],
    ['Security', Lock, 'security'],
  ]],
]

/** Paths that show data of the current organization. */
export const RESEARCH_PATHS = NAV.slice(1, 6).flatMap(([, items]) => items.map(([, , path]) => path)).concat('notifications')

/** Any permission that opens the page of a path. */
export const permissionsOf = (path) => NAV.flatMap(([, items]) => items).find((item) => item[2] === path)?.[3] ?? []
