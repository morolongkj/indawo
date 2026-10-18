import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, firstValueFrom, map, of, timeout } from 'rxjs';
import { environment } from '../../../environments/environment';
import { ApiEnvelope } from '../models/api.models';

export interface DomainTenant { slug: string; name: string; domain: string; }

const CACHE_KEY = 'indawo.customDomain';

/**
 * When the app is opened on an organisation's verified custom domain
 * (bookings.mylodge.co.ls), resolves which organisation it belongs to so the
 * marketplace home sends visitors straight to that organisation's pages.
 */
@Injectable({ providedIn: 'root' })
export class CustomDomainService {
  private readonly http = inject(HttpClient);
  readonly tenant = signal<DomainTenant | null>(null);

  /** App initializer: never blocks boot for more than a few seconds and never fails it. */
  async init(host: string = location.hostname): Promise<void> {
    host = host.toLowerCase();
    if (environment.platformHosts.includes(host)) return;
    const cached = this.readCache(host);
    if (cached !== undefined) { this.tenant.set(cached); return; }
    const tenant = await firstValueFrom(
      this.http.get<ApiEnvelope<DomainTenant>>(`${environment.apiUrl}/public/domains/resolve`, { params: { host } }).pipe(
        timeout(4000), map((res) => res.data), catchError(() => of(null)),
      ),
    );
    this.tenant.set(tenant);
    try { sessionStorage.setItem(CACHE_KEY, JSON.stringify({ host, tenant })); } catch { /* storage unavailable */ }
  }

  private readCache(host: string): DomainTenant | null | undefined {
    try {
      const raw = sessionStorage.getItem(CACHE_KEY);
      const parsed = raw ? JSON.parse(raw) as { host: string; tenant: DomainTenant | null } : null;
      return parsed?.host === host ? parsed.tenant : undefined;
    } catch { return undefined; }
  }
}

/** Route guard for the marketplace pages: on a custom domain, show that organisation instead. */
export const customDomainHomeGuard = () => {
  const tenant = inject(CustomDomainService).tenant();
  return tenant ? inject(Router).createUrlTree(['/', tenant.slug]) : true;
};
