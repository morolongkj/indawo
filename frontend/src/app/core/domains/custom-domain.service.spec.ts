import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { environment } from '../../../environments/environment';
import { CustomDomainService } from './custom-domain.service';

describe('CustomDomainService', () => {
  let service: CustomDomainService;
  let backend: HttpTestingController;

  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(CustomDomainService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('skips the lookup on platform hosts', async () => {
    await service.init('localhost');
    expect(service.tenant()).toBeNull();
  });

  it('resolves a custom domain and caches it for the visit', async () => {
    const pending = service.init('Bookings.MyLodge.co.ls');
    const request = backend.expectOne((r) => r.url === `${environment.apiUrl}/public/domains/resolve`);
    expect(request.request.params.get('host')).toBe('bookings.mylodge.co.ls');
    request.flush({ success: true, message: '', data: { slug: 'my-lodge', name: 'My Lodge', domain: 'bookings.mylodge.co.ls' }, errors: [] });
    await pending;
    expect(service.tenant()?.slug).toBe('my-lodge');

    const again = TestBed.runInInjectionContext(() => new CustomDomainService());
    await again.init('bookings.mylodge.co.ls');
    expect(again.tenant()?.slug).toBe('my-lodge');
  });

  it('falls back to the marketplace when the domain is unknown', async () => {
    const pending = service.init('unknown.example.com');
    backend.expectOne(() => true).flush({ success: false, message: 'Unknown domain.', data: null, errors: [] }, { status: 404, statusText: 'Not Found' });
    await pending;
    expect(service.tenant()).toBeNull();
  });
});
