import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';

export interface Branch {
  id: string;
  tenant_id: string;
  name: string;
  code: string;
  email: string | null;
  phone: string | null;
  address_line1: string | null;
  address_line2: string | null;
  city: string | null;
  region: string | null;
  postal_code: string | null;
  country: string | null;
  timezone: string | null;
  latitude: number | string | null;
  longitude: number | string | null;
  is_main: boolean;
  is_active: boolean;
  created_at: string;
}

export type BranchInput = Partial<Omit<Branch, 'id' | 'tenant_id' | 'created_at'>>;

@Injectable({ providedIn: 'root' })
export class BranchesService {
  private readonly api = inject(ApiService);

  list(query: ListQuery = {}): Observable<Page<Branch>> {
    return this.api.page<Branch>('branches', query);
  }

  get(id: string): Observable<Branch> {
    return this.api.get<Branch>(`branches/${id}`);
  }

  create(input: BranchInput): Observable<Branch> {
    return this.api.post<Branch>('branches', input);
  }

  update(id: string, input: BranchInput): Observable<Branch> {
    return this.api.put<Branch>(`branches/${id}`, input);
  }

  delete(id: string): Observable<null> {
    return this.api.delete(`branches/${id}`);
  }
}
