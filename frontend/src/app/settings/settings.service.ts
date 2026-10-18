import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';
import { Branding, Organisation } from '../core/models/session.models';

export interface ModuleState {
  module_key: string;
  name: string;
  description: string;
  is_core: boolean;
  dependencies: string[];
  dependents: string[];
  status: 'available' | 'planned';
  availability: 'active' | 'disabled' | 'planned';
  icon: string;
  entitled: boolean;
  enabled: boolean;
  plan_override?: boolean;
  enabled_at: string | null;
  configuration: Record<string, unknown>;
}

export interface FeatureState {
  feature_key: string;
  module_key: string;
  name: string;
  description: string;
  enabled: boolean;
  overridden: boolean;
  plan_default: boolean | null;
}

export interface Plan {
  id: string;
  code: string;
  name: string;
  description: string | null;
  price_monthly: number | string;
  price_yearly: number | string;
  currency: string;
  trial_days: number;
  max_users: number | null;
  max_branches: number | null;
  max_storage_mb: number | null;
  max_monthly_transactions: number | null;
  is_public: boolean | number;
  is_active: boolean | number;
  sort_order: number;
  modules: string[];
  features?: Record<string, boolean>;
  tenants_count?: number;
}

export interface SubscriptionSummary {
  tenant_status: string;
  trial_ends_at: string | null;
  subscription: {
    id: string;
    plan_id: string;
    status: string;
    billing_cycle: string;
    starts_at: string;
    trial_ends_at: string | null;
    current_period_end: string | null;
    plan: Plan;
    modules?: string[];
  } | null;
  limits: Record<string, number | null>;
  usage: Record<string, number>;
}

export interface AuditEntry {
  id: string;
  tenant_id: string | null;
  actor_type: string;
  user_id: string | null;
  user_name: string | null;
  action: string;
  entity: string | null;
  entity_id: string | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  metadata: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

export interface BookingSettings {
  public_policy: 'instant_confirmation' | 'manual_approval' | 'quotation_required' | 'deposit_required' | 'full_payment_required';
  default_hold_minutes: number;
  customer_cancellation?: 'before_confirmation' | 'never';
}

export interface MarketplaceProfile {
  marketplace_enabled: boolean; public_profile_enabled: boolean; headline: string | null; description: string | null;
  cover_image_url: string | null; business_types: string[]; is_featured: boolean; is_promoted: boolean; review_moderation?: boolean;
}

@Injectable({ providedIn: 'root' })
export class SettingsService {
  private readonly api = inject(ApiService);

  organisation(): Observable<Organisation> {
    return this.api.get<Organisation>('organisation');
  }

  updateOrganisation(input: Partial<Organisation>): Observable<Organisation> {
    return this.api.put<Organisation>('organisation', input);
  }

  updateBranding(input: Branding): Observable<Organisation> {
    return this.api.put<Organisation>('organisation/branding', input);
  }

  uploadLogo(file: File): Observable<Organisation> {
    const form = new FormData();
    form.append('logo', file);
    return this.api.upload<Organisation>('organisation/logo', form);
  }

  uploadHero(file: File): Observable<Organisation> {
    const form = new FormData();
    form.append('hero', file);
    return this.api.upload<Organisation>('organisation/hero', form);
  }

  removeHero(): Observable<Organisation> {
    return this.api.delete<Organisation>('organisation/hero');
  }

  modules(): Observable<ModuleState[]> {
    return this.api.get<ModuleState[]>('modules');
  }

  enableModule(key: string, withDependencies = false): Observable<{ enabled: string[] }> {
    return this.api.post(`modules/${key}/enable`, { with_dependencies: withDependencies });
  }

  disableModule(key: string, cascade = false): Observable<{ disabled: string[] }> {
    return this.api.post(`modules/${key}/disable`, { cascade });
  }

  features(): Observable<FeatureState[]> {
    return this.api.get<FeatureState[]>('features');
  }

  setFeature(key: string, enabled: boolean): Observable<FeatureState[]> {
    return this.api.put<FeatureState[]>(`features/${key}`, { enabled });
  }

  bookingSettings(): Observable<BookingSettings> {
    return this.api.get<BookingSettings>('booking-settings');
  }

  updateBookingSettings(input: BookingSettings): Observable<BookingSettings> {
    return this.api.put<BookingSettings>('booking-settings', input);
  }

  marketplaceProfile(): Observable<MarketplaceProfile> { return this.api.get<MarketplaceProfile>('marketplace/profile'); }
  updateMarketplaceProfile(input: Partial<MarketplaceProfile>): Observable<MarketplaceProfile> { return this.api.put<MarketplaceProfile>('marketplace/profile', input); }

  subscription(): Observable<SubscriptionSummary> {
    return this.api.get<SubscriptionSummary>('subscription');
  }

  plans(): Observable<Plan[]> {
    return this.api.get<Plan[]>('subscription/plans');
  }

  auditLogs(query: ListQuery): Observable<Page<AuditEntry>> {
    return this.api.page<AuditEntry>('audit-logs', query);
  }
}
