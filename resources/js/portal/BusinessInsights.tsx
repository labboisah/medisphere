import { useEffect, useState } from 'react'
import { managementError, pharmacyBusinessInsights, type OrganizationDetail, type PharmacyBusinessInsights } from './api/management'
import { Loading } from './Loading'

function dateOffset(days: number): string {
  const date = new Date()
  date.setDate(date.getDate() + days)
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

function amount(value: string, currency: string | null): string {
  if (!currency) return '—'
  return new Intl.NumberFormat(undefined, { style: 'currency', currency, maximumFractionDigits: 2 }).format(Number(value))
}

export function BusinessInsights({ organizationId, detail }: { organizationId: string; detail: OrganizationDetail }) {
  const [from, setFrom] = useState(() => dateOffset(-29))
  const [to, setTo] = useState(() => dateOffset(0))
  const [data, setData] = useState<PharmacyBusinessInsights | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let active = true
    setBusy(true)
    pharmacyBusinessInsights(organizationId, from, to).then((result) => {
      if (active) { setData(result); setError('') }
    }).catch((cause: unknown) => {
      if (active) setError(managementError(cause))
    }).finally(() => { if (active) setBusy(false) })
    return () => { active = false }
  }, [organizationId, from, to])

  if (!detail.permissions.includes('business_data.view')) {
    return <section className="dashboard-panel"><h2>Business insights</h2><p>You do not have permission to view this organization’s financial and pharmacy summaries.</p></section>
  }

  return <div className="dashboard-data">
    <section className="dashboard-panel">
      <div className="dashboard-panel-heading"><div><h2>Pharmacy business comparison</h2><p>Facility-level results. Patient identifiers and clinical details are not included.</p></div></div>
      <div className="management-form-grid">
        <label>From<input type="date" value={from} max={to} onChange={(event) => setFrom(event.target.value)} /></label>
        <label>To<input type="date" value={to} min={from} onChange={(event) => setTo(event.target.value)} /></label>
      </div>
      {error && <p className="auth-error" role="alert">{error}</p>}
      {busy && !data && <Loading message="Loading pharmacy summaries..." />}
      {data && <>
        <p>Period: {data.from} to {data.to}. Gross profit = billed revenue − cost of goods sold. Operating profit = gross profit − expenses recorded. Cash flow = collections − expenses paid − stock purchase payments.</p>
        <p>Stock purchase value is shown separately from payments recorded against stock purchases.</p>
        {busy && <p role="status">Refreshing business data…</p>}
        {data.facilities.length === 0 ? <p>No facilities are available in this organization.</p> : <div className="report-table-container"><table className="report-table">
          <caption>Pharmacy financial comparison by facility and currency</caption>
          <thead><tr><th>Facility</th><th>Currency</th><th>Billed</th><th>Other revenue</th><th>Collected</th><th>Expenses recorded</th><th>Expenses paid</th><th>Stock purchases</th><th>Cost of goods sold</th><th>Gross profit</th><th>Operating profit</th><th>Cash flow</th></tr></thead>
          <tbody>{data.facilities.map((facility) => <tr key={`${facility.facility_id}:${facility.currency ?? 'none'}`}>
            <th scope="row">{facility.facility_name}</th><td>{facility.currency ?? 'Unavailable'}</td>
            <td>{amount(facility.billed_revenue, facility.currency)}</td><td>{amount(facility.other_revenue, facility.currency)}</td><td>{amount(facility.collections, facility.currency)}</td>
            <td>{amount(facility.expenses_recorded, facility.currency)}</td><td>{amount(facility.expenses_paid, facility.currency)}</td>
            <td>{amount(facility.stock_purchases, facility.currency)}</td><td>{amount(facility.cost_of_goods_sold, facility.currency)}</td>
            <td>{amount(facility.gross_profit, facility.currency)}</td><td>{amount(facility.operating_profit, facility.currency)}</td>
            <td>{amount(facility.cash_flow, facility.currency)}</td>
          </tr>)}</tbody>
        </table></div>}
      </>}
    </section>
    {data && <section className="dashboard-panel">
      <h2>Expiry alerts</h2>
      {data.expiry_alerts.length === 0 ? <p>No active expiry alerts were received.</p> : <div className="report-table-container"><table className="report-table">
        <thead><tr><th>Facility</th><th>Medicine</th><th>Batch</th><th>Quantity remaining</th><th>Expiry date</th></tr></thead>
        <tbody>{data.expiry_alerts.map((alert, index) => <tr key={`${alert.facility_name}:${alert.batch_number}:${index}`}>
          <td>{alert.facility_name}</td><td>{alert.medicine_name}</td><td>{alert.batch_number}</td><td>{alert.quantity_remaining}</td><td>{alert.expiry_date}</td>
        </tr>)}</tbody>
      </table></div>}
    </section>}
    {data && <section className="dashboard-panel">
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
