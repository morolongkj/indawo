import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { PublicBookingService } from './public-booking.service';
import { environment } from '../../environments/environment';

describe('PublicBookingService', () => {
  let service: PublicBookingService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(PublicBookingService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('loads the tenant-resolved public storefront', () => {
    service.profile('demo-lodge').subscribe();
    http
      .expectOne(`${environment.apiUrl}/public/demo-lodge/profile`)
      .flush({ success: true, message: '', data: {}, errors: [] });
    service.resources('demo-lodge').subscribe();
    http
      .expectOne(`${environment.apiUrl}/public/demo-lodge/resources`)
      .flush({ success: true, message: '', data: [], errors: [] });
    service.options('demo-lodge').subscribe();
    http
      .expectOne(`${environment.apiUrl}/public/demo-lodge/booking-options`)
      .flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('checks availability, quotes, and submits without authentication', () => {
    const selection = {
      resource_id: 'resource-id',
      start: '2026-11-01 10:00:00',
      end: '2026-11-01 12:00:00',
      quantity: 1,
    };
    service.availability('demo-lodge', selection).subscribe();
    const availability = http.expectOne(`${environment.apiUrl}/public/demo-lodge/availability`);
    expect(availability.request.method).toBe('POST');
    expect(availability.request.body).toEqual(selection);
    availability.flush({ success: true, message: '', data: {}, errors: [] });

    service.quote('demo-lodge', selection).subscribe();
    const quote = http.expectOne(`${environment.apiUrl}/public/demo-lodge/pricing/quote`);
    expect(quote.request.method).toBe('POST');
    quote.flush({ success: true, message: '', data: {}, errors: [] });

    service.request('demo-lodge', { customer: {}, items: [selection] }).subscribe();
    const request = http.expectOne(`${environment.apiUrl}/public/demo-lodge/bookings`);
    expect(request.request.method).toBe('POST');
    request.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('uses accommodation-specific search, quote and booking endpoints for stays', () => {
    service
      .staySearch('demo-lodge', {
        check_in: '2030-11-20',
        check_out: '2030-11-23',
        adults: 2,
        children: 1,
        rooms: 1,
      })
      .subscribe();
    expect(
      http
        .expectOne(
          (request) => request.url === `${environment.apiUrl}/public/demo-lodge/stays/search`,
        )
        .request.params.get('rooms'),
    ).toBe('1');
    service.stayExtras('demo-lodge').subscribe();
    http
      .expectOne(`${environment.apiUrl}/public/demo-lodge/stays/extras`)
      .flush({ success: true, message: '', data: [], errors: [] });
    service.stayQuote('demo-lodge', { room_type_id: 'type', rate_plan_id: 'plan' }).subscribe();
    expect(
      http.expectOne(`${environment.apiUrl}/public/demo-lodge/stays/quote`).request.method,
    ).toBe('POST');
    service
      .stayBook('demo-lodge', {
        branch_id: 'branch',
        check_in: '2030-11-20',
        check_out: '2030-11-23',
        adults: 2,
        children: 1,
        rooms: [
          { room_type_id: 'type', rate_plan_id: 'plan', quantity: 1, adults: 2, children: 1 },
        ],
        extras: [],
        special_requests: '',
        customer: { name: 'Guest', email: 'guest@example.test', phone: '+26650000000' },
      })
      .subscribe();
    expect(
      http.expectOne(`${environment.apiUrl}/public/demo-lodge/stays/book`).request.method,
    ).toBe('POST');
  });
});
