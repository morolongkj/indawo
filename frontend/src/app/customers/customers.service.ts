import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';

export type CustomerType = 'individual' | 'company' | 'government' | 'ngo' | 'institution';
export type CustomerStatus = 'active' | 'inactive' | 'blocked';
export interface CustomerAddress { line1?: string; line2?: string; city?: string; region?: string; postal_code?: string; country?: string; }
export interface Customer {
  id: string; customer_number: string; type: CustomerType; name: string; organisation_name: string | null; display_name: string;
  email: string | null; phone: string | null; alternate_phone: string | null; id_number: string | null;
  registration_number: string | null; tax_number: string | null; address: CustomerAddress | null; billing_address: CustomerAddress | null;
  notes: string | null; status: CustomerStatus; source: string; created_at: string; updated_at: string;
}
export type CustomerInput = Partial<Omit<Customer, 'id' | 'customer_number' | 'display_name' | 'created_at' | 'updated_at'>>;

@Injectable({ providedIn: 'root' })
export class CustomersService {
  private readonly api = inject(ApiService);
  list(query: ListQuery = {}): Observable<Page<Customer>> { return this.api.page('customers', query); }
  get(id: string): Observable<Customer> { return this.api.get(`customers/${id}`); }
  create(input: CustomerInput): Observable<Customer> { return this.api.post('customers', input); }
  update(id: string, input: CustomerInput): Observable<Customer> { return this.api.put(`customers/${id}`, input); }
  delete(id: string): Observable<null> { return this.api.delete(`customers/${id}`); }
}
