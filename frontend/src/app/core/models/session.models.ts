export interface NavItem {
  key: string;
  label: string;
  icon: string;
  route: string;
  module: string;
  section?: string;
  permission?: string;
  order: number;
}

export interface Organisation {
  id: string;
  name: string;
  legal_name: string | null;
  slug: string;
  email: string | null;
  phone: string | null;
  website: string | null;
  country: string | null;
  currency: string;
  timezone: string;
  locale: string;
  address: { line1?: string; line2?: string; city?: string; region?: string; postal_code?: string; country?: string };
  tax_number: string | null;
  registration_number: string | null;
  logo_url: string | null;
  /** Public page header image: uploaded image, else the banner URL; null = default image. */
  hero_image_url?: string | null;
  branding: Branding;
  status: TenantStatus;
  trial_ends_at: string | null;
  public_url: string;
}

export interface Branding {
  primary_color?: string;
  secondary_color?: string;
  banner_url?: string;
  /** Storage key of the uploaded header image (set by the upload endpoint). */
  hero_image_path?: string;
  tagline?: string;
  about?: string;
  contact_email?: string;
  contact_phone?: string;
  whatsapp?: string;
  facebook?: string;
  instagram?: string;
}

export type TenantStatus = 'trial' | 'active' | 'past_due' | 'suspended' | 'cancelled';

export interface SessionUser {
  id: string;
  tenant_id: string;
  name: string;
  email: string;
  phone: string | null;
  job_title: string | null;
  status: 'active' | 'disabled';
  all_branches: boolean;
  last_login_at: string | null;
}

export interface BranchSummary {
  id: string;
  name: string;
  code: string;
  is_main: boolean;
}

export interface TenantSession {
  type: 'tenant';
  user: SessionUser;
  organisation: Organisation;
  subscription: { status: string; plan_code: string; plan_name: string; trial_ends_at: string | null } | null;
  modules: string[];
  permissions: string[];
  features: string[];
  branches: BranchSummary[];
  navigation: NavItem[];
  settings: NavItem[];
}

export interface PlatformSession {
  type: 'platform';
  user: { id: string; name: string; email: string };
}
