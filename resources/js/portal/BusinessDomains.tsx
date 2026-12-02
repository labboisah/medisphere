import { useEffect, useState } from 'react'
import { businessDomains, managementError, updateBusinessDomains, type BusinessDomainOptions } from './api/management'
import type { OrganizationDetail } from './api/management'
import { Loading } from './Loading'

export function BusinessDomains({ detail }: { detail: OrganizationDetail }) {
  const [data, setData] = useState<BusinessDomainOptions | null>(null)
  const [selected, setSelected] = useState<number[]>([])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let active = true
    businessDomains(detail.id).then((result) => {
      if (!active) return
      setData(result)
      setSelected(result.selected.map((domain) => domain.id))
      setError('')
    }).catch((cause: unknown) => {
      if (active) setError(managementError(cause))
    })
    return () => { active = false }
  }, [detail.id])

  async function save() {
    setBusy(true)
    setError('')
    try {
      const result = await updateBusinessDomains(detail.id, selected)
      setData(result)
      setSelected(result.selected.map((domain) => domain.id))
    } catch (cause) {
      setError(managementError(cause))
    } finally {
      setBusy(false)
    }
  }

  if (!detail.permissions.includes('business_domains.manage')) {
    return <section className="dashboard-panel"><h2>Business domains</h2><p>You do not have permission to manage this organization’s business domains.</p></section>
  }

  return <section className="dashboard-panel">
    <div className="dashboard-panel-heading">
      <div><h2>{detail.name} business domains</h2><p>Choose the domains this account operates. Synchronized operational records remain associated with their mapped facility.</p></div>
      <button className="dashboard-action" type="button" disabled={busy || !data} onClick={() => { void save() }}>{busy ? 'Saving…' : 'Save domains'}</button>
    </div>
    {error && <p className="auth-error" role="alert">{error}</p>}
    {!data && !error && <Loading message="Loading business domains..." />}
    {data && <div className="business-domain-list">
      {data.available.map((domain) => <label className="business-domain-option" key={domain.id}>
        <input
          type="checkbox"
          checked={selected.includes(domain.id)}
          onChange={(event) => setSelected((current) => event.target.checked
            ? [...current, domain.id]
            : current.filter((id) => id !== domain.id))}
        />
        <span><strong>{domain.name}</strong><small>{domain.slug}</small></span>
      </label>)}
    </div>}
  </section>
}
