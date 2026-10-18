import { HttpErrorResponse, HttpInterceptorFn, HttpRequest } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, of, switchMap, throwError } from 'rxjs';
import { AuthService, isSessionRejected } from '../auth/auth.service';
import { environment } from '../../../environments/environment';

const PUBLIC_ENDPOINTS = ['auth/login', 'auth/register', 'auth/refresh', 'auth/platform/login'];

function withToken(req: HttpRequest<unknown>, token: string | null): HttpRequest<unknown> {
  return token ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;
}

/**
 * Adds the bearer token to API calls, refreshes it shortly before it expires,
 * and on an expired-token 401 refreshes once and retries the original request.
 */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  // Customer-portal calls carry their own customer token and never use staff refresh.
  if (!req.url.startsWith(environment.apiUrl) || req.headers.has('Authorization') || req.url.startsWith(`${environment.apiUrl}/portal/`)) {
    return next(req);
  }
  const auth = inject(AuthService);
  const isPublic = PUBLIC_ENDPOINTS.some((p) => req.url.endsWith(p));
  if (isPublic) {
    return next(req);
  }

  let sent: string | null = null;
  const send = (token: string | null) => {
    sent = token;
    return next(withToken(req, token));
  };
  const refreshed = (stale: string | null) =>
    auth.refresh(stale).pipe(
      catchError((refreshError: unknown) => {
        // Only a definitive rejection ends the session; network blips and 5xx keep it.
        if (isSessionRejected(refreshError)) {
          auth.expire();
        }
        return throwError(() => refreshError);
      }),
    );

  // Refresh ahead of expiry so active users never hit an expired token.
  const token = auth.accessToken();
  const first$ = token && auth.accessTokenExpiring()
    ? refreshed(token).pipe(
        catchError((e: unknown) => (isSessionRejected(e) ? throwError(() => e) : of(token))),
        switchMap(send),
      )
    : send(token);

  return first$.pipe(
    catchError((error: unknown) => {
      if (!(error instanceof HttpErrorResponse) || error.status !== 401) {
        return throwError(() => error);
      }
      if (error.error?.code === 'TOKEN_EXPIRED') {
        return refreshed(sent).pipe(switchMap(send));
      }
      // Signed out in another tab: follow it to the login screen.
      if (!auth.accessToken() && auth.hasSessionState()) {
        auth.expire();
      }
      return throwError(() => error);
    }),
  );
};
