import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.tsx'
import { PortalLogin } from './PortalLogin.tsx'

const root = document.getElementById('root')!
const page = root.dataset.appPage

createRoot(root).render(
  <StrictMode>
    {page === 'login' ? <PortalLogin /> : <App />}
  </StrictMode>,
)
