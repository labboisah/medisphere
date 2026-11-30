import { useEffect, useState } from 'react'
import { licensingOverview, managementError, type KernelBridgeLicenseLink, type OrganizationDetail } from './api/management'
import { Loading } from './Loading'
import { reportCategoriesForLink, reportLinkForTemplate, searchReportCategories, type ReportCategory } from './reportCatalog'

type LicenseState = { status: 'loading' } | { status: 'error'; message: string } | { status: 'loaded'; data: KernelBridgeLicenseLink | null }

export function OrganizationReports({ detail }: { detail: OrganizationDetail }) {
  const [refresh, setRefresh] = useState(0)
  const [search, setSearch] = useState('')
  const [licenseState, setLicenseState] = useState<LicenseState>({ status: 'loading' })
  const canManageLicense = detail.permissions.includes('license.manage')

  useEffect(() => {
    let active = true
    if (canManageLicense) {
      licensingOverview(detail.id).then((result) => {
        if (active) setLicenseState({ status: 'loaded', data: result.link })
      }).catch((error: unknown) => {
        if (active) setLicenseState({ status: 'error', message: managementError(error) })
      })
    }
    return () => { active = false }
  }, [detail.id, canManageLicense, refresh])

  const link = canManageLicense && licenseState.status === 'loaded' ? licenseState.data : null
  const usableLink = reportLinkForTemplate(link)
  const categories = usableLink ? reportCategoriesForLink(usableLink) : []

  return <div className="dashboard-data">
    <section className="dashboard-panel">
      <div className="dashboard-panel-heading">
        <div><h2>{detail.name} summary format</h2><p>Proposed summary fields for the linked plan.</p></div>
        {canManageLicense && <button className="dashboard-action" type="button" onClick={() => {
          setLicenseState({ status: 'loading' })
          setRefresh((value) => value + 1)
        }}>Refresh</button>}
      </div>
      <p>Actual report values are unavailable pending privacy, data-definition, and release-control review. The fields below are proposed only.</p>
      {!canManageLicense && <p>License-management permission is required to view the linked plan's report format.</p>}
      {canManageLicense && licenseState.status === 'loading' && <Loading message="Loading linked plan..." />}
      {canManageLicense && licenseState.status === 'error' && <p className="auth-error" role="alert">Could not load the linked plan: {licenseState.message} Use Refresh to try again.</p>}
      {canManageLicense && licenseState.status === 'loaded' && !usableLink && <p>No usable, verified MediSphere account-link snapshot is available. Check the License screen and refresh the link from KernelBridge.</p>}
      {usableLink && <>
        <p>Linked plan: <strong>{usableLink.plan_name || 'Name not available'}</strong> · Last verified: {usableLink.verified_at && new Date(usableLink.verified_at).toLocaleString()} · License status at verification: {usableLink.license_status}.</p>
        <p>Based on enabled grants in the last verified organization account-link snapshot, which may be outdated. It is not a verified list of modules active on an individual Clinic installation. Refreshing this page does not reverify the license; use the License screen to refresh from KernelBridge.</p>
        {categories.length === 0 ? <p>No recognized enabled reporting categories were found in this snapshot. Check the linked plan's entitlements on the License screen.</p> : <>
          <label className="report-search">Search summary fields
            <input type="search" value={search} onChange={(event) => setSearch(event.target.value)} />
          </label>
          <ReportSummaryContent categories={categories} search={search} />
        </>}
      </>}
    </section>
  </div>
}

export function ReportSummaryContent({ categories, search }: { categories: ReportCategory[]; search: string }) {
  const filtered = searchReportCategories(categories, search)

  if (filtered.length === 0) return <p>No summary fields match your search.</p>

  return <div className="report-table-container"><table className="report-table">
    <caption>Proposed summary fields; actual values unavailable</caption>
    <thead><tr><th scope="col">Summary</th><th scope="col">Data status</th></tr></thead>
    <tbody>{filtered.map((category) => <tr key={category.key}>
      <th scope="row">{category.label}</th>
      <td>Unavailable — pending review</td>
    </tr>)}</tbody>
  </table></div>
}
