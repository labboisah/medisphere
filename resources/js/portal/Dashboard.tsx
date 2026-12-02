import { useEffect, useState, type ReactNode } from 'react'
import { managementError, organization, organizations, type Organization, type OrganizationDetail } from './api/management'
import type { CurrentSession } from './api/session'
import { OrganizationManagement } from './Management'
import { OrganizationReports } from './OrganizationReports'
import { BusinessDomains } from './BusinessDomains'
import { BusinessInsights } from './BusinessInsights'
import { SecuritySettings } from './SecuritySettings'
import { Loading } from './Loading'
import './Dashboard.css'

type View = 'overview' | 'reports' | 'business-insights' | 'business-domains' | 'facilities' | 'organization' | 'license' | 'servers' | 'sync' | 'invitations' | 'users' | 'security'
type NavigationGroupId = 'accounts' | 'reports' | 'administration' | 'monitoring' | 'subscription' | 'networks' | 'support' | 'updates'
type NavigationItem = { id: string; label: string; icon: ReactNode; view?: View; permission?: string; onSelect?: () => void }

function Icon({ children }: { children: ReactNode }) {
  return <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round">{children}</svg>
}

const navigationGroups: { id: NavigationGroupId; label: string; icon: ReactNode; items: NavigationItem[] }[] = [
  {
    id: 'accounts',
    label: 'Accounts',
    icon: <Icon><circle cx="12" cy="8" r="4" /><path d="M4 21a8 8 0 0 1 16 0" /></Icon>,
    items: [
      { id: 'overview', label: 'Overview', view: 'overview', icon: <Icon><rect x="3" y="3" width="7" height="7" rx="1" /><rect x="14" y="3" width="7" height="7" rx="1" /><rect x="3" y="14" width="7" height="7" rx="1" /><rect x="14" y="14" width="7" height="7" rx="1" /></Icon> },
      { id: 'security', label: 'Account security', view: 'security', icon: <Icon><rect x="4" y="10" width="16" height="11" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3" /></Icon> },
      { id: 'users', label: 'Users', view: 'users', permission: 'users.manage', icon: <Icon><circle cx="9" cy="8" r="3" /><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v1" /></Icon> },
      { id: 'invitations', label: 'Invitations', view: 'invitations', permission: 'invitations.manage', icon: <Icon><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></Icon> },
    ],
  },
  {
    id: 'reports',
    label: 'Reports',
    icon: <Icon><path d="M4 20V4M4 20h16M8 16v-5M12 16V7M16 16v-3M20 16V5" /></Icon>,
    items: [
      { id: 'reports', label: 'Organization reports', view: 'reports', icon: <Icon><path d="M4 20V4M4 20h16M8 16v-5M12 16V7M16 16v-3" /></Icon> },
      { id: 'business-insights', label: 'Business insights', view: 'business-insights', permission: 'business_data.view', icon: <Icon><path d="M4 19V5m0 14h16M8 15v-4m4 4V7m4 8v-6m4 6V3" /></Icon> },
    ],
  },
  {
    id: 'administration',
    label: 'Administration',
    icon: <Icon><circle cx="12" cy="12" r="3" /><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.7-1.4-2.4L7.3 15a8 8 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.7 1.4 2.4-1.4 1.1a8 8 0 0 1-.1 2Z" /></Icon>,
    items: [
      { id: 'organization', label: 'Organization', view: 'organization', icon: <Icon><path d="M3 21h18M5 21V5h14v16M9 9h2m2 0h2m-6 4h2m2 0h2M10 21v-4h4v4" /></Icon> },
      { id: 'facilities', label: 'Facilities', view: 'facilities', icon: <Icon><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-5h6v5M10 10h4m-2-2v4" /></Icon> },
      { id: 'business-domains', label: 'Business domains', view: 'business-domains', permission: 'business_domains.manage', icon: <Icon><path d="M4 5h16v14H4zM8 9h8m-8 4h8m-8 3h4" /></Icon> },
    ],
  },
  {
    id: 'monitoring',
    label: 'Monitoring',
    icon: <Icon><path d="M3 12h4l3-8 4 16 3-8h4" /></Icon>,
    items: [
      { id: 'servers', label: 'Servers', view: 'servers', permission: 'servers.manage', icon: <Icon><rect x="3" y="4" width="18" height="7" rx="1" /><rect x="3" y="13" width="18" height="7" rx="1" /><path d="M7 7h.01M7 16h.01" /></Icon> },
      { id: 'sync', label: 'Operational sync', view: 'sync', permission: 'servers.manage', icon: <Icon><path d="M20 7h-5V2M4 17h5v5M20 7a8 8 0 0 0-14-2L4 7M4 17a8 8 0 0 0 14 2l2-2" /></Icon> },
    ],
  },
  {
    id: 'subscription',
    label: 'Subscription',
    icon: <Icon><rect x="2.5" y="4" width="19" height="16" rx="2" /><path d="M3 9h18M7 15h4" /></Icon>,
    items: [
      { id: 'license', label: 'License', view: 'license', permission: 'license.manage', icon: <Icon><path d="M5 3h14v18l-7-3-7 3zM9 8h6M9 12h6" /></Icon> },
    ],
  },
  {
    id: 'networks',
    label: 'Networks',
    icon: <Icon><circle cx="12" cy="5" r="2" /><circle cx="5" cy="18" r="2" /><circle cx="19" cy="18" r="2" /><path d="m11 7-5 9m7-9 5 9M7 18h10" /></Icon>,
    items: [
      { id: 'nhis', label: 'NHIS', icon: <Icon><circle cx="12" cy="12" r="9" /><path d="M12 7v10M7 12h10" /></Icon> },
      { id: 'medical-passport', label: 'Medical Passport', icon: <Icon><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="M5.5 16a3.5 3.5 0 0 1 7 0m3-5h3m-3 3h3" /></Icon> },
      { id: 'fhir', label: 'FHIR', icon: <Icon><path d="M8 5H5v14h3m8-14h3v14h-3M10 9l-2 3 2 3m4-6 2 3-2 3" /></Icon> },
    ],
  },
  {
    id: 'support',
    label: 'Support',
    icon: <Icon><path d="M4 13v-2a8 8 0 0 1 16 0v2m-16 0v4h4v-6H4m16 2v4h-4v-6h4m-4 6a5 5 0 0 1-5 3h-1" /></Icon>,
    items: [
      { id: 'support-tickets', label: 'Support tickets', icon: <Icon><path d="M4 5h16v4a3 3 0 0 0 0 6v4H4v-4a3 3 0 0 0 0-6V5Z" /><path d="M12 8v1m0 3v1m0 3v.01" /></Icon> },
      { id: 'help-center', label: 'Help center', icon: <Icon><circle cx="12" cy="12" r="9" /><path d="M9.5 9a2.5 2.5 0 1 1 4.2 1.8c-1 .9-1.7 1.2-1.7 2.7m0 3v.01" /></Icon> },
      { id: 'contact-support', label: 'Contact support', icon: <Icon><path d="M20 11.5a7.5 7.5 0 0 1-8 7.5 8 8 0 0 1-3.5-.8L4 20l1.2-3.6A7 7 0 0 1 4 12c0-4.1 3.6-7.5 8-7.5s8 3.1 8 7Z" /><path d="M8 12h8" /></Icon> },
    ],
  },
  {
    id: 'updates',
    label: 'Updates',
    icon: <Icon><path d="M4 11V7l13-4v18L4 17v-4m0-2h6v6m12-7v4" /></Icon>,
    items: [
      { id: 'latest-updates', label: 'Latest updates', icon: <Icon><path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Zm7 12 .9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z" /></Icon> },
      { id: 'release-notes', label: 'Release notes', icon: <Icon><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 12h7m-7 4h7" /></Icon> },
    ],
  },
]

export function Dashboard({ session, onSignOut, onPlatformWorkspace }: { session: CurrentSession; onSignOut: () => Promise<void>; onPlatformWorkspace?: () => void }) {
  const [view, setView] = useState<View>('overview')
  const [list, setList] = useState<Organization[] | null>(null)
  const [selected, setSelected] = useState<string | null>(null)
  const [refresh, setRefresh] = useState(0)
  const [error, setError] = useState('')
  const [accessError, setAccessError] = useState<{ id: string; message: string } | null>(null)
  const [signOutError, setSignOutError] = useState('')
  const [signingOut, setSigningOut] = useState(false)
  const [access, setAccess] = useState<OrganizationDetail | null>(null)
  const [expandedGroup, setExpandedGroup] = useState<NavigationGroupId | null>('accounts')
  const [comingSoon, setComingSoon] = useState<string | null>(null)

  useEffect(() => { window.scrollTo(0, 0) }, [])

  useEffect(() => {
    let active = true
    async function loadOrganizations() {
      const all: Organization[] = []
      let page = 1
      let lastPage = 1
      do {
        const result = await organizations(page)
        if (!active) return
        all.push(...result.data)
        setList([...all])
        setSelected((current) => current ?? all[0]?.id ?? null)
        lastPage = result.last_page
        page += 1
      } while (page <= lastPage)
      setList(all)
      setError('')
      setSelected((current) => all.some((item) => item.id === current) ? current : all[0]?.id ?? null)
    }
    loadOrganizations().catch((cause: unknown) => {
      if (active) setError(managementError(cause))
    })
    return () => { active = false }
  }, [refresh])

  useEffect(() => {
    let active = true
    if (selected) {
      organization(selected).then((detail) => { if (active) { setAccess(detail); setAccessError(null) } })
        .catch((cause: unknown) => { if (active) setAccessError({ id: selected, message: managementError(cause) }) })
    }
    return () => { active = false }
  }, [selected, refresh])

  async function signOut() {
    setSigningOut(true)
    setSignOutError('')
    try { await onSignOut() } catch { setSignOutError('Could not sign out. Please try again.') } finally { setSigningOut(false) }
  }

  const title = navigationGroups.flatMap((group) => group.items).find((item) => item.view === view)?.label ?? 'Overview'
  const currentAccess = access?.id === selected ? access : null
  const selectedOrganization = list?.find((item) => item.id === selected) ?? null
  const currentError = error || (accessError?.id === selected ? accessError.message : '')
  return <div className="dashboard">
    <a className="skip-link" href="#dashboard-main">Skip to dashboard content</a>
    <aside className="dashboard-sidebar">
      <div className="dashboard-brand"><img className="brand-logo" src="/medisphere-logo.png" alt="" /><span>Medi<span className="brand-accent">Sphere</span><small>PLATFORM</small></span></div>
      <p className="dashboard-nav-label">WORKSPACE</p>
      <nav className="dashboard-nav" aria-label="Dashboard navigation">
        {navigationGroups.map((group) => {
          const groupItems: NavigationItem[] = group.id === 'administration' && onPlatformWorkspace
            ? [...group.items, { id: 'platform-workspace', label: 'Platform workspace', icon: <Icon><path d="M3 21h18M5 21V5h14v16M9 9h2m2 0h2m-6 4h2m2 0h2" /></Icon>, onSelect: onPlatformWorkspace }]
            : group.items
          const items = groupItems.filter((item) => {
            if (item.id === 'facilities') return currentAccess !== null && currentAccess.facility_management_enabled && currentAccess.can_view_facilities
            return !item.permission || currentAccess?.permissions.includes(item.permission)
          })
          const expanded = expandedGroup === group.id
          const menuId = `dashboard-navigation-${group.id}`

          return <div className="dashboard-nav-group" key={group.id}>
            <button className="dashboard-nav-group-toggle" type="button" aria-expanded={expanded} aria-controls={menuId} onClick={() => setExpandedGroup(expanded ? null : group.id)}>
              <span className="dashboard-nav-group-label">{group.icon}<span>{group.label}</span></span>
              <Icon><path d="m6 9 6 6 6-6" /></Icon>
            </button>
            <div className="dashboard-nav-items" id={menuId} hidden={!expanded}>
              {items.map((item) => <button
                className="dashboard-nav-item"
                key={item.id}
                type="button"
                aria-current={item.view === view ? 'page' : undefined}
                onClick={() => {
                  setExpandedGroup(group.id)
                  if (item.view) {
                    setView(item.view)
                    setComingSoon(null)
                  } else if (item.onSelect) {
                    setComingSoon(null)
                    item.onSelect()
                  } else {
                    setComingSoon(item.label)
                  }
                }}
              >{item.icon}<span>{item.label}</span></button>)}
            </div>
          </div>
        })}
      </nav>
      <div className="dashboard-sidebar-note"><strong>Test environment</strong><p>Use made-up data only. Real patient or facility data must not be used.</p></div>
    </aside>
    <div className="dashboard-body">
      <header className="dashboard-header">
        <div><p>ORGANIZATION WORKSPACE</p><strong>{title}</strong></div>
        <div className="dashboard-header-actions">
          <select className="dashboard-org-select" aria-label="Select organization" value={selected ?? ''} disabled={!list || list.length === 0} onChange={(event) => { setView('overview'); setSelected(event.target.value) }}>
            {!list && <option value="">{error ? 'Organizations unavailable' : 'Loading organizations...'}</option>}
            {list?.length === 0 && <option value="">No organizations assigned</option>}
            {selected && list && !list.some((item) => item.id === selected) && <option value={selected}>Selected organization</option>}
            {list?.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select>
          <div className="dashboard-account"><span className="dashboard-avatar" aria-hidden="true">{session.name.trim().charAt(0).toUpperCase() || 'U'}</span><span className="dashboard-account-name">{session.name}</span><button type="button" disabled={signingOut} onClick={() => { void signOut() }}>{signingOut ? 'Signing out...' : 'Sign out'}</button></div>
        </div>
      </header>
      <main className="dashboard-main" id="dashboard-main">
        {signOutError && <p className="auth-error" role="alert">{signOutError}</p>}
        {comingSoon && <div className="dashboard-coming-soon" role="status">
          <span className="dashboard-coming-soon-icon"><Icon><path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Zm7 12 .9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z" /></Icon></span>
          <div><h2>{comingSoon} is coming soon</h2><p>We’re working on this feature and will share an update as soon as it’s ready.</p></div>
          <button type="button" className="dashboard-coming-soon-close" aria-label="Dismiss coming soon message" onClick={() => setComingSoon(null)}><Icon><path d="m6 6 12 12M18 6 6 18" /></Icon></button>
        </div>}
        <div className="dashboard-heading"><div><p className="dashboard-kicker">MEDISPHERE / {title.toUpperCase()}</p><h1>{title}</h1><p>{view === 'overview' ? `Welcome, ${session.name}. Here is your workspace at a glance.` : view === 'facilities' ? 'Your facilities, all in one place.' : view === 'security' ? 'Manage your own MFA recovery codes.' : `View ${title.toLowerCase()} for your selected organization.`}</p></div><span className="dashboard-test-badge">SYNTHETIC DATA ONLY</span></div>
        {currentError && <div className="dashboard-panel"><p className="auth-error" role="alert">{currentError}</p><button className="dashboard-action" type="button" onClick={() => setRefresh((value) => value + 1)}>Try again</button></div>}
        {view === 'overview' && !currentAccess && selectedOrganization && <div className="dashboard-welcome">
          <div><p className="dashboard-kicker">YOUR WORKSPACE</p><h2>{selectedOrganization.name}</h2><p>Loading organization details and workspace summaries...</p></div>
          <span className="dashboard-status">{selectedOrganization.status}</span>
        </div>}
        {view === 'security' ? <SecuritySettings /> : <>
          {!list && !error && <Loading message="Loading organizations..." />}
          {list && list.length === 0 && <div className="dashboard-panel"><h2>No organizations assigned</h2><p>Contact your organization administrator for access.</p></div>}
          {list && list.length > 0 && <>
            {['reports', 'business-insights', 'business-domains'].includes(view) && selected && !currentAccess && !currentError && <Loading message="Loading organization details..." />}
            {selected && currentAccess && (view === 'reports'
              ? <OrganizationReports key={`${selected}:${currentAccess.permissions.includes('license.manage')}`} detail={currentAccess} />
              : view === 'business-domains'
                ? <BusinessDomains key={selected} detail={currentAccess} />
                : view === 'business-insights'
                  ? <BusinessInsights key={selected} organizationId={selected} detail={currentAccess} />
              : <OrganizationManagement
                key={selected}
                id={selected}
                initialDetail={currentAccess}
                view={view}
                onNavigate={setView}
                onOrganizationDetailChange={(detail) => setAccess(detail)}
              />)}
          </>}
        </>}
      </main>
    </div>
  </div>
}
