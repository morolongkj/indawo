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

  it('creates and cancels recurring series through the series endpoints', () => {
    const input = { customer_id: 'c1', title: 'Weekly class', items: [{ resource_id: 'r1', start: '2026-11-02 09:00', end: '2026-11-02 10:00', quantity: 1 }], recurrence: { frequency: 'weekly' as const, interval: 1, count: 6 }, skip_unavailable: true };
    service.previewSeries(input).subscribe();
    const preview = backend.expectOne(api.url('booking-series/preview'));
    expect(preview.request.body.recurrence).toEqual({ frequency: 'weekly', interval: 1, count: 6 });
    preview.flush({ success: true, message: '', data: {}, errors: [] });

    service.cancelSeries('s1', 'Term ended', '2026-12-01').subscribe();
    const cancel = backend.expectOne(api.url('booking-series/s1/cancel'));
    expect(cancel.request.body).toEqual({ reason: 'Term ended', from: '2026-12-01' });
    cancel.flush({ success: true, message: '', data: {}, errors: [] });
  });
});
