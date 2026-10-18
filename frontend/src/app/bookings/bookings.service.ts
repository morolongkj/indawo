import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { Customer } from '../customers/customers.service';

export type BookingStatus = 'draft' | 'pending' | 'quotation_sent' | 'awaiting_payment' | 'confirmed' | 'checked_in' | 'in_progress' | 'completed' | 'cancelled' | 'no_show';
export interface BookingItemInput { resource_id: string; start: string; end: string; quantity: number; description?: string; notes?: string; }
export interface BookingItem {
  id: string; booking_id: string; branch_id: string; resource_id: string; description: string; quantity: number;
  booking_mode: string; start_datetime: string; end_datetime: string; check_in_date: string | null; check_out_date: string | null;
  pricing_unit: string; unit_price: number; subtotal: number; discount: number; tax: number; total: number;
}
export interface Booking {
  id: string; branch_id: string; customer_id: string; booking_number: string; title: string; status: BookingStatus; source: string;
  currency: string; attendee_count: number | null; starts_at: string; ends_at: string; subtotal: number; discount: number; tax: number;
  total: number; deposit_required: number; hold_expires_at: string | null; notes: string | null; internal_notes: string | null;
  cancellation_reason: string | null; customer: Customer | null; item_count: number; items?: BookingItem[];
  series_id?: string | null; series_index?: number | null;
  status_history?: { id: string; from_status: string | null; to_status: string; reason: string | null; created_at: string }[];
}
export interface BookingInput { branch_id?: string; customer_id: string; title: string; source?: string; attendee_count?: number | null; notes?: string; internal_notes?: string; items: BookingItemInput[]; }

export interface RecurrenceInput { frequency: 'daily' | 'weekly' | 'monthly'; interval: number; by_weekday?: number[]; count?: number | null; until?: string | null; }
export interface SeriesInput extends BookingInput { recurrence: RecurrenceInput; skip_unavailable?: boolean; submit?: boolean; }
export interface SeriesOccurrence { index: number; start: string; end: string; available: boolean; reasons: { item_index: number; resource_id: string; code: string; message: string }[]; }
export interface SeriesPreview { occurrence_count: number; available_count: number; occurrences: SeriesOccurrence[]; }
export interface BookingSeries {
  id: string; branch_id: string; customer_id: string; title: string; status: 'active' | 'cancelled'; recurrence: RecurrenceInput;
  occurrence_count: number; skipped: { index: number; start: string }[] | null; customer: Customer | null; booking_count: number;
  open_count: number; cancelled_count: number; first_starts_at: string | null; last_ends_at: string | null; next_starts_at: string | null;
  currency: string | null; total: number; created_at: string;
  bookings?: Pick<Booking, 'id' | 'booking_number' | 'series_index' | 'title' | 'status' | 'starts_at' | 'ends_at' | 'currency' | 'total'>[];
}

@Injectable({ providedIn: 'root' })
export class BookingsService {
  private readonly api = inject(ApiService);
  list(query: ListQuery = {}): Observable<Page<Booking>> { return this.api.page('bookings', query); }
  get(id: string): Observable<Booking> { return this.api.get(`bookings/${id}`); }
  create(input: BookingInput): Observable<Booking> { return this.api.post('bookings', input); }
  update(id: string, input: Partial<BookingInput>): Observable<Booking> { return this.api.put(`bookings/${id}`, input); }
  submit(id: string, holdExpiresAt?: string): Observable<Booking> { return this.api.post(`bookings/${id}/submit`, holdExpiresAt ? { hold_expires_at: holdExpiresAt } : {}); }
  confirm(id: string): Observable<Booking> { return this.api.post(`bookings/${id}/confirm`); }
  cancel(id: string, reason: string): Observable<Booking> { return this.api.post(`bookings/${id}/cancel`, { reason }); }
  listSeries(query: ListQuery = {}): Observable<Page<BookingSeries>> { return this.api.page('booking-series', query); }
  getSeries(id: string): Observable<BookingSeries> { return this.api.get(`booking-series/${id}`); }
  previewSeries(input: SeriesInput): Observable<SeriesPreview> { return this.api.post('booking-series/preview', input); }
  createSeries(input: SeriesInput): Observable<BookingSeries> { return this.api.post('booking-series', input); }
  cancelSeries(id: string, reason: string, from?: string): Observable<BookingSeries> { return this.api.post(`booking-series/${id}/cancel`, from ? { reason, from } : { reason }); }
  transition(id: string, action: 'check-in' | 'start' | 'complete' | 'no-show'): Observable<Booking> { return this.api.post(`bookings/${id}/${action}`); }
}
