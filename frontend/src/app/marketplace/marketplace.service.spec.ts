import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { environment } from '../../environments/environment';
import { MarketplaceService } from './marketplace.service';

describe('MarketplaceService', () => {
  let service: MarketplaceService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(MarketplaceService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('loads the aggregated public home payload', () => {
    service.home().subscribe((home) => expect(home.featuredTenants).toEqual([]));
    const request = http.expectOne(`${environment.apiUrl}/public/home`);
    expect(request.request.method).toBe('GET');
    request.flush({ success: true, message: '', data: { featuredTenants: [], featuredResources: [], popularStays: [], upcomingEvents: [], categories: [], locations: [], adverts: {} }, errors: [] });
  });

  it('sends only populated marketplace search filters', () => {
    service.search({ intent: 'venues', location: 'Maseru', guests: 200, category: '', page: 1 }).subscribe();
    const request = http.expectOne((req) => req.url === `${environment.apiUrl}/public/search`);
    expect(request.request.params.get('intent')).toBe('venues');
    expect(request.request.params.get('location')).toBe('Maseru');
    expect(request.request.params.get('guests')).toBe('200');
    expect(request.request.params.has('category')).toBe(false);
    request.flush({ success: true, message: '', data: { items: [], total: 0, page: 1, per_page: 24, intent: 'venues', adverts: {} }, errors: [] });
  });
});
