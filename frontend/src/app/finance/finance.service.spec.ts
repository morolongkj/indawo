import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { FinanceService, idempotencyKey, previewLine } from './finance.service';

const ok = { success: true, message: '', data: {}, errors: [] };

describe('FinanceService', () => {
  let service: FinanceService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(FinanceService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('records desk payments with an idempotency key and never sends allocation amounts', () => {
    const key = idempotencyKey('desk');
    service.recordPayment({ invoice_id: 'i1', provider: 'cash', amount: 4000, idempotency_key: key }).subscribe();
    const req = backend.expectOne(api.url('payments'));
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({ invoice_id: 'i1', provider: 'cash', amount: 4000, idempotency_key: key });
    expect(key).toMatch(/^desk-[0-9a-f-]{36}$/);
    req.flush(ok);
  });

  it('uses dedicated quotation workflow endpoints', () => {
    service.quotationAction('q1', 'send').subscribe();
    backend.expectOne(api.url('finance/quotations/q1/send')).flush(ok);
    service.quotationAction('q1', 'revise', { note: 'More guests' }).subscribe();
    const revise = backend.expectOne(api.url('finance/quotations/q1/revise'));
    expect(revise.request.body).toEqual({ note: 'More guests' });
    revise.flush(ok);
    service.convertQuotation('q1', 'invoice').subscribe();
    backend.expectOne(api.url('finance/quotations/q1/convert-to-invoice')).flush(ok);
  });

  it('approves and rejects submitted proofs of payment', () => {
    service.approvePayment('p1').subscribe();
    backend.expectOne(api.url('payments/p1/approve')).flush(ok);
    service.rejectPayment('p1', 'Not in account').subscribe();
    const reject = backend.expectOne(api.url('payments/p1/reject'));
    expect(reject.request.body).toEqual({ reason: 'Not in account' });
    reject.flush(ok);
  });

  it('previews exclusive and inclusive tax in cents', () => {
    expect(previewLine({ item_type: 'catering', description: 'Lunch', quantity: 100, unit_price: 180, discount: 0, tax_rate: 0 }, 15, false)).toEqual({ net: 18000, tax: 0, total: 18000 });
    expect(previewLine({ item_type: 'venue', description: 'Hall', quantity: 2, unit_price: 5000, tax_rate: null }, 15, false)).toEqual({ net: 10000, tax: 1500, total: 11500 });
    expect(previewLine({ item_type: 'venue', description: 'Hall', quantity: 1, unit_price: 1150, tax_rate: null }, 15, true)).toEqual({ net: 1150, tax: 150, total: 1150 });
  });
});
