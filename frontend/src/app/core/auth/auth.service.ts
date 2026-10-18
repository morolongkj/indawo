import { Injectable, inject } from '@angular/core';
import { Router } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { Observable, catchError, defer, finalize, firstValueFrom, from, map, of, retry, shareReplay, switchMap, tap, throwError, timer } from 'rxjs';
import { ApiService } from '../services/api.service';
import { ApiError, TokenPair } from '../models/api.models';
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

/** Refresh this long before the access token expires. */
const REFRESH_AHEAD_MS = 60_000;

/** The server rejected the session itself (as opposed to a network or server error). */
export function isSessionRejected(error: unknown): boolean {
  return (error instanceof HttpErrorResponse || error instanceof ApiError) && error.status === 401;
}

/** Serialises token refreshes across tabs where the Web Locks API is available. */
function withRefreshLock<T>(task: () => Observable<T>): Observable<T> {
  const locks = typeof navigator !== 'undefined' ? navigator.locks : undefined;
  return locks ? from(locks.request('indawo.refresh', () => firstValueFrom(task()))) : task();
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
        // Ride out a flaky network or a server restart instead of signing the user out.
        retry({ count: 3, delay: (error) => (isSessionRejected(error) ? throwError(() => error) : timer(1500)) }),
        map((): void => undefined),
        catchError((error) => {
          if (isSessionRejected(error)) {
            this.tokens.clear();
          }
          this.session.clear();
          return of(undefined);
        }),
      ),
    );
  }

  accessToken(): string | null {
    return this.tokens.read()?.accessToken ?? null;
  }

  /** Whether this tab still believes someone is signed in. */
  hasSessionState(): boolean {
    return this.session.isTenantUser() || this.session.isPlatformAdmin();
  }

  sessionKind(): SessionKind | null {
    return this.tokens.read()?.kind ?? null;
  }

  /** True when the access token is missing or about to expire. */
  accessTokenExpiring(withinMs = REFRESH_AHEAD_MS): boolean {
    const stored = this.tokens.read();
    return !!stored && stored.expiresAt - Date.now() < withinMs;
  }

  /**
   * Exchanges the refresh token for a new pair. Concurrent callers in this tab
   * share one request, and tabs take turns through a Web Lock; if another tab
   * already rotated the tokens, its fresh access token is reused instead.
   *
   * @param staleToken the access token that was rejected, if any
   */
  refresh(staleToken?: string | null): Observable<string> {
    if (this.refreshInFlight) {
      return this.refreshInFlight;
    }
    if (!this.tokens.read()) {
      return throwError(() => new Error('No session'));
    }

    this.refreshInFlight = defer(() => withRefreshLock(() => this.exchange(staleToken))).pipe(
      finalize(() => (this.refreshInFlight = null)),
      shareReplay(1),
    );

    return this.refreshInFlight;
  }

  private exchange(staleToken?: string | null): Observable<string> {
    const stored = this.tokens.read();
    if (!stored) {
      return throwError(() => new Error('No session'));
    }
    // Another tab refreshed while we waited: use its token.
    const rotatedElsewhere = staleToken ? stored.accessToken !== staleToken : false;
    if (rotatedElsewhere && stored.expiresAt - Date.now() > REFRESH_AHEAD_MS) {
      return of(stored.accessToken);
    }
    return this.api.post<TokenPair>('auth/refresh', { refresh_token: stored.refreshToken }).pipe(
      tap((pair) => this.tokens.save(stored.kind, pair)),
      map((pair) => pair.access_token),
    );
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
    const kind = this.tokens.read()?.kind ?? (this.session.isPlatformAdmin() ? 'platform' : 'tenant');
    this.tokens.clear();
    this.session.clear();
    void this.router.navigateByUrl(kind === 'platform' ? '/platform/login' : '/login');
  }
}
