import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ApiService } from '../core/services/api.service';
import { OperationsService } from './operations.service';

describe('OperationsService', () => {
  let service: OperationsService;
  let api: ApiService;
  let backend: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(OperationsService);
    api = TestBed.inject(ApiService);
    backend = TestBed.inject(HttpTestingController);
  });

  afterEach(() => backend.verify());

  it('updates task status through workflow endpoints and ticks checklist items', () => {
    service.transition('t1', 'start').subscribe();
    backend.expectOne(api.url('operations/tasks/t1/start')).flush({ success: true, message: '', data: {}, errors: [] });
    service.transition('t1', 'block', 'Cable missing').subscribe();
    expect(backend.expectOne(api.url('operations/tasks/t1/block')).request.body).toEqual({ reason: 'Cable missing' });
    service.tick('t1', 'i1', true).subscribe();
    const tick = backend.expectOne(api.url('operations/tasks/t1/checklist/i1'));
    expect(tick.request.method).toBe('PUT');
    expect(tick.request.body).toEqual({ completed: true });
    tick.flush({ success: true, message: '', data: {}, errors: [] });
  });
});
