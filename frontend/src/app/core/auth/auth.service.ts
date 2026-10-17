import { Injectable, inject } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, catchError, finalize, firstValueFrom, map, of, shareReplay, switchMap, tap, throwError } from 'rxjs';
import { ApiService } from '../services/api.service';
import { TokenPair } from '../models/api.models';
import { PlatformSession, TenantSession } from '../models/session.models';
import { SessionKind, TokenStorageService } from './token-storage.service';
import { SessionService } from './session.service';

export interface LoginRequest {
  email: string;
  password: string;
  organisation?: string;
}

export interface RegisterRequest {
  organisation_name: string;
  slug?: string;
  name: string;
  email: string;
  password: string;
  phone?: string;
  country?: string;
}

/**
 * Sign-in / sign-out / token refresh for tenant users and platform admins.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly api = inject(ApiService);
  private readonly tokens = inject(TokenStorageService);
  private readonly session = inject(SessionService);
  private readonly router = inject(Router);

  private refreshInFlight: Observable<string> | null = null;

  login(request: LoginRequest): Observable<TenantSession> {
    return this.api.post<TokenPair>('auth/login', request).pipe(
      tap((pair) => this.tokens.save('tenant', pair)),
      switchMap(() => this.loadTenantSession()),
    );
  }

  register(request: RegisterRequest): Observable<TenantSession> {
    return this.api.post<TokenPair>('auth/register', request).pipe(
      tap((pair) => this.tokens.save('tenant', pair)),
      switchMap(() => this.loadTenantSession()),
    );
  }

  platformLogin(email: string, password: string): Observable<PlatformSession> {
    return this.api.post<TokenPair>('auth/platform/login', { email, password }).pipe(
      tap((pair) => this.tokens.save('platform', pair)),
      switchMap(() => this.loadPlatformSession()),
    );
  }

  loadTenantSession(): Observable<TenantSession> {
    return this.api.get<TenantSession>('auth/me').pipe(tap((s) => this.session.setTenant(s)));
  }

  loadPlatformSession(): Observable<PlatformSession> {
    return this.api.get<PlatformSession>('auth/platform/me').pipe(tap((s) => this.session.setPlatform(s)));
  }

  /** Called once at startup: restore the session if tokens exist. */
  restore(): Promise<void> {
    const stored = this.tokens.read();
    if (!stored) {
      return Promise.resolve();
    }
    const load$: Observable<unknown> = stored.kind === 'platform' ? this.loadPlatformSession() : this.loadTenantSession();

    return firstValueFrom(
      load$.pipe(
        map((): void => undefined),
        catchError(() => {
          this.tokens.clear();
          this.session.clear();
          return of(undefined);
        }),
      ),
    );
  }

  accessToken(): string | null {
    return this.tokens.read()?.accessToken ?? null;
  }

  sessionKind(): SessionKind | null {
    return this.tokens.read()?.kind ?? null;
  }

  /**
   * Exchanges the refresh token for a new pair. Concurrent callers share one
   * request so the rotating refresh token is never used twice.
   */
  refresh(): Observable<string> {
    if (this.refreshInFlight) {
      return this.refreshInFlight;
    }
    const stored = this.tokens.read();
    if (!stored) {
      return throwError(() => new Error('No session'));
    }

    this.refreshInFlight = this.api.post<TokenPair>('auth/refresh', { refresh_token: stored.refreshToken }).pipe(
      tap((pair) => this.tokens.save(stored.kind, pair)),
      map((pair) => pair.access_token),
      finalize(() => (this.refreshInFlight = null)),
      shareReplay(1),
    );

    return this.refreshInFlight;
  }

  logout(redirect = true): void {
    const stored = this.tokens.read();
    const kind = stored?.kind ?? 'tenant';
    if (stored) {
      this.api.post('auth/logout', { refresh_token: stored.refreshToken }).subscribe({ error: () => undefined });
    }
    this.tokens.clear();
    this.session.clear();
    if (redirect) {
      void this.router.navigateByUrl(kind === 'platform' ? '/platform/login' : '/login');
    }
  }

  /** Session ended server-side (refresh failed): clear without calling the API. */
  expire(): void {
    const kind = this.tokens.read()?.kind ?? 'tenant';
    this.tokens.clear();
    this.session.clear();
    void this.router.navigateByUrl(kind === 'platform' ? '/platform/login' : '/login');
  }
}
