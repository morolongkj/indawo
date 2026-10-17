import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { authInterceptor } from './auth.interceptor';
import { TokenStorageService } from '../auth/token-storage.service';
import { environment } from '../../../environments/environment';

describe('authInterceptor', () => {
  let http: HttpClient;
  let backend: HttpTestingController;
  let tokens: TokenStorageService;
  const api = environment.apiUrl;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [provideRouter([]), provideHttpClient(withInterceptors([authInterceptor])), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpClient);
    backend = TestBed.inject(HttpTestingController);
    tokens = TestBed.inject(TokenStorageService);
    tokens.save('tenant', { access_token: 'access-1', refresh_token: 'refresh-1', expires_in: 900, refresh_expires_in: 1, token_type: 'Bearer' });
  });

  afterEach(() => backend.verify());

  it('adds the bearer token to API requests', () => {
    http.get(`${api}/branches`).subscribe();
    const req = backend.expectOne(`${api}/branches`);
    expect(req.request.headers.get('Authorization')).toBe('Bearer access-1');
    req.flush({ success: true, data: [] });
  });

  it('does not send tokens to other hosts or to login', () => {
    http.get('https://example.com/x').subscribe();
    expect(backend.expectOne('https://example.com/x').request.headers.has('Authorization')).toBe(false);

    http.post(`${api}/auth/login`, {}).subscribe();
    expect(backend.expectOne(`${api}/auth/login`).request.headers.has('Authorization')).toBe(false);
  });

  it('refreshes an expired token once and retries the request', () => {
    let result: unknown;
    http.get(`${api}/branches`).subscribe((r) => (result = r));

    backend.expectOne(`${api}/branches`).flush({ success: false, code: 'TOKEN_EXPIRED' }, { status: 401, statusText: 'Unauthorized' });

    const refresh = backend.expectOne(`${api}/auth/refresh`);
    expect(refresh.request.body).toEqual({ refresh_token: 'refresh-1' });
    refresh.flush({ success: true, data: { access_token: 'access-2', refresh_token: 'refresh-2', expires_in: 900, refresh_expires_in: 1, token_type: 'Bearer' } });

    const retry = backend.expectOne(`${api}/branches`);
    expect(retry.request.headers.get('Authorization')).toBe('Bearer access-2');
    retry.flush({ success: true, data: ['ok'] });

    expect(result).toEqual({ success: true, data: ['ok'] });
    expect(tokens.read()?.refreshToken).toBe('refresh-2');
  });

  it('does not refresh on other 401s (e.g. disabled account)', () => {
    let error: unknown;
    http.get(`${api}/branches`).subscribe({ error: (e) => (error = e) });
    backend.expectOne(`${api}/branches`).flush({ success: false, code: 'ACCOUNT_DISABLED' }, { status: 401, statusText: 'Unauthorized' });
    expect(error).toBeTruthy();
    backend.expectNone(`${api}/auth/refresh`);
  });
});
