import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { CateringService, mealLabel } from './catering.service';

describe('CateringService', () => {
  let service: CateringService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(CateringService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('creates a booking-linked order referencing a package (server prices it)', () => {
    service.createOrder({ booking_id: 'b1', items: [{ meal_package_id: 'lunch', service_date: '2026-11-20', service_time: '13:00', quantity: 100 }] }).subscribe();
    const req = backend.expectOne(api.url('catering/orders'));
    expect(req.request.body.items[0]).toEqual({ meal_package_id: 'lunch', service_date: '2026-11-20', service_time: '13:00', quantity: 100 });
    req.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('loads the kitchen schedule with filters and advances meal status', () => {
    service.kitchen({ date: '2026-11-20', meal_type: 'lunch', branch_id: '' }).subscribe();
    const req = backend.expectOne((r) => r.url === api.url('catering/kitchen'));
    expect(req.request.params.get('date')).toBe('2026-11-20');
    expect(req.request.params.get('meal_type')).toBe('lunch');
    expect(req.request.params.has('branch_id')).toBe(false);
    req.flush({ success: true, message: '', data: { date: '2026-11-20', items: [], totals: {} }, errors: [] });

    service.itemStatus('m1', 'served').subscribe();
    const put = backend.expectOne(api.url('catering/kitchen/items/m1'));
    expect(put.request.method).toBe('PUT');
    expect(put.request.body).toEqual({ status: 'served' });
    put.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('labels meal types for display', () => {
    expect(mealLabel('morning_tea')).toBe('Morning tea');
  });
});
