import { HttpErrorResponse, HttpInterceptorFn, HttpRequest } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, switchMap, throwError } from 'rxjs';
import { AuthService } from '../auth/auth.service';
import { environment } from '../../../environments/environment';

const PUBLIC_ENDPOINTS = ['auth/login', 'auth/register', 'auth/refresh', 'auth/platform/login'];

function withToken(req: HttpRequest<unknown>, token: string | null): HttpRequest<unknown> {
  return token ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;
}

/**
 * Adds the bearer token to API calls and transparently refreshes an expired
 * access token once, then retries the original request.
 */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  // Customer-portal calls carry their own customer token and never use staff refresh.
  if (!req.url.startsWith(environment.apiUrl) || req.headers.has('Authorization') || req.url.startsWith(`${environment.apiUrl}/portal/`)) {
    return next(req);
  }
  const auth = inject(AuthService);
  const isPublic = PUBLIC_ENDPOINTS.some((p) => req.url.endsWith(p));
  const request = isPublic ? req : withToken(req, auth.accessToken());

  return next(request).pipe(
    catchError((error: unknown) => {
      const expired = error instanceof HttpErrorResponse && error.status === 401 && error.error?.code === 'TOKEN_EXPIRED';
      if (!expired || isPublic) {
        return throwError(() => error);
      }
      return auth.refresh().pipe(
        catchError((refreshError) => {
          auth.expire();
          return throwError(() => refreshError);
        }),
        switchMap((token) => next(withToken(req, token))),
      );
    }),
  );
};
