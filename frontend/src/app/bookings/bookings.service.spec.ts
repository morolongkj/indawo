import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { BookingsService } from './bookings.service';

describe('BookingsService', () => {
  let service: BookingsService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(BookingsService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('sends only booking inputs and item windows when creating a draft', () => {
    service.create({ customer_id: 'c1', title: 'Conference', items: [{ resource_id: 'r1', start: '2026-11-20 09:00', end: '2026-11-20 17:00', quantity: 1 }] }).subscribe();
    const request = backend.expectOne(api.url('bookings'));
    expect(request.request.method).toBe('POST');
    expect(request.request.body).not.toHaveProperty('total');
    expect(request.request.body.items[0]).not.toHaveProperty('unit_price');
    request.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('uses dedicated workflow endpoints', () => {
    service.submit('b1').subscribe();
    const submit = backend.expectOne(api.url('bookings/b1/submit'));
    expect(submit.request.method).toBe('POST');
    submit.flush({ success: true, message: '', data: {}, errors: [] });

    service.confirm('b1').subscribe();
    const confirm = backend.expectOne(api.url('bookings/b1/confirm'));
    expect(confirm.request.method).toBe('POST');
    confirm.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('passes list filters without empty values', () => {
    service.list({ status: 'confirmed', branch_id: '', page: 2 }).subscribe();
    const request = backend.expectOne((req) => req.url === api.url('bookings'));
    expect(request.request.params.get('status')).toBe('confirmed');
    expect(request.request.params.get('page')).toBe('2');
    expect(request.request.params.has('branch_id')).toBe(false);
    request.flush({ success: true, message: '', data: [], errors: [], meta: { pagination: { page: 2, per_page: 25, total: 0, last_page: 1 } } });
  });
});
