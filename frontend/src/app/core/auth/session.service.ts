import { Injectable, computed, signal } from '@angular/core';
import { PlatformSession, TenantSession } from '../models/session.models';

/**
 * Signal store for the signed-in session. Everything the UI needs to be
 * module- and permission-aware comes from the backend /auth/me payload.
 */
@Injectable({ providedIn: 'root' })
export class SessionService {
  private readonly tenantState = signal<TenantSession | null>(null);
  private readonly platformState = signal<PlatformSession | null>(null);

  readonly tenant = this.tenantState.asReadonly();
  readonly platform = this.platformState.asReadonly();

  readonly isTenantUser = computed(() => this.tenantState() !== null);
  readonly isPlatformAdmin = computed(() => this.platformState() !== null);
  readonly user = computed(() => this.tenantState()?.user ?? this.platformState()?.user ?? null);
  readonly organisation = computed(() => this.tenantState()?.organisation ?? null);
  readonly navigation = computed(() => this.tenantState()?.navigation ?? []);
  readonly settingsNavigation = computed(() => this.tenantState()?.settings ?? []);

  private readonly moduleSet = computed(() => new Set(this.tenantState()?.modules ?? []));
  private readonly permissionSet = computed(() => new Set(this.tenantState()?.permissions ?? []));
  private readonly featureSet = computed(() => new Set(this.tenantState()?.features ?? []));

  setTenant(session: TenantSession): void {
    this.platformState.set(null);
    this.tenantState.set(session);
  }

  setPlatform(session: PlatformSession): void {
    this.tenantState.set(null);
    this.platformState.set(session);
  }

  clear(): void {
    this.tenantState.set(null);
    this.platformState.set(null);
  }

  hasModule(key: string): boolean {
    return this.moduleSet().has(key);
  }

  hasPermission(permission: string): boolean {
    return this.permissionSet().has(permission);
  }

  hasFeature(key: string): boolean {
    return this.featureSet().has(key);
  }
}
