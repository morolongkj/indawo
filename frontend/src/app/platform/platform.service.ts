import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';
import { Organisation } from '../core/models/session.models';
import { AuditEntry, ModuleState, Plan, SubscriptionSummary } from '../settings/settings.service';

export interface PlatformTenantRow extends Organisation {
  created_at: string;
  users_count: number;
  plan: { code: string; name: string } | null;
}

export interface PlatformTenantDetail extends Organisation {
  created_at: string;
  subscription: SubscriptionSummary;
  modules: ModuleState[];
}

export interface PlatformDashboard {
  tenants_total: number;
  tenants_by_status: Record<string, number>;
  users_total: number;
  tenants_by_plan: { name: string; code: string; tenants: number }[];
  trials_ending: { id: string; name: string; slug: string; trial_ends_at: string }[];
  recent_tenants: { id: string; name: string; status: string; created_at: string }[];
  mrr_estimate: { currency: string; amount: number }[];
  marketplace_bookings: number;
  marketplace_bookings_30d: number;
  commission_earned: { status: string; currency: string; amount: number; count: number }[];
  commission_pending: { status: string; currency: string; amount: number; count: number }[];
  active_adverts: number;
  active_promotions: number;
}

export interface Commission {
  id: string; tenant_id: string; tenant_name: string; reference: string; booking_source: string; gross_amount: number; commission_percentage: number;
  commission_amount: number; platform_fee: number; currency: string; status: 'pending' | 'earned' | 'waived' | 'settled' | 'reversed';
  settlement_reference: string | null; created_at: string; settled_at: string | null;
}
export interface Promotion {
  id: string; tenant_id: string; tenant_name: string; title: string | null; promotion_type: string; resource_id: string | null; event_id: string | null;
  starts_at: string | null; ends_at: string | null; priority: number; status: string; price: number; currency: string; billing_reference: string | null; payment_status: string;
}
export interface SubscriptionPayment { id: string; amount: number; currency: string; billing_cycle: string; period_start: string; period_end: string; method: string; reference: string | null; received_at: string; }

export interface PlatformModule {
  module_key: string;
  name: string;
  description: string;
  is_core: boolean;
  dependencies: string[];
  dependents: string[];
  status: 'available' | 'planned';
  availability: 'active' | 'disabled' | 'planned';
  icon: string;
  permissions: string[];
  features: string[];
}

export interface PlatformFeature {
  feature_key: string;
  module_key: string;
  name: string;
  description: string;
}

export interface PlatformAdvert {
  id: string;
  tenant_id: string | null;
  title: string;
  description: string | null;
  image_path: string;
  image_url: string;
  mobile_image_path: string | null;
  mobile_image_url: string | null;
  target_url: string;
  placement: string;
  advert_type: 'banner' | 'card' | 'promoted_tenant';
  advertiser_name: string;
  start_at: string | null;
  end_at: string | null;
  priority: number;
  status: 'draft' | 'scheduled' | 'active' | 'paused' | 'expired';
}

@Injectable({ providedIn: 'root' })
export class PlatformService {
  private readonly api = inject(ApiService);

  dashboard(): Observable<PlatformDashboard> {
    return this.api.get('platform/dashboard');
  }

  tenants(query: ListQuery): Observable<Page<PlatformTenantRow>> {
    return this.api.page('platform/tenants', query);
  }

  tenant(id: string): Observable<PlatformTenantDetail> {
    return this.api.get(`platform/tenants/${id}`);
  }

  createTenant(input: Record<string, unknown>): Observable<PlatformTenantDetail> {
    return this.api.post('platform/tenants', input);
  }

  changeStatus(id: string, status: string, reason?: string): Observable<PlatformTenantDetail> {
    return this.api.post(`platform/tenants/${id}/status`, { status, reason });
  }

  changeSubscription(id: string, input: { plan_id: string; trial_days?: number; billing_cycle?: string }): Observable<PlatformTenantDetail> {
    return this.api.post(`platform/tenants/${id}/subscription`, input);
  }

  updateLimits(id: string, limits: Record<string, number | string>): Observable<PlatformTenantDetail> {
    return this.api.put(`platform/tenants/${id}/limits`, limits);
  }

  enableModule(id: string, key: string, outsidePlan: boolean): Observable<ModuleState[]> {
    return this.api.post(`platform/tenants/${id}/modules/${key}/enable`, { with_dependencies: true, outside_plan: outsidePlan });
  }

  disableModule(id: string, key: string): Observable<ModuleState[]> {
    return this.api.post(`platform/tenants/${id}/modules/${key}/disable`, { cascade: true });
  }

  plans(): Observable<Plan[]> {
    return this.api.get('platform/plans');
  }

  createPlan(input: Partial<Plan>): Observable<Plan> {
    return this.api.post('platform/plans', input);
  }

  updatePlan(id: string, input: Partial<Plan>): Observable<Plan> {
    return this.api.put(`platform/plans/${id}`, input);
  }

  deletePlan(id: string): Observable<null> {
    return this.api.delete(`platform/plans/${id}`);
  }

  modules(): Observable<PlatformModule[]> {
    return this.api.get('platform/modules');
  }

  features(): Observable<PlatformFeature[]> {
    return this.api.get('platform/features');
  }

  setModuleStatus(key: string, status: 'active' | 'disabled'): Observable<unknown> {
    return this.api.put(`platform/modules/${key}`, { status });
  }

  auditLogs(query: ListQuery): Observable<Page<AuditEntry>> {
    return this.api.page('platform/audit-logs', query);
  }

  adverts(): Observable<PlatformAdvert[]> {
    return this.api.get('platform/adverts');
  }

  createAdvert(input: Record<string, unknown>, image: File): Observable<PlatformAdvert> {
    const form = new FormData();
    Object.entries(input).forEach(([key, value]) => {
      if (value !== null && value !== undefined && value !== '') form.append(key, typeof value === 'object' ? JSON.stringify(value) : String(value));
    });
    form.append('image', image);
    return this.api.upload('platform/adverts', form);
  }

  updateAdvert(id: string, input: Record<string, unknown>): Observable<PlatformAdvert> {
    return this.api.put(`platform/adverts/${id}`, input);
  }

  uploadAdvertImage(id: string, image: File, mobile = false): Observable<PlatformAdvert> {
    const form = new FormData();
    form.append('image', image);
    if (mobile) form.append('mobile', 'true');
    return this.api.upload(`platform/adverts/${id}/image`, form);
  }

  deleteAdvert(id: string): Observable<null> {
    return this.api.delete(`platform/adverts/${id}`);
  }

  commissions(query: ListQuery): Observable<Page<Commission>> { return this.api.page('platform/commissions', query); }
  settleCommissions(ids: string[], reference: string): Observable<{ settled: number }> { return this.api.post('platform/commissions/settle', { ids, reference }); }
  waiveCommission(id: string, note: string): Observable<Commission> { return this.api.post(`platform/commissions/${id}/waive`, { note }); }
  promotions(query: ListQuery = {}): Observable<Promotion[]> { return this.api.get('platform/promotions', query); }
  savePromotion(input: Record<string, unknown>, id?: string): Observable<Promotion> { return id ? this.api.put(`platform/promotions/${id}`, input) : this.api.post('platform/promotions', input); }
  deletePromotion(id: string): Observable<null> { return this.api.delete(`platform/promotions/${id}`); }
  subscriptionPayments(tenantId: string): Observable<SubscriptionPayment[]> { return this.api.get(`platform/tenants/${tenantId}/subscription-payments`); }
  recordSubscriptionPayment(tenantId: string, input: Record<string, unknown>): Observable<{ period_end: string; tenant_status: string }> { return this.api.post(`platform/tenants/${tenantId}/subscription-payments`, input); }

  settings(): Observable<Record<string, unknown>> {
    return this.api.get('platform/settings');
  }

  saveSettings(input: Record<string, unknown>): Observable<Record<string, unknown>> {
    return this.api.put('platform/settings', input);
  }
}
