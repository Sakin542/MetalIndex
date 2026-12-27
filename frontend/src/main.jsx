import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { createBrowserRouter, RouterProvider } from 'react-router-dom'
import App from './App.jsx'
import { restoreSession } from './auth.js'
import './index.css'

// Restore the signed-in user from the session cookie (GET /api/v1/auth/me).
restoreSession()

// The routes are in App.jsx. A data router is needed to stop somebody who leaves unsaved changes (useBlocker).
const router = createBrowserRouter([{ path: '*', element: <App /> }])

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <RouterProvider router={router} />
  </StrictMode>,
)
