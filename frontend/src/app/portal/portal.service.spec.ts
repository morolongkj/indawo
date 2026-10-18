import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { authInterceptor } from '../core/interceptors/auth.interceptor';
import { AuthService } from '../core/auth/auth.service';
import { ApiService } from '../core/services/api.service';
import { PortalService } from './portal.service';

describe('PortalService', () => {
  let service: PortalService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([authInterceptor])), provideHttpClientTesting(),
        { provide: AuthService, useValue: { accessToken: () => 'STAFF-TOKEN', accessTokenExpiring: () => false, refresh: () => { throw new Error('no refresh'); }, expire: () => undefined } },
      ],
    });
    service = TestBed.inject(PortalService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
    service.use('demo-lodge');
  });

  afterEach(() => backend.verify());

  it('exchanges a link token and then sends only the customer token to portal endpoints', () => {
    service.exchange('link-token-abcdefghijklmnopqrstuvwxyz').subscribe();
    const exchange = backend.expectOne(api.url('public/demo-lodge/portal/session'));
    expect(exchange.request.body).toEqual({ token: 'link-token-abcdefghijklmnopqrstuvwxyz' });
    exchange.flush({ success: true, message: '', data: { access_token: 'CUSTOMER-TOKEN', scope: 'booking:b1' }, errors: [] });

    service.post('quotations/q1/accept').subscribe();
    const accept = backend.expectOne(api.url('portal/quotations/q1/accept'));
    expect(accept.request.headers.get('Authorization')).toBe('Bearer CUSTOMER-TOKEN');
    accept.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('exchanges a Google credential for a customer session', () => {
    service.google('google-id-token').subscribe((session) => expect(session.created).toBe(true));
    const google = backend.expectOne(api.url('public/demo-lodge/portal/google'));
    expect(google.request.body).toEqual({ credential: 'google-id-token' });
    google.flush({ success: true, message: '', data: { access_token: 'GOOGLE-SESSION', scope: null, created: true }, errors: [] });
    expect(service.token()).toBe('GOOGLE-SESSION');
  });

  it('keeps sessions per organisation and forgets them on sign-out', () => {
    sessionStorage.setItem('indawo.portal.demo-lodge', 'TOKEN-A');
    expect(service.token()).toBe('TOKEN-A');
    service.use('other-org');
    expect(service.token()).toBeNull();
    service.use('demo-lodge');
    service.signOut();
    expect(service.token()).toBeNull();
  });
});
