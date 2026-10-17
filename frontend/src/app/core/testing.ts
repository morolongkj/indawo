import { TenantSession } from './models/session.models';

/** Minimal tenant session fixture for specs. */
export function tenantSession(overrides: Partial<TenantSession> = {}): TenantSession {
  return {
    type: 'tenant',
    user: {
      id: 'u1', tenant_id: 't1', name: 'Lerato Mokoena', email: 'lerato@test', phone: null, job_title: null,
      status: 'active', all_branches: true, last_login_at: null,
    },
    organisation: {
      id: 't1', name: 'Demo Lodge', legal_name: null, slug: 'demo-lodge', email: null, phone: null, website: null,
      country: 'LS', currency: 'LSL', timezone: 'Africa/Maseru', locale: 'en', address: {}, tax_number: null,
      registration_number: null, logo_url: null, branding: {}, status: 'active', trial_ends_at: null, public_url: '/demo-lodge',
    },
    subscription: null,
    modules: ['core', 'organisations', 'branches', 'users'],
    permissions: ['dashboard.view', 'branch.view'],
    features: ['custom_branding'],
    branches: [],
    navigation: [],
    settings: [],
    ...overrides,
  };
}
