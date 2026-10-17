import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { environment } from '../../environments/environment';
import { AccommodationService } from './accommodation.service';

describe('AccommodationService', () => {
  let service: AccommodationService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(AccommodationService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('sends property dates and guest counts to availability search', () => {
    service.search({ check_in: '2030-11-20', check_out: '2030-11-23', adults: 2, children: 1, rooms: 1 }).subscribe();
    const request = http.expectOne((req) => req.url === `${environment.apiUrl}/accommodation/search`);
    expect(request.request.method).toBe('GET');
    expect(request.request.params.get('check_in')).toBe('2030-11-20');
    expect(request.request.params.get('check_out')).toBe('2030-11-23');
    expect(request.request.params.get('children')).toBe('1');
    request.flush({ success: true, message: '', data: { check_in: '2030-11-20', check_out: '2030-11-23', nights: 3, adults: 2, children: 1, rooms: 1, items: [] }, errors: [] });
  });

  it('creates one stay with its room requirements', () => {
    const payload = { branch_id: 'branch', customer_id: 'customer', check_in: '2030-11-20', check_out: '2030-11-23', adults: 2, children: 0, rooms: [{ room_type_id: 'type', rate_plan_id: 'plan', quantity: 1, adults: 2, children: 0 }] };
    service.createStay(payload).subscribe();
    const request = http.expectOne(`${environment.apiUrl}/accommodation/stays`);
    expect(request.request.method).toBe('POST');
    expect(request.request.body.rooms.length).toBe(1);
    request.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('uses purpose-built check-in and check-out transitions', () => {
    service.checkIn('stay-1').subscribe();
    http.expectOne(`${environment.apiUrl}/accommodation/stays/stay-1/check-in`).flush({ success: true, message: '', data: {}, errors: [] });
    service.checkOut('stay-1').subscribe();
    http.expectOne(`${environment.apiUrl}/accommodation/stays/stay-1/check-out`).flush({ success: true, message: '', data: {}, errors: [] });
  });
});
