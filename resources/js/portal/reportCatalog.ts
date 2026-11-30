import type { KernelBridgeLicenseLink } from './api/management'

export type ReportCategory = { key: string; label: string; modules: string[] }

// Keep these proposed categories aligned with Clinic's InsightCategoryCatalog.
const categories: ReportCategory[] = [
  { key: 'patients', label: 'New patient registrations', modules: ['patient_records'] },
  { key: 'visits', label: 'Patient visits', modules: ['patient_records'] },
  { key: 'prescriptions', label: 'Prescriptions', modules: ['clinical_care'] },
  { key: 'care', label: 'Drug charts', modules: ['clinical_care'] },
  { key: 'consultations', label: 'Consultations', modules: ['doctor', 'specialist'] },
  { key: 'investigations', label: 'Investigation results', modules: ['laboratory', 'radiology'] },
  { key: 'labour_services', label: 'Labour services', modules: ['clinical_care'] },
  { key: 'surgery', label: 'Surgery-category services', modules: ['clinical_care'] },
  { key: 'admissions', label: 'Admissions', modules: ['clinical_care'] },
  { key: 'labours', label: 'Services named labor', modules: ['maternity'] },
  { key: 'labour_episodes', label: 'Labour episodes', modules: ['maternity'] },
  { key: 'deliveries', label: 'Deliveries', modules: ['maternity'] },
  { key: 'postnatal_examinations', label: 'Postnatal examinations', modules: ['maternity'] },
  { key: 'antenatal', label: 'ANC consultations', modules: ['maternity'] },
  { key: 'newborns', label: 'Newborns', modules: ['maternity'] },
  { key: 'medicines', label: 'Medicines', modules: ['pharmacy'] },
  { key: 'medicine_stock', label: 'Medicine stock', modules: ['pharmacy'] },
  { key: 'consumable_stock', label: 'Consumable stock', modules: ['department_management'] },
  { key: 'sales', label: 'Pharmacy transactions', modules: ['pharmacy'] },
  { key: 'finance', label: 'Finance', modules: ['finance'] },
  { key: 'revenue', label: 'Revenue', modules: ['finance'] },
  { key: 'expenses', label: 'Expenses', modules: ['finance'] },
  { key: 'bills', label: 'Bills', modules: ['billing'] },
  { key: 'payments', label: 'Payments', modules: ['billing'] },
  { key: 'staff', label: 'Users and staff', modules: ['access_control'] },
]

export function reportLinkForTemplate(link: KernelBridgeLicenseLink | null): KernelBridgeLicenseLink | null {
  return link?.status === 'approved'
    && ['active', 'trial', 'grace'].includes(link.license_status ?? '')
    && link.product_code?.toUpperCase() === 'MEDISPHERE'
    && link.verified_at
    ? link : null
}

export function reportCategoriesForLink(link: KernelBridgeLicenseLink): ReportCategory[] {
  const grants = new Map((link.entitlements ?? []).map((grant) => [grant.key, grant.enabled]))
  const enabled = (module: string) => grants.get(`medisphere.module.${module}`) ?? grants.get(`mediflow.module.${module}`) ?? grants.get(module) ?? false
  return categories.filter((category) => category.modules.some(enabled))
}

export function searchReportCategories(categories: ReportCategory[], search: string): ReportCategory[] {
  const query = search.trim().toLowerCase()
  return categories.filter((category) => category.label.toLowerCase().includes(query))
}
