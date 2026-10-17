import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { Customer } from '../customers/customers.service';

export const MEAL_TYPES = ['breakfast', 'morning_tea', 'lunch', 'afternoon_tea', 'dinner', 'cocktail', 'custom'];
export const PRICING_TYPES = ['fixed', 'per_person', 'per_serving', 'per_day', 'custom'];
export const DIETARY = ['vegetarian', 'vegan', 'halal', 'gluten_free', 'dairy_free', 'nut_allergy', 'allergy', 'custom'];

export interface MealPackage { id: string; name: string; description: string | null; meal_type: string; pricing_type: string; price: number; currency: string; minimum_quantity: number; active: number | boolean; menu_id: string | null; }
export interface Menu { id: string; name: string; description: string | null; meal_type: string; active: number | boolean; items: { id: string; name: string; description: string | null; dietary_tags: string[] }[]; }
export interface CateringItem { id?: string; meal_package_id?: string | null; meal_type: string; description: string; service_date: string; service_time?: string | null; location?: string | null; quantity: number; days?: number; pricing_type?: string; unit_price?: number; total?: number; status?: string; notes?: string | null; }
export interface DietaryRequirement { requirement: string; quantity: number; notes?: string | null; }
export interface CateringOrder {
  id: string; order_number: string; title: string; status: 'draft' | 'confirmed' | 'in_preparation' | 'completed' | 'cancelled'; customer_id: string;
  booking_id: string | null; event_id: string | null; guest_count: number | null; currency: string; total: number; notes: string | null; kitchen_notes: string | null;
  customer: Customer | null; items?: CateringItem[]; dietary_requirements?: DietaryRequirement[];
}
export interface KitchenRow extends CateringItem { id: string; order_id: string; order_number: string; title: string; event_name: string | null; booking_number: string | null; kitchen_notes: string | null; dietary: DietaryRequirement[]; }
export interface KitchenSchedule { date: string; items: KitchenRow[]; totals: Record<string, number>; }

@Injectable({ providedIn: 'root' })
export class CateringService {
  private readonly api = inject(ApiService);
  orders(query: ListQuery = {}): Observable<Page<CateringOrder>> { return this.api.page('catering/orders', query); }
  order(id: string): Observable<CateringOrder> { return this.api.get(`catering/orders/${id}`); }
  createOrder(input: object): Observable<CateringOrder> { return this.api.post('catering/orders', input); }
  updateOrder(id: string, input: object): Observable<CateringOrder> { return this.api.put(`catering/orders/${id}`, input); }
  transition(id: string, action: 'confirm' | 'start' | 'complete' | 'cancel' | 'reopen'): Observable<CateringOrder> { return this.api.post(`catering/orders/${id}/${action}`); }
  invoice(id: string): Observable<{ id: string; invoice_number: string }> { return this.api.post(`catering/orders/${id}/invoice`); }
  packages(): Observable<MealPackage[]> { return this.api.get('catering/packages'); }
  savePackage(input: Partial<MealPackage>, id?: string): Observable<MealPackage> { return id ? this.api.put(`catering/packages/${id}`, input) : this.api.post('catering/packages', input); }
  menus(): Observable<Menu[]> { return this.api.get('catering/menus'); }
  saveMenu(input: object, id?: string): Observable<Menu> { return id ? this.api.put(`catering/menus/${id}`, input) : this.api.post('catering/menus', input); }
  kitchen(query: ListQuery): Observable<KitchenSchedule> { return this.api.get('catering/kitchen', query); }
  itemStatus(id: string, status: string): Observable<CateringItem> { return this.api.put(`catering/kitchen/items/${id}`, { status }); }
}

export const mealLabel = (type: string): string => type.replace('_', ' ').replace(/^\w/, (c) => c.toUpperCase());
