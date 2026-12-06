import { useEffect, useState, type FormEvent } from 'react'
import { Loading } from './Loading'
import { csrfToken, request, ApiError, type CurrentSession } from './api/session'
import {
  archivePlatformOrganization,
  managementError,
  platformOrganizations,
  restorePlatformOrganization,
  updatePlatformOrganization,
  type Organization,
  type Page,
} from './api/management'
import { Pagination } from './Management'
import { PlatformRoles } from './PlatformRoles'
import './Dashboard.css'

type EntitlementCapability = { key: string; type: 'capability' | 'limit'; description?: string; unit?: string; scope?: string }
type EntitlementCatalog = {
  schema_version: number
  product_code: string
  catalog_revision: number
  packages: { key: string; modules: { key: string; capabilities: EntitlementCapability[] }[] }[]
}
type EntitlementGrant = { type: 'capability' | 'limit'; enabled?: boolean; state?: 'finite' | 'unlimited'; value?: number; unit?: string; scope?: string }
type PlatformEntitlements = {
  product_code: string
  catalogs: { product_code: string; catalog_revision: number; catalog_digest: string; catalog: EntitlementCatalog; published_at: string | null }[]
  organizations: {
    organization_id: string
    organization_name: string | null
    status: string
    plan_name: string | null
    subscription_status: string | null
    entitlement_framework: null | { catalog_revision: number; source_revision: number; grants: Record<string, EntitlementGrant> }
    verified_at: string | null
  }[]
}

function PlatformEntitlements() {
  const [overview, setOverview] = useState<PlatformEntitlements | null>(null)
  const [refresh, setRefresh] = useState(0)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let active = true
    setLoading(true)
    request<{ data: PlatformEntitlements }>('/api/v1/platform/entitlements', { cache: 'no-store' })
      .then((result) => { if (active) { setOverview(result.data); setError('') } })
      .catch((cause: unknown) => { if (active) { setOverview(null); setError(managementError(cause)) } })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [refresh])

  async function syncCatalog() {
    setBusy(true); setError('')
    try {
      const csrf = await csrfToken()
      await request('/api/v1/platform/entitlements/catalog/sync', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf },
      })
      setRefresh((value) => value + 1)
    } catch (cause) {
      setError(managementError(cause))
    } finally {
      setBusy(false)
    }
  }

  const catalog = overview?.catalogs[0]
  return <>
    {error && <p className="auth-error" role="alert">{error}</p>}
    <section className="dashboard-panel">
      <div className="dashboard-heading">
        <div><h2>Canonical capability catalog</h2><p>{overview?.product_code ?? 'MEDISPHERE'} catalog and grants are managed in KernelBridge. This workspace is read-only.</p></div>
        <button className="dashboard-action" type="button" disabled={busy} onClick={() => { void syncCatalog() }}>{busy ? 'Syncing...' : 'Sync catalog from KernelBridge'}</button>
      </div>
      {loading && <Loading message="Loading entitlement catalog..." />}
      {!loading && catalog && <div>
        <p>Catalog revision {catalog.catalog_revision} · published {catalog.published_at ? new Date(catalog.published_at).toLocaleString() : 'time unavailable'}</p>
        {catalog.catalog.packages.map((pkg) => <section key={pkg.key}>
          <h3>{pkg.key.replaceAll('_', ' ')}</h3>
          {pkg.modules.map((module) => <div key={module.key}>
            <strong>{module.key.replaceAll('_', ' ')}</strong>
            <ul>{module.capabilities.map((capability) => <li key={capability.key}>
              <code>{capability.key}</code> <span>{capability.type}</span>{capability.unit && <span> · {capability.unit} / {capability.scope}</span>}
              {capability.description && <span> — {capability.description}</span>}
            </li>)}</ul>
          </div>)}
        </section>)}
      </div>}
      {!loading && overview && !catalog && <p>No catalog has been synchronized yet.</p>}
    </section>
    <section className="dashboard-panel" style={{ marginTop: '1rem' }}>
      <h2>Subscription grants by organization</h2>
      <p>These are the latest account-link grant snapshots returned by KernelBridge, not editable platform grants.</p>
      {!loading && overview?.organizations.length === 0 && <p>No linked MediSphere organizations were found.</p>}
      {overview?.organizations.map((organization) => {
        const grants = Object.entries(organization.entitlement_framework?.grants ?? {})
        return <article key={organization.organization_id} style={{ borderTop: '1px solid var(--border-color, #ddd)', padding: '1rem 0' }}>
          <h3>{organization.organization_name ?? organization.organization_id}</h3>
          <p>Link: {organization.status} · Subscription: {organization.subscription_status ?? 'unknown'} · Plan: {organization.plan_name ?? 'unknown'} · Catalog revision: {organization.entitlement_framework?.catalog_revision ?? 'unavailable'} · Grant revision: {organization.entitlement_framework?.source_revision ?? 'unavailable'} · Last checked: {organization.verified_at ? new Date(organization.verified_at).toLocaleString() : 'unknown'}</p>
          {grants.length === 0 ? <p>No framework grant snapshot available.</p> : <ul>{grants.map(([key, grant]) => <li key={key}>
            <code>{key}</code>: {grant.type === 'capability'
              ? (grant.enabled ? 'enabled' : 'disabled')
              : grant.state === 'unlimited' ? 'unlimited' : `${grant.value ?? 'invalid'} ${grant.unit ?? ''}`}
          </li>)}</ul>}
        </article>
      })}
    </section>
  </>
}

export function PlatformDashboard({ session, onSignOut, onOrganizationWorkspace }: { session: CurrentSession; onSignOut: () => Promise<void>; onOrganizationWorkspace: () => void }) {
  const [page, setPage] = useState(1)
  const [list, setList] = useState<Page<Organization> | null>(null)
  const [refresh, setRefresh] = useState(0)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [editingOrganizationId, setEditingOrganizationId] = useState<string | null>(null)
  const [editingOrganizationName, setEditingOrganizationName] = useState('')
  const [view, setView] = useState<'organizations' | 'roles' | 'entitlements'>('organizations')

  useEffect(() => {
    let active = true
    platformOrganizations(page).then((result) => {
      if (active) { setList(result); setError('') }
    }).catch((cause: unknown) => { if (active) { setList(null); setError(managementError(cause)) } })
    return () => { active = false }
  }, [page, refresh])

  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true); setError(''); setNotice('')
    try {
      const csrf = await csrfToken()
      await request('/api/v1/platform/organizations', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ name, email }),
      })
      setName(''); setEmail(''); setPage(1); setRefresh((value) => value + 1)
      setNotice('Organization created and invitation sent. The invitation expires in 24 hours.')
    } catch (cause) {
      setError(cause instanceof ApiError && cause.status === 422 ? 'Check the organization name and email. Invitations are only for new accounts.' : cause instanceof ApiError && cause.status >= 500 ? 'Could not create the organization or send the invitation. Check the SMTP configuration and try again.' : managementError(cause))
    } finally { setBusy(false) }
  }

  async function saveOrganization(id: string) {
    setBusy(true); setError(''); setNotice('')
    try {
      await updatePlatformOrganization(id, editingOrganizationName.trim())
      setEditingOrganizationId(null)
      setEditingOrganizationName('')
      setRefresh((value) => value + 1)
      setNotice('Organization account updated.')
    } catch (cause) {
      setError(managementError(cause))
    } finally { setBusy(false) }
  }

  async function archiveOrganization(item: Organization) {
    if (!window.confirm(`Archive ${item.name}? Organization access will be disabled, but its records will be preserved.`)) return
    setBusy(true); setError(''); setNotice('')
    try {
      await archivePlatformOrganization(item.id)
      setRefresh((value) => value + 1)
      setNotice('Organization archived. Its records were preserved and member access was disabled.')
    } catch (cause) {
      setError(managementError(cause))
    } finally { setBusy(false) }
  }

  async function restoreOrganization(item: Organization) {
    setBusy(true); setError(''); setNotice('')
    try {
      await restorePlatformOrganization(item.id)
      setRefresh((value) => value + 1)
      setNotice('Organization restored.')
    } catch (cause) {
      setError(managementError(cause))
    } finally { setBusy(false) }
  }

  return <div className="dashboard">
    <a className="skip-link" href="#platform-main">Skip to dashboard content</a>
    <aside className="dashboard-sidebar">
      <div className="dashboard-brand"><img className="brand-logo" src="/medisphere-logo.png" alt="" /><span>Medi<span className="brand-accent">Sphere</span><small>PLATFORM</small></span></div>
      <p className="dashboard-nav-label">PLATFORM ADMINISTRATION</p>
      <nav className="dashboard-nav platform-dashboard-nav" aria-label="Platform navigation">
        <button type="button" aria-current={view === 'organizations' ? 'page' : undefined} onClick={() => setView('organizations')}><span>Organizations</span></button>
        <button type="button" aria-current={view === 'entitlements' ? 'page' : undefined} onClick={() => setView('entitlements')}><span>Entitlements</span></button>
        <button type="button" aria-current={view === 'roles' ? 'page' : undefined} onClick={() => setView('roles')}><span>Roles and permissions</span></button>
        <button type="button" onClick={onOrganizationWorkspace}>Organization workspace</button>
      </nav>
      <div className="dashboard-sidebar-note"><strong>Test environment</strong><p>Use made-up data only. This account cannot access organization facilities.</p></div>
    </aside>
    <div className="dashboard-body">
      <header className="dashboard-header"><div><p>PLATFORM WORKSPACE</p><strong>{view === 'roles' ? 'Roles and permissions' : view === 'entitlements' ? 'Entitlements' : 'Organizations'}</strong></div><div className="dashboard-account"><span className="dashboard-avatar" aria-hidden="true">{session.name.trim().charAt(0).toUpperCase() || 'U'}</span><span className="dashboard-account-name">{session.name}</span><button type="button" disabled={busy} onClick={() => { setBusy(true); void onSignOut().catch(() => setError('Could not sign out. Please try again.')).finally(() => setBusy(false)) }}>Sign out</button></div></header>
      <main className="dashboard-main" id="platform-main">
        <div className="dashboard-heading"><div><p className="dashboard-kicker">MEDISPHERE / PLATFORM</p><h1>{view === 'roles' ? 'Roles and permissions' : view === 'entitlements' ? 'Entitlement catalog and grants' : 'Organizations'}</h1><p>{view === 'roles' ? 'Define organization-wide roles and their permissions.' : view === 'entitlements' ? 'Inspect the canonical capabilities and subscription grants.' : 'Create a synthetic organization and invite its first administrator.'}</p></div><span className="dashboard-test-badge">SYNTHETIC DATA ONLY</span></div>
        {view === 'roles' ? <PlatformRoles /> : view === 'entitlements' ? <PlatformEntitlements /> : <>
        {error && <p className="auth-error" role="alert">{error}</p>}
        {notice && <p role="status">{notice}</p>}
        <section className="dashboard-panel"><h2>Create organization</h2><p>The invited administrator will create an account and enroll in MFA. Existing accounts cannot be invited.</p>
          <form className="management-form" onSubmit={create}>
            <label htmlFor="platform-org-name">Organization name</label><input id="platform-org-name" required maxLength={255} value={name} onChange={(event) => setName(event.target.value)} />
            <label htmlFor="platform-invite-email">Initial administrator email</label><input id="platform-invite-email" type="email" required maxLength={255} value={email} onChange={(event) => setEmail(event.target.value)} />
            <button type="submit" className="button button-primary" disabled={busy}>{busy ? 'Please wait...' : 'Create and send invitation'}</button>
          </form>
        </section>
        <section className="dashboard-panel" style={{ marginTop: '1rem' }}><h2>Organization accounts</h2><p>Update an account name, or archive it to disable member access while preserving its records.</p>
          {!list && !error && <Loading message="Loading organizations..." />}
          {!list && error && <button className="dashboard-action" type="button" onClick={() => setRefresh((value) => value + 1)}>Try again</button>}
          {list && <>{list.data.length === 0 ? <p>No organizations have been created.</p> : <ul className="platform-organization-list">{list.data.map((item) => <li key={item.id}>
            {editingOrganizationId === item.id
              ? <div className="platform-organization-edit">
                <label htmlFor={`platform-org-edit-${item.id}`}>Organization name</label>
                <input id={`platform-org-edit-${item.id}`} maxLength={255} value={editingOrganizationName} onChange={(event) => setEditingOrganizationName(event.target.value)} />
              </div>
              : <strong>{item.name}</strong>}
            <span className={`dashboard-status${item.status === 'archived' ? ' dashboard-status-archived' : ''}`}>{item.status}</span>
            <div className="platform-organization-actions">
              {editingOrganizationId === item.id
                ? <>
                  <button type="button" className="dashboard-action" disabled={busy || !editingOrganizationName.trim()} onClick={() => { void saveOrganization(item.id) }}>Save</button>
                  <button type="button" className="dashboard-action" disabled={busy} onClick={() => { setEditingOrganizationId(null); setEditingOrganizationName('') }}>Cancel</button>
                </>
                : item.status === 'archived'
                  ? <button type="button" className="dashboard-action" disabled={busy} onClick={() => { void restoreOrganization(item) }}>Restore</button>
                  : <>
                    <button type="button" className="dashboard-action" disabled={busy} onClick={() => { setEditingOrganizationId(item.id); setEditingOrganizationName(item.name) }}>Edit</button>
                    <button type="button" className="dashboard-action dashboard-action-danger" disabled={busy} onClick={() => { void archiveOrganization(item) }}>Archive</button>
                  </>}
            </div>
          </li>)}</ul>}<Pagination page={list.current_page} last={list.last_page} onChange={(next) => { setList(null); setPage(next) }} /></>}
        </section>
        </>}
      </main>
    </div>
  </div>
}
