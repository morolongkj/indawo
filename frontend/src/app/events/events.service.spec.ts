import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { EventsService } from './events.service';

const ok = { success: true, message: '', data: {}, errors: [] };

describe('EventsService', () => {
  let service: EventsService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(EventsService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('creates events as drafts without client-controlled status', () => {
    service.create({ name: 'Leadership Conference 2026', event_type: 'conference', visibility: 'public', starts_at: '2026-11-20 08:00', ends_at: '2026-11-22 17:00' }).subscribe();
    const req = backend.expectOne(api.url('events'));
    expect(req.request.method).toBe('POST');
    expect(req.request.body).not.toHaveProperty('status');
    req.flush(ok);
  });

  it('publishes through the transition endpoint and sends a reason only when cancelling', () => {
    service.transition('e1', 'open-registration').subscribe();
    expect(backend.expectOne(api.url('events/e1/open-registration')).request.body).toEqual({});
    service.transition('e1', 'cancel', 'Venue flooded').subscribe();
    const cancel = backend.expectOne(api.url('events/e1/cancel'));
    expect(cancel.request.body).toEqual({ reason: 'Venue flooded' });
    cancel.flush(ok);
  });

  it('scans by posting the raw QR payload; the server decides validity', () => {
    let result = '';
    service.scan('e1', 'IDW1.ABCDEFGHJKLMNPQRSTUV.0123456789ABCDEF01234567', 'Main door').subscribe((r) => (result = r.result));
    const req = backend.expectOne(api.url('events/e1/scan'));
    expect(req.request.body).toEqual({ code: 'IDW1.ABCDEFGHJKLMNPQRSTUV.0123456789ABCDEF01234567', gate: 'Main door' });
    req.flush({ ...ok, data: { result: 'already_used', message: 'Already checked in', ticket: null, stats: { issued: 1, checked_in: 1, remaining: 0 } } });
    expect(result).toBe('already_used');
  });

  it('sells box-office tickets with quantities only (prices come from the server)', () => {
    service.sell({ event_id: 'e1', items: [{ ticket_type_id: 't1', quantity: 2 }], customer_id: 'c1', payment: { provider: 'cash' } }).subscribe();
    const req = backend.expectOne(api.url('ticket-orders'));
    expect(req.request.body.items).toEqual([{ ticket_type_id: 't1', quantity: 2 }]);
    expect(JSON.stringify(req.request.body)).not.toContain('price');
    req.flush(ok);
  });
});
