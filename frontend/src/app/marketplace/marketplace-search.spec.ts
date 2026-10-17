import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { MarketplaceService } from './marketplace.service';

describe('Marketplace search modes', () => {
  let service: MarketplaceService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(MarketplaceService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('searches events by location, date and type', () => {
    service.search({ intent: 'events', location: 'Maseru', date: '2026-11-20', event_type: 'conference' }).subscribe();
    const req = backend.expectOne((r) => r.url === api.url('public/search'));
    expect(req.request.params.get('intent')).toBe('events');
    expect(req.request.params.get('date')).toBe('2026-11-20');
    expect(req.request.params.get('event_type')).toBe('conference');
    req.flush({ success: true, message: '', data: { items: [], total: 0, page: 1, per_page: 24, intent: 'events', adverts: {} }, errors: [] });
  });

  it('searches stays by dates, guests and rooms', () => {
    service.search({ intent: 'stays', start: '2026-11-20', end: '2026-11-23', adults: 2, children: 0, rooms: 1 }).subscribe();
    const req = backend.expectOne((r) => r.url === api.url('public/search'));
    expect(req.request.params.get('end')).toBe('2026-11-23');
    expect(req.request.params.get('adults')).toBe('2');
    req.flush({ success: true, message: '', data: { items: [], total: 0, page: 1, per_page: 24, intent: 'stays', adverts: {} }, errors: [] });
  });

  it('records advert impressions and builds tracked click URLs', () => {
    service.impressions(['a1']);
    expect(backend.expectOne(api.url('public/adverts/impressions')).request.body).toEqual({ ids: ['a1'] });
    expect(service.clickUrl('a1')).toBe(api.url('public/adverts/a1/click'));
  });
});
