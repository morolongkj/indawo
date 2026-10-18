import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { environment } from '../../environments/environment';
import { ResourcesService } from './resources.service';

describe('ResourcesService advanced management', () => {
  let service: ResourcesService;
  let http: HttpTestingController;
  const base = environment.apiUrl;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(ResourcesService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('manages resource images', () => {
    service.uploadImage('r1', new File(['image'], 'room.webp', { type: 'image/webp' })).subscribe();
    const upload = http.expectOne(`${base}/resources/r1/images`);
    expect(upload.request.method).toBe('POST'); expect(upload.request.body instanceof FormData).toBe(true);
    upload.flush({ success: true, message: '', data: {}, errors: [] });

    service.removeImage('r1', 2).subscribe();
    const remove = http.expectOne(`${base}/resources/r1/images/2`);
    expect(remove.request.method).toBe('DELETE'); remove.flush({ success: true, message: '', data: {}, errors: [] });

    service.reorderImages('r1', [2, 0, 1]).subscribe();
    const reorder = http.expectOne(`${base}/resources/r1/images/order`);
    expect(reorder.request.method).toBe('PUT'); expect(reorder.request.body).toEqual({ order: [2, 0, 1] });
    reorder.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('manages price rules', () => {
    service.priceRules('r1').subscribe();
    http.expectOne(`${base}/resources/r1/price-rules`).flush({ success: true, message: '', data: [], errors: [] });
    service.createPriceRule('r1', { name: 'Weekend', rule_type: 'percentage', value: 20 }).subscribe();
    const create = http.expectOne(`${base}/resources/r1/price-rules`); expect(create.request.method).toBe('POST');
    create.flush({ success: true, message: '', data: {}, errors: [] });
    service.updatePriceRule('p1', { is_active: false }).subscribe();
    const update = http.expectOne(`${base}/resource-price-rules/p1`); expect(update.request.method).toBe('PUT');
    update.flush({ success: true, message: '', data: {}, errors: [] });
    service.deletePriceRule('p1').subscribe();
    const remove = http.expectOne(`${base}/resource-price-rules/p1`); expect(remove.request.method).toBe('DELETE');
    remove.flush({ success: true, message: '', data: null, errors: [] });
  });

  it('manages closures and checks availability', () => {
    service.closures({ resource_id: 'r1' }).subscribe();
    http.expectOne(`${base}/resource-closures?resource_id=r1`).flush({ success: true, message: '', data: [], errors: [] });
    service.createClosure({ resource_id: 'r1', title: 'Repair' }).subscribe();
    const create = http.expectOne(`${base}/resource-closures`); expect(create.request.method).toBe('POST');
    create.flush({ success: true, message: '', data: {}, errors: [] });
    service.updateClosure('c1', { title: 'Extended repair' }).subscribe();
    const update = http.expectOne(`${base}/resource-closures/c1`); expect(update.request.method).toBe('PUT');
    update.flush({ success: true, message: '', data: {}, errors: [] });
    service.deleteClosure('c1').subscribe();
    const remove = http.expectOne(`${base}/resource-closures/c1`); expect(remove.request.method).toBe('DELETE');
    remove.flush({ success: true, message: '', data: null, errors: [] });
    service.check('r1', '2026-11-01 10:00:00', '2026-11-01 12:00:00', 1).subscribe();
    const check = http.expectOne(`${base}/availability/check`); expect(check.request.body.resource_id).toBe('r1');
    check.flush({ success: true, message: '', data: {}, errors: [] });
    service.quote('r1', '2026-11-01 10:00:00', '2026-11-01 12:00:00', 1).subscribe();
    const quote = http.expectOne(`${base}/pricing/quote`); expect(quote.request.method).toBe('POST');
    quote.flush({ success: true, message: '', data: {}, errors: [] });
  });
});
