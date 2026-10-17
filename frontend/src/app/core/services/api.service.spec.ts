import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ApiService } from './api.service';
import { ApiError } from '../models/api.models';

describe('ApiService', () => {
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  it('unwraps the data envelope', () => {
    let data: unknown;
    api.get('organisation').subscribe((d) => (data = d));
    backend.expectOne(api.url('organisation')).flush({ success: true, message: '', data: { name: 'Lodge' }, errors: [] });
    expect(data).toEqual({ name: 'Lodge' });
  });

  it('maps pagination meta into a Page', () => {
    let page: unknown;
    api.page('branches', { page: 2, search: 'roma', status: '' }).subscribe((p) => (page = p));
    const req = backend.expectOne((r) => r.url === api.url('branches'));
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.params.get('search')).toBe('roma');
    expect(req.request.params.has('status')).toBe(false);
    req.flush({ success: true, data: [{ id: 1 }], meta: { pagination: { page: 2, per_page: 25, total: 26, last_page: 2 } } });
    expect(page).toEqual({ items: [{ id: 1 }], pagination: { page: 2, per_page: 25, total: 26, last_page: 2 } });
  });

  it('converts error responses into ApiError with field errors', () => {
    let error: ApiError | undefined;
    api.post('branches', {}).subscribe({ error: (e) => (error = e) });
    backend.expectOne(api.url('branches')).flush(
      { success: false, message: 'The given data was invalid.', code: 'VALIDATION_FAILED', errors: { name: 'Name is required.' } },
      { status: 422, statusText: 'Unprocessable' },
    );
    expect(error).toBeInstanceOf(ApiError);
    expect(error?.status).toBe(422);
    expect(error?.code).toBe('VALIDATION_FAILED');
    expect(error?.fieldError('name')).toBe('Name is required.');
  });
});
