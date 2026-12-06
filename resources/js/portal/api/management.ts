import { ApiError, csrfToken, request } from './session'

export function managementError(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 401) return 'Your session has ended. Sign in again.'
    if (error.status === 403) return 'You do not have permission for this action, or your sign-in needs verification.'
    if (error.status === 404) return 'This feature is unavailable or the selected item no longer exists.'
    if (error.status === 422) return 'Check the values and try again. Validation failed.'
  }
  return 'The request could not be completed. Check your connection and try again.'
}

export type Organization = { id: string; name: string; status: string }
export type BusinessDomain = { id: number; slug: string; name: string }
export type BusinessDomainOptions = { available: BusinessDomain[]; selected: BusinessDomain[] }
export type BusinessInsightFeatures = {
  enabled: boolean
  pharmacy: boolean
  billing: boolean
  finance: boolean
  synchronization: boolean
  gross_profit: boolean
  cash_flow: boolean
}
export type PharmacyFacilitySummary = {
  facility_id: string
  facility_name: string
  currency: string | null
  billed_revenue: string | null
  other_revenue: string | null
  collections: string | null
  expenses_recorded: string | null
  expenses_paid: string | null
  stock_purchases: string | null
  stock_purchase_payments: string | null
  cost_of_goods_sold: string | null
  gross_profit: string | null
  operating_profit: string | null
  cash_flow: string | null
  currency_unavailable: boolean
  last_business_sync_at: string | null
}
export type PharmacyBusinessInsights = {
  from: string
  to: string
  features: BusinessInsightFeatures
  facilities: PharmacyFacilitySummary[]
  expiry_counts: Record<string, { facility_id: string; expired: number; expiring_30_days: number; expiring_31_to_60_days: number }>
  expiry_alerts: { facility_name: string; medicine_name: string; batch_number: string; quantity_remaining: number; expiry_date: string }[]
  expenses: { facility_name: string; business_date: string; currency: string; amount: string; category: string | null; department: string | null; status: string | null }[]
  expenses_truncated: boolean
}
export type OrganizationDetail = Organization & {
  can_manage: boolean
  can_view_facilities: boolean
  facility_management_enabled: boolean
  facility_limit: number | null
  server_limit: number | null
  business_insights: BusinessInsightFeatures
  permissions: string[]
  onboarding: {
  legal_name: string; organization_type: string; ownership_type: string; owner_name: string
  registration_authority: string; registration_number: string; address_line_1: string; address_line_2: string | null
  city: string; state_region: string; postal_code: string | null; country: string
  notice_version: string; authority_confirmed: boolean; processing_consent: boolean; accepted_at: string; accepted_by_name: string | null
} | null
}
export type Facility = { id: string; organization_id: string; name: string; status: string; locale: string | null; time_zone: string | null }
export type OrganizationRole = { id: string; name: string; permissions: string[] }
export type AvailableRole = Pick<OrganizationRole, 'id' | 'name'>
export type Invitation = { id: string; email: string; role: string; invited_by: number; created_at: string; expires_at: string; accepted_at: string | null; revoked_at: string | null; status: 'pending' | 'expired' | 'revoked' | 'accepted'; can_resend: boolean; can_revoke: boolean }
export type Membership = { id: string; user_id: number; role: string; status: 'active' | 'suspended'; facility_id: string | null; facility: null | { id: string; name: string }; user: { id: number; name: string; email: string } }
export type KernelBridgeLicenseLink = {
  link_uuid?: string
  product_code?: string
  license_uuid?: string
  subscription_uuid?: string | null
  status: string
  license_status: string | null
  subscription_status?: string | null
  plan_name?: string | null
  entitlement_revision?: number | null
  entitlements?: { key: string; name?: string; enabled: boolean; limit?: string | number | null }[]
  entitlement_framework?: {
    schema_version: number
    source: string
    catalog_revision: number
    source_revision: number
    grants: Record<string,
      | { type: 'capability'; enabled: boolean }
      | { type: 'limit'; state: 'finite' | 'unlimited'; value?: number; unit: string; scope: string; period?: string }>
  } | null
  starts_at?: string | null
  ends_at?: string | null
  expires_at?: string | null
  grace_expires_at?: string | null
  verified_at?: string | null
}
export type ServerInstallation = {
  id: string
  facility_id: string
  facility_name: string | null
  installation_uuid: string
  name: string
  status: 'registered' | 'activation_code_issued' | 'revoked'
  activation_code_expires_at: string | null
  created_at: string
}
export type ActivatedServer = {
  installation_uuid: string
  device_name: string | null
  runtime_type: string | null
  status: 'active' | 'revoked' | 'deactivated'
  activated_at: string | null
  last_verified_at: string | null
  expires_at: string | null
  operational_health?: { status: 'unknown' } | {
    status: 'online' | 'delayed' | 'offline'
    received_at: string
    observed_at: string
    version: string
    pending_count: number
    failed_count: number
    enabled_modules: string[]
  }
}
export type Page<T> = { data: T[]; current_page: number; last_page: number; total: number; operational_sync_enrollment_enabled?: boolean }
export type OperationalSyncSummary = { status: 'disabled' | 'unlinked' } | {
  status: 'available'
  enrolled: number
  online: number
  delayed: number
  offline: number
  unknown: number
  pending_count: number
  failed_count: number
  latest_received_at: string | null
}
type Envelope<T> = { data: T }
type LicensingOverview = { link: KernelBridgeLicenseLink | null; installations: ServerInstallation[] }
type ActivationCode = { installation_uuid: string; activation_code: string; expires_at: string }

const base = '/api/v1/organizations'
const organizationPath = (id: string) => `${base}/${encodeURIComponent(id)}`
const platformOrganizationPath = (id: string) => `/api/v1/platform/organizations/${encodeURIComponent(id)}`

export async function operationalSyncSummary(id: string): Promise<OperationalSyncSummary> {
  const result = await request<Envelope<OperationalSyncSummary>>(`${organizationPath(id)}/operational-sync-summary`, { cache: 'no-store' })
  return result.data
}

export function organizations(page: number, perPage = 100): Promise<Page<Organization>> {
  return request(`${base}?page=${page}&per_page=${perPage}`)
}

export async function organization(id: string): Promise<OrganizationDetail> {
  return (await request<Envelope<OrganizationDetail>>(organizationPath(id))).data
}

export function platformOrganizations(page: number): Promise<Page<Organization>> {
  return request(`/api/v1/platform/organizations?page=${page}`)
}

export function updatePlatformOrganization(id: string, name: string): Promise<Organization> {
  return write(platformOrganizationPath(id), 'PATCH', { name })
}

export async function archivePlatformOrganization(id: string): Promise<Organization> {
  const token = await csrfToken()
  const result = await request<Envelope<Organization>>(platformOrganizationPath(id), {
    method: 'DELETE',
    headers: { 'X-CSRF-TOKEN': token },
  })
  return result.data
}

export function restorePlatformOrganization(id: string): Promise<Organization> {
  return write(`${platformOrganizationPath(id)}/restore`, 'POST', {})
}

export async function businessDomains(id: string): Promise<BusinessDomainOptions> {
  return (await request<Envelope<BusinessDomainOptions>>(`${organizationPath(id)}/business-domains`)).data
}

export async function pharmacyBusinessInsights(id: string, from: string, to: string): Promise<PharmacyBusinessInsights> {
  return (await request<Envelope<PharmacyBusinessInsights>>(`${organizationPath(id)}/business-insights?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`, { cache: 'no-store' })).data
}

export async function updateBusinessDomains(id: string, domainIds: number[]): Promise<BusinessDomainOptions> {
  return write(`${organizationPath(id)}/business-domains`, 'PATCH', { domain_ids: domainIds })
}

export function facilities(id: string, page: number, perPage = 25): Promise<Page<Facility>> {
  return request(`${organizationPath(id)}/facilities?page=${page}&per_page=${perPage}`)
}

async function write<T>(path: string, method: 'POST' | 'PATCH', body: object): Promise<T> {
  const token = await csrfToken()
  const result = await request<Envelope<T>>(path, {
    method,
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
    body: JSON.stringify(body),
  })
  return result.data
}

export function renameOrganization(id: string, name: string): Promise<Organization> {
  return write(organizationPath(id), 'PATCH', { name })
}

export async function inviteMember(id: string, email: string, roleId: string): Promise<void> {
  const token = await csrfToken()
  await request(`${organizationPath(id)}/invitations`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
    body: JSON.stringify({ email, role_id: roleId }),
  })
}

export async function availableRoles(id: string): Promise<AvailableRole[]> {
  return (await request<Envelope<AvailableRole[]>>(`${organizationPath(id)}/roles`)).data
}

export function invitations(id: string): Promise<Page<Invitation>> {
  return request(`${organizationPath(id)}/invitations?per_page=100`)
}

export async function resendInvitation(id: string, invitationId: string): Promise<void> {
  const token = await csrfToken()
  await request(`${organizationPath(id)}/invitations/${encodeURIComponent(invitationId)}/resend`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
  })
}

export async function revokeInvitation(id: string, invitationId: string): Promise<void> {
  const token = await csrfToken()
  await request(`${organizationPath(id)}/invitations/${encodeURIComponent(invitationId)}`, {
    method: 'DELETE',
    headers: { 'X-CSRF-TOKEN': token },
  })
}

export function memberships(id: string): Promise<Page<Membership>> {
  return request(`${organizationPath(id)}/memberships?per_page=100`)
}

export async function licensingOverview(id: string): Promise<LicensingOverview> {
  return (await request<Envelope<LicensingOverview>>(`${organizationPath(id)}/licensing`, { cache: 'no-store' })).data
}

export async function linkKernelBridgeAccount(id: string, activationCode: string): Promise<KernelBridgeLicenseLink> {
  return write(organizationPath(id) + '/licensing/link', 'POST', { activation_code: activationCode })
}

export async function refreshKernelBridgeLink(id: string): Promise<KernelBridgeLicenseLink> {
  return write(organizationPath(id) + '/licensing/refresh', 'POST', {})
}

export async function unlinkKernelBridgeAccount(id: string): Promise<KernelBridgeLicenseLink> {
  const token = await csrfToken()
  return (await request<Envelope<KernelBridgeLicenseLink>>(`${organizationPath(id)}/licensing/link`, {
    method: 'DELETE',
    headers: { 'X-CSRF-TOKEN': token },
  })).data
}

export async function registerServerInstallation(id: string, facilityId: string, name: string): Promise<ServerInstallation> {
  return write(organizationPath(id) + '/installations', 'POST', { facility_id: facilityId, name })
}

export function activatedServers(id: string, page: number): Promise<Page<ActivatedServer>> {
  return request(organizationPath(id) + `/activated-servers?page=${page}`)
}

export async function issueInstallationActivationCode(id: string, installationId: string): Promise<ActivationCode> {
  return write(organizationPath(id) + `/installations/${encodeURIComponent(installationId)}/activation-code`, 'POST', {})
}

export async function revokeServerInstallation(id: string, installationId: string): Promise<ServerInstallation> {
  return write(organizationPath(id) + `/installations/${encodeURIComponent(installationId)}/revoke`, 'POST', {})
}

export function issueOperationalSyncCode(id: string, installationUuid: string): Promise<{ code: string; expires_at: string }> {
  return write(`${organizationPath(id)}/operational-sync-enrollment`, 'POST', { installation_uuid: installationUuid })
}

export async function revokeOperationalSync(id: string, installationUuid: string): Promise<void> {
  const token = await csrfToken()
  await request(`${organizationPath(id)}/operational-sync/${encodeURIComponent(installationUuid)}`, {
    method: 'DELETE', headers: { 'X-CSRF-TOKEN': token },
  })
}

export function updateMembership(id: string, membershipId: string, payload: { role: string; status: 'active' | 'suspended'; facility_id: string | null }): Promise<Membership> {
  return write(`${organizationPath(id)}/memberships/${encodeURIComponent(membershipId)}`, 'PATCH', payload)
}

export async function removeMembership(id: string, membershipId: string): Promise<void> {
  const token = await csrfToken()
  await request(`${organizationPath(id)}/memberships/${encodeURIComponent(membershipId)}`, {
    method: 'DELETE',
    headers: { 'X-CSRF-TOKEN': token },
  })
}

export function saveFacility(id: string, facilityId: string | null, fields: { name: string; locale: string | null; time_zone: string | null }): Promise<Facility> {
  const path = `${organizationPath(id)}/facilities${facilityId ? `/${encodeURIComponent(facilityId)}` : ''}`
  return write(path, facilityId ? 'PATCH' : 'POST', fields)
}
