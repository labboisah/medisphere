import { after, test } from 'node:test'
import assert from 'node:assert/strict'
import { createServer } from 'vite'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'

const server = await createServer({ server: { middlewareMode: true }, appType: 'custom', logLevel: 'error' })
after(async () => { await server.close() })
const { reportCategoriesForLink, reportLinkForTemplate } = await server.ssrLoadModule('/resources/js/portal/reportCatalog.ts')
const { OrganizationReports, ReportSummaryContent } = await server.ssrLoadModule('/resources/js/portal/OrganizationReports.tsx')
const { Dashboard } = await server.ssrLoadModule('/resources/js/portal/Dashboard.tsx')
const { PlatformDashboard } = await server.ssrLoadModule('/resources/js/portal/PlatformDashboard.tsx')
const { Invitation } = await server.ssrLoadModule('/resources/js/portal/Invitation.tsx')

const link = {
  status: 'approved', license_status: 'active', product_code: 'MEDISPHERE',
  verified_at: '2026-01-01T00:00:00Z', entitlements: [],
}
const grant = (key, enabled = true) => ({ key, enabled })
const keys = (entitlements) => reportCategoriesForLink({ ...link, entitlements }).map((item) => item.key)

test('selects categories from current and legacy product grants', () => {
  const result = keys([grant('medisphere.module.patient_records'), grant('maternity'), grant('finance', false)])
  assert.ok(result.includes('patients'))
  assert.ok(result.includes('visits'))
  assert.ok(result.includes('deliveries'))
  assert.ok(result.includes('labour_episodes'))
  assert.ok(!result.includes('admissions'))
  assert.ok(!result.includes('finance'))
})

test('current grants override legacy grants and unsupported grants are ignored', () => {
  assert.deepEqual(keys([grant('maternity'), grant('mediflow.module.maternity', false), grant('medisphere.module.maternity', false), grant('other')]), [])
  assert.ok(keys([grant('medisphere.module.maternity', true), grant('mediflow.module.maternity', false)]).includes('labour_episodes'))
  assert.deepEqual(keys([]), [])
  assert.ok(keys([grant('medisphere.module.laboratory')]).includes('investigations'))
  assert.ok(keys([grant('mediflow.module.laboratory')]).includes('investigations'))
})

test('clinical care includes separate labour and surgery-category service placeholders', () => {
  const result = reportCategoriesForLink({ ...link, entitlements: [grant('medisphere.module.clinical_care')] })
  assert.equal(result.find((category) => category.key === 'labour_services')?.label, 'Labour services')
  assert.equal(result.find((category) => category.key === 'surgery')?.label, 'Surgery-category services')
  assert.ok(!keys([grant('maternity')]).includes('surgery'))
  assert.ok(!keys([grant('maternity')]).includes('labour_services'))
})

test('requires a verified, approved, usable MediSphere link without assuming missing values', () => {
  assert.equal(reportLinkForTemplate(link), link)
  for (const change of [
    { status: 'revoked' }, { license_status: 'expired' }, { license_status: null },
    { product_code: 'OTHER' }, { product_code: undefined }, { verified_at: null },
  ]) {
    assert.equal(reportLinkForTemplate({ ...link, ...change }), null)
  }
  assert.equal(reportLinkForTemplate(null), null)
})

test('proposed summary fields expose no sample values and follow search', () => {
  const categories = reportCategoriesForLink({ ...link, entitlements: [grant('patient_records'), grant('clinical_care')] })
  const render = (search) => renderToStaticMarkup(React.createElement(ReportSummaryContent, { categories, search }))
  const filtered = render('  SURGERY ')
  assert.ok(categories.every((category) => !Object.hasOwn(category, 'sampleCounts')))
  assert.match(filtered, /Surgery-category services/)
  assert.match(filtered, /Unavailable — pending review/)
  assert.doesNotMatch(filtered, /sample|2026-/i)
  assert.doesNotMatch(filtered, /Patient visits|Deliveries/)
  assert.match(render('prescriptions'), /Prescriptions/)
  assert.match(render('unmatched'), /No summary fields match your search/)
  assert.match(render(''), /Patient visits/)
  assert.doesNotMatch(render(''), /Deliveries/)
})

test('report states actual values are unavailable and respects license permission', () => {
  const detail = { id: 'one', name: 'Example', status: 'active', can_manage: false, can_view_facilities: false, permissions: [], onboarding: null }
  const render = (permissions) => renderToStaticMarkup(React.createElement(OrganizationReports, { detail: { ...detail, permissions } }))
  const restricted = render([])
  assert.match(restricted, /Actual report values are unavailable/)
  assert.doesNotMatch(restricted, /sample|2026-/i)
  assert.match(restricted, /License-management permission is required/)
  assert.doesNotMatch(restricted, /Connection health|Report data/)
  assert.match(render(['license.manage']), /Loading linked plan/)
})

test('workspaces and invitations display the MediSphere platform brand', () => {
  const session = { id: 1, name: 'Example' }
  const onSignOut = async () => {}
  const dashboard = renderToStaticMarkup(React.createElement(Dashboard, { session, onSignOut }))
  const platform = renderToStaticMarkup(React.createElement(PlatformDashboard, { session, onSignOut, onOrganizationWorkspace: () => {} }))
  const invitation = renderToStaticMarkup(React.createElement(Invitation, { token: '', session: null, checking: false, onSignOut, onClose: () => {} }))
  for (const html of [dashboard, platform]) {
    assert.match(html, /MEDISPHERE \//)
    assert.match(html, /Medi<span class="brand-accent">Sphere<\/span>/)
    assert.doesNotMatch(html, /MediFlow/)
  }
  assert.match(invitation, /Join MediSphere/)
  assert.match(invitation, /alt="MediSphere"/)
})

test('dashboard groups implemented and planned features in accessible dropdowns', () => {
  const session = { id: 1, name: 'Example' }
  const onSignOut = async () => {}
  const dashboard = renderToStaticMarkup(React.createElement(Dashboard, { session, onSignOut, onPlatformWorkspace: () => {} }))

  for (const group of ['Accounts', 'Reports', 'Administration', 'Monitoring', 'Subscription', 'Networks', 'Support', 'Updates']) {
    assert.match(dashboard, new RegExp(`>${group}</span>`))
  }
  for (const feature of ['NHIS', 'Medical Passport', 'FHIR', 'Support tickets', 'Help center', 'Contact support', 'Latest updates', 'Release notes', 'Platform workspace']) {
    assert.ok(dashboard.includes(feature), feature)
  }
  assert.match(dashboard, /aria-expanded="true" aria-controls="dashboard-navigation-accounts"/)
  assert.match(dashboard, /id="dashboard-navigation-networks" hidden/)
})
