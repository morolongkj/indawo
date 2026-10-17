import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { CustomersService } from './customers.service';

describe('CustomersService', () => {
  let service: CustomersService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(CustomersService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('passes customer list filters to the API', () => {
    service.list({ search: 'ABC', type: 'company', status: '' }).subscribe();
    const request = backend.expectOne((req) => req.url === api.url('customers'));
    expect(request.request.method).toBe('GET');
    expect(request.request.params.get('search')).toBe('ABC');
    expect(request.request.params.get('type')).toBe('company');
    expect(request.request.params.has('status')).toBe(false);
    request.flush({ success: true, message: '', data: [], errors: [], meta: { pagination: { page: 1, per_page: 25, total: 0, last_page: 1 } } });
  });

  it('does not send tenant or customer numbers unless explicitly present in the typed input', () => {
    service.create({ type: 'individual', name: 'Lerato Mokoena' }).subscribe();
    const request = backend.expectOne(api.url('customers'));
    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({ type: 'individual', name: 'Lerato Mokoena' });
    request.flush({ success: true, message: '', data: {}, errors: [] });
  });

  it('targets the selected customer for updates and deletion', () => {
    service.update('c-1', { phone: '+266 5000 0000' }).subscribe();
    const update = backend.expectOne(api.url('customers/c-1'));
    expect(update.request.method).toBe('PUT');
    update.flush({ success: true, message: '', data: {}, errors: [] });

    service.delete('c-1').subscribe();
    const remove = backend.expectOne(api.url('customers/c-1'));
    expect(remove.request.method).toBe('DELETE');
    remove.flush({ success: true, message: '', data: null, errors: [] });
  });
});
