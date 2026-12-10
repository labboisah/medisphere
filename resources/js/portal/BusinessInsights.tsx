import { useEffect, useState } from 'react'
import { managementError, pharmacyBusinessInsights, type BusinessInsightFeatures, type OrganizationDetail, type PharmacyBusinessInsights } from './api/management'
import { Loading } from './Loading'

function dateOffset(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() + days)
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

function amount(value: string | null, currency: string | null): string {
  if (!currency || value === null) return '—'
  return new Intl.NumberFormat(undefined, { style: 'currency', currency, maximumFractionDigits: 2 }).format(Number(value))
}

export function BusinessInsights({ organizationId, detail }: { organizationId: string; detail: OrganizationDetail }) {
  const [from, setFrom] = useState(() => dateOffset(-29))
  const [to, setTo] = useState(() => dateOffset(0))
  const [data, setData] = useState<PharmacyBusinessInsights | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [reload, setReload] = useState(0)
  const canView = detail.permissions.includes('business_data.view')
  const hasPlanAccess = detail.business_insights.enabled

  useEffect(() => {
    let active = true
    if (!canView || !hasPlanAccess) {
      setData(null)
      setError('')
      setBusy(false)
      return () => { active = false }
    }

    setBusy(true)
    setData(null)
    setError('')
    pharmacyBusinessInsights(organizationId, from, to).then((result) => {
      if (active) { setData(result); setError('') }
    }).catch((cause: unknown) => {
      if (active) setError(managementError(cause))
    }).finally(() => { if (active) setBusy(false) })
    return () => { active = false }
  }, [organizationId, from, to, canView, hasPlanAccess, reload])

  if (!canView) {
    return <section className="dashboard-panel"><h2>Business insights</h2><p>You do not have permission to view this organization’s financial and pharmacy summaries.</p></section>
  }

  if (!hasPlanAccess) {
    return <section className="dashboard-panel">
      <h2>Business insights</h2>
      <p>Pharmacy business synchronization is not included in this organization’s active subscription. Both Pharmacy and Synchronization grants are required; no business data was requested.</p>
    </section>
  }

  const features: BusinessInsightFeatures = data?.features ?? detail.business_insights
  const enabledModules = [
    features.pharmacy && 'Pharmacy',
    features.billing && 'Billing',
    features.finance && 'Finance',
    features.synchronization && 'Synchronization',
  ].filter((item): item is string => Boolean(item))

  return <div className="dashboard-data">
    {data && <section className="dashboard-panel">
      <h2>Business synchronization</h2>
      <p>Data is scoped to your account’s subscription and facility access. Most recent accepted business data event:</p>
      {data.facilities.length === 0 ? <p>No facilities are available in this organization.</p> : <div className="report-table-container"><table className="report-table">
        <caption>Business data receipt by facility</caption>
        <thead><tr><th>Facility</th><th>Last received</th></tr></thead>
        <tbody>{data.facilities.map((facility) => <tr key={facility.facility_id}>
          <th scope="row">{facility.facility_name}</th>
          <td>{facility.last_business_sync_at ? new Date(facility.last_business_sync_at).toLocaleString() : 'No business data received'}</td>
        </tr>)}</tbody>
      </table></div>}
    </section>}
    <section className="dashboard-panel">
      <div className="dashboard-panel-heading">
        <div><h2>Pharmacy business comparison</h2><p>Facility-level results. Patient identifiers and clinical details are not included.</p></div>
        <button className="dashboard-action" type="button" disabled={busy} onClick={() => setReload((value) => value + 1)}>
          {busy ? 'Refreshing…' : 'Refresh data'}
        </button>
      </div>
      <p>Refresh reloads the latest data received by MediSphere; it does not start synchronization on the installed server.</p>
      <div className="management-form-grid">
        <label>From<input type="date" value={from} max={to} onChange={(event) => setFrom(event.target.value)} /></label>
        <label>To<input type="date" value={to} min={from} onChange={(event) => setTo(event.target.value)} /></label>
      </div>
      {error && <p className="auth-error" role="alert">{error}</p>}
      {busy && !data && <Loading message="Loading pharmacy summaries..." />}
      {data && <>
        <p>Subscription-enabled modules: {enabledModules.join(', ') || 'None'}.</p>
        <p>Period: {data.from} to {data.to}.</p>
        {features.gross_profit && <p>Gross profit = billed revenue − cost of goods sold. Operating profit = gross profit − expenses recorded.</p>}
        {features.cash_flow && <p>Cash flow = collections − expenses paid − stock purchase payments.</p>}
        {features.pharmacy && <p>Stock purchase value is shown separately from payments recorded against stock purchases.</p>}
        {busy && <p role="status">Refreshing business data…</p>}
        {data.facilities.length === 0 ? <p>No facilities are available in this organization.</p> : <div className="report-table-container"><table className="report-table">
          <caption>Pharmacy financial comparison by facility and currency</caption>
          <thead><tr><th>Facility</th><th>Currency</th>
            {features.billing && <><th>Billed</th><th>Collected</th></>}
            {features.finance && <><th>Other revenue</th><th>Expenses recorded</th><th>Expenses paid</th><th>Stock purchase payments</th></>}
            {features.pharmacy && <><th>Stock purchases</th><th>Cost of goods sold</th></>}
            {features.gross_profit && <><th>Gross profit</th><th>Operating profit</th></>}
            {features.cash_flow && <th>Cash flow</th>}
          </tr></thead>
          <tbody>{data.facilities.map((facility) => <tr key={`${facility.facility_id}:${facility.currency ?? 'none'}`}>
            <th scope="row">{facility.facility_name}</th><td>{facility.currency ?? 'Unavailable'}</td>
            {features.billing && <><td>{amount(facility.billed_revenue, facility.currency)}</td><td>{amount(facility.collections, facility.currency)}</td></>}
            {features.finance && <>
              <td>{amount(facility.other_revenue, facility.currency)}</td><td>{amount(facility.expenses_recorded, facility.currency)}</td>
              <td>{amount(facility.expenses_paid, facility.currency)}</td><td>{amount(facility.stock_purchase_payments, facility.currency)}</td>
            </>}
            {features.pharmacy && <><td>{amount(facility.stock_purchases, facility.currency)}</td><td>{amount(facility.cost_of_goods_sold, facility.currency)}</td></>}
            {features.gross_profit && <><td>{amount(facility.gross_profit, facility.currency)}</td><td>{amount(facility.operating_profit, facility.currency)}</td></>}
            {features.cash_flow && <td>{amount(facility.cash_flow, facility.currency)}</td>}
          </tr>)}</tbody>
        </table></div>}
      </>}
    </section>
    {data && features.pharmacy && <section className="dashboard-panel">
      <h2>Expiry alerts</h2>
      {Object.keys(data.expiry_counts).length > 0 && <div className="report-table-container"><table className="report-table">
        <caption>Active expiry totals by facility</caption>
        <thead><tr><th>Facility</th><th>Expired</th><th>Expiring in 30 days</th><th>Expiring in 31–60 days</th></tr></thead>
        <tbody>{data.facilities.map((facility) => {
          const counts = data.expiry_counts[facility.facility_id]
          return <tr key={facility.facility_id}><th scope="row">{facility.facility_name}</th>
            <td>{counts?.expired ?? 0}</td><td>{counts?.expiring_30_days ?? 0}</td><td>{counts?.expiring_31_to_60_days ?? 0}</td>
          </tr>
        })}</tbody>
      </table></div>}
      {data.expiry_alerts.length === 0 ? <p>No active expiry alerts were received.</p> : <div className="report-table-container"><table className="report-table">
        <thead><tr><th>Facility</th><th>Medicine</th><th>Batch</th><th>Quantity remaining</th><th>Expiry date</th></tr></thead>
        <tbody>{data.expiry_alerts.map((alert, index) => <tr key={`${alert.facility_name}:${alert.batch_number}:${index}`}>
          <td>{alert.facility_name}</td><td>{alert.medicine_name}</td><td>{alert.batch_number}</td><td>{alert.quantity_remaining}</td><td>{alert.expiry_date}</td>
        </tr>)}</tbody>
      </table></div>}
    </section>}
    {data && features.finance && <section className="dashboard-panel">
      <h2>Recorded expenses</h2>
      {data.expenses_truncated && <p role="status">Showing the latest 500 expense records for this period. Narrow the date range to view fewer records.</p>}
      {data.expenses.length === 0 ? <p>No expense records were received for this period.</p> : <div className="report-table-container"><table className="report-table">
        <thead><tr><th>Facility</th><th>Date</th><th>Category</th><th>Department</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>{data.expenses.map((expense, index) => <tr key={`${expense.facility_name}:${expense.business_date}:${index}`}>
          <td>{expense.facility_name}</td><td>{expense.business_date}</td><td>{expense.category ?? 'Uncategorized'}</td>
          <td>{expense.department ?? '—'}</td><td>{amount(expense.amount, expense.currency)}</td><td>{expense.status ?? 'Recorded'}</td>
        </tr>)}</tbody>
      </table></div>}
    </section>}
  </div>
}
