import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, catchError, map, throwError } from 'rxjs';
import { environment } from '../../../environments/environment';
import { ApiEnvelope, ApiError, ListQuery, Page } from '../models/api.models';

/**
 * Thin HTTP client for the Indawo API: unwraps the standard envelope and
 * converts failures into ApiError. Feature services build on this.
 */
@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly http = inject(HttpClient);
  readonly baseUrl = environment.apiUrl;

  get<T>(path: string, query?: ListQuery): Observable<T> {
    return this.unwrap(this.http.get<ApiEnvelope<T>>(this.url(path), { params: this.params(query) }));
  }

  page<T>(path: string, query?: ListQuery): Observable<Page<T>> {
    return this.http.get<ApiEnvelope<T[]>>(this.url(path), { params: this.params(query) }).pipe(
      map((res) => ({
        items: res.data,
        pagination: res.meta?.pagination ?? { page: 1, per_page: res.data.length, total: res.data.length, last_page: 1 },
      })),
      catchError((err) => this.fail(err)),
    );
  }

  post<T>(path: string, body: unknown = {}): Observable<T> {
    return this.unwrap(this.http.post<ApiEnvelope<T>>(this.url(path), body));
  }

  put<T>(path: string, body: unknown = {}): Observable<T> {
    return this.unwrap(this.http.put<ApiEnvelope<T>>(this.url(path), body));
  }

  delete<T = null>(path: string): Observable<T> {
    return this.unwrap(this.http.delete<ApiEnvelope<T>>(this.url(path)));
  }

  upload<T>(path: string, form: FormData): Observable<T> {
    return this.unwrap(this.http.post<ApiEnvelope<T>>(this.url(path), form));
  }

  /** Fetches an authenticated file (PDF/CSV/proof) and hands it to the browser as a download. */
  download(path: string, filename: string, query?: ListQuery): Observable<void> {
    return this.http.get(this.url(path), { params: this.params(query), responseType: 'blob' }).pipe(
      map((blob) => {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      }),
      catchError((err) => this.fail(err)),
    );
  }

  url(path: string): string {
    return `${this.baseUrl}/${path.replace(/^\//, '')}`;
  }

  private unwrap<T>(source: Observable<ApiEnvelope<T>>): Observable<T> {
    return source.pipe(
      map((res) => res.data),
      catchError((err) => this.fail(err)),
    );
  }

  private fail(err: unknown): Observable<never> {
    return throwError(() => ApiService.toApiError(err));
  }

  static toApiError(err: unknown): ApiError {
    if (err instanceof ApiError) {
      return err;
    }
    if (err instanceof HttpErrorResponse) {
      const body = err.error as Partial<ApiEnvelope<unknown>> | null;
      const errors = body?.errors && !Array.isArray(body.errors) ? (body.errors as Record<string, string>) : {};
      if (err.status === 0) {
        return new ApiError('Cannot reach the server. Check your connection.', 0, 'NETWORK_ERROR');
      }
      return new ApiError(body?.message || err.statusText || 'Request failed.', err.status, body?.code ?? `HTTP_${err.status}`, errors);
    }
    return new ApiError('Something went wrong.', 0, 'UNKNOWN');
  }

  private params(query?: ListQuery): HttpParams {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(query ?? {})) {
      if (value !== undefined && value !== null && value !== '') {
        params = params.set(key, String(value));
      }
    }
    return params;
  }
}
