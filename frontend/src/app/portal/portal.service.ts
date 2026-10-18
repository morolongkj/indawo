import { HttpClient, HttpHeaders, HttpParams } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, catchError, map, throwError } from 'rxjs';
import { ApiEnvelope, ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';

export interface PortalProfile {
  customer: { id: string; customer_number: string; display_name: string; email: string | null; phone: string | null };
  organisation: { name: string; slug: string; currency: string; email: string | null; phone: string | null };
  scope: { type: string; id: string } | null;
  sections: string[];
}

/**
 * Customer portal client. The customer session token lives in
 * sessionStorage (per organisation slug, cleared with the tab) and is sent
 * explicitly — never mixed with staff sessions.
 */
@Injectable({ providedIn: 'root' })
export class PortalService {
  private readonly http = inject(HttpClient);
  private readonly api = inject(ApiService);
  readonly profile = signal<PortalProfile | null>(null);
  private slug = '';

  token(): string | null {
    try { return sessionStorage.getItem(`indawo.portal.${this.slug}`); } catch { return null; }
  }

  use(slug: string): void { this.slug = slug; }

  requestLink(email: string): Observable<unknown> { return this.api.post(`public/${this.slug}/portal/request-link`, { email }); }

  exchange(token: string): Observable<{ access_token: string; scope: string | null }> {
    return this.api.post<{ access_token: string; scope: string | null }>(`public/${this.slug}/portal/session`, { token }).pipe(map((session) => this.store(session)));
  }

  /** Sign-in options for this organisation (Google client ID when offered). */
  options(): Observable<{ google_client_id: string | null }> { return this.api.get(`public/${this.slug}/portal/options`); }

  /** Exchanges a Google ID token for a portal session; signs up new customers. */
  google(credential: string): Observable<{ access_token: string; scope: string | null; created: boolean }> {
    return this.api.post<{ access_token: string; scope: string | null; created: boolean }>(`public/${this.slug}/portal/google`, { credential }).pipe(map((session) => this.store(session)));
  }

  private store<T extends { access_token: string }>(session: T): T {
    try { sessionStorage.setItem(`indawo.portal.${this.slug}`, session.access_token); } catch { /* storage unavailable */ }
    return session;
  }

  signOut(): void { try { sessionStorage.removeItem(`indawo.portal.${this.slug}`); } catch { /* ignore */ } this.profile.set(null); }

  me(): Observable<PortalProfile> { return this.get<PortalProfile>('me').pipe(map((p) => { this.profile.set(p); return p; })); }

  get<T>(path: string, query?: ListQuery): Observable<T> {
    return this.http.get<ApiEnvelope<T>>(this.api.url(`portal/${path}`), { headers: this.headers(), params: this.params(query) }).pipe(map((r) => r.data), catchError((e) => throwError(() => ApiService.toApiError(e))));
  }

  page<T>(path: string, query?: ListQuery): Observable<Page<T>> {
    return this.http.get<ApiEnvelope<T[]>>(this.api.url(`portal/${path}`), { headers: this.headers(), params: this.params(query) }).pipe(
      map((r) => ({ items: r.data, pagination: r.meta?.pagination ?? { page: 1, per_page: r.data.length, total: r.data.length, last_page: 1 } })),
      catchError((e) => throwError(() => ApiService.toApiError(e))),
    );
  }

  post<T>(path: string, body: unknown = {}): Observable<T> {
    return this.http.post<ApiEnvelope<T>>(this.api.url(`portal/${path}`), body, { headers: this.headers() }).pipe(map((r) => r.data), catchError((e) => throwError(() => ApiService.toApiError(e))));
  }

  put<T>(path: string, body: unknown = {}): Observable<T> {
    return this.http.put<ApiEnvelope<T>>(this.api.url(`portal/${path}`), body, { headers: this.headers() }).pipe(map((r) => r.data), catchError((e) => throwError(() => ApiService.toApiError(e))));
  }

  download(path: string, filename: string): Observable<void> {
    return this.http.get(this.api.url(`portal/${path}`), { headers: this.headers(), responseType: 'blob' }).pipe(
      map((blob) => {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url; a.download = filename; a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      }),
      catchError((e) => throwError(() => ApiService.toApiError(e))),
    );
  }

  private headers(): HttpHeaders { return new HttpHeaders({ Authorization: `Bearer ${this.token() ?? ''}` }); }

  private params(query?: ListQuery): HttpParams {
    let params = new HttpParams();
    for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined && v !== null && v !== '') params = params.set(k, String(v));
    return params;
  }
}
