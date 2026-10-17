import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { Customer } from '../customers/customers.service';

export type EventStatus = 'draft' | 'published' | 'registration_open' | 'sold_out' | 'in_progress' | 'completed' | 'cancelled';
export interface EventTrack { id: string; name: string; color: string | null; sort_order: number; }
export interface EventSpeaker { id: string; name: string; title: string | null; organisation: string | null; bio: string | null; }
export interface EventSession { id: string; track_id: string | null; title: string; description: string | null; session_type: string; starts_at: string; ends_at: string; room: string | null; speaker_ids: string[]; }
export interface IndawoEvent {
  id: string; slug: string; name: string; summary: string | null; description: string | null; event_type: string; status: EventStatus;
  visibility: 'public' | 'unlisted' | 'private'; starts_at: string; ends_at: string; venue_name: string | null; city: string | null;
  capacity: number | null; branch_id: string; customer_id: string | null; booking_id: string | null; customer: Customer | null;
  attendee_count: number; checked_in_count: number; registration_opens_at: string | null; registration_closes_at: string | null;
  tracks?: EventTrack[]; speakers?: EventSpeaker[]; sessions?: EventSession[];
}
export interface EventInput {
  name: string; summary?: string; description?: string; event_type: string; visibility: string; starts_at: string; ends_at: string;
  venue_name?: string; city?: string; capacity?: number | null; customer_id?: string | null; booking_id?: string | null; branch_id?: string;
}
export interface Attendee { id: string; name: string; email: string | null; phone: string | null; organisation: string | null; status: 'registered' | 'checked_in' | 'cancelled'; source: string; dietary_requirements: string | null; checked_in_at: string | null; }
export interface TicketType {
  id: string; event_id: string; name: string; description: string | null; kind: string; price: number; currency: string; capacity: number | null;
  sold_count: number; remaining: number | null; sale_starts_at: string | null; sale_ends_at: string | null; max_per_order: number;
  max_per_customer: number | null; status: 'active' | 'hidden' | 'closed';
}
export interface Ticket { id: string; order_id: string; ticket_number: string; status: string; attendee_name: string | null; attendee_email: string | null; price: number; checked_in_at: string | null; ticket_type?: { name: string } | null; ticket_type_name?: string; }
export interface TicketOrder {
  id: string; order_number: string; event_id: string; status: 'reserved' | 'paid' | 'cancelled' | 'expired' | 'refunded'; source: string;
  quantity: number; total: number; currency: string; buyer_name: string; buyer_email: string | null; reserved_until: string | null;
  invoice_id: string | null; created_at: string; event?: { id: string; name: string } | null; tickets?: Ticket[];
  invoice?: { id: string; invoice_number: string; status: string; total: number; balance_due: number } | null;
}
export type ScanResult = 'valid' | 'already_used' | 'invalid' | 'cancelled' | 'wrong_event' | 'not_paid';
export interface ScanResponse { result: ScanResult; message: string; ticket: { ticket_number: string; attendee_name: string | null; ticket_type: string | null; checked_in_at: string | null } | null; stats: { issued: number; checked_in: number; remaining: number }; }

@Injectable({ providedIn: 'root' })
export class EventsService {
  private readonly api = inject(ApiService);

  list(query: ListQuery = {}): Observable<Page<IndawoEvent>> { return this.api.page('events', query); }
  get(id: string): Observable<IndawoEvent> { return this.api.get(`events/${id}`); }
  create(input: EventInput): Observable<IndawoEvent> { return this.api.post('events', input); }
  update(id: string, input: Partial<EventInput>): Observable<IndawoEvent> { return this.api.put(`events/${id}`, input); }
  transition(id: string, action: 'publish' | 'unpublish' | 'open-registration' | 'close-registration' | 'start' | 'complete' | 'cancel', reason?: string): Observable<IndawoEvent> {
    return this.api.post(`events/${id}/${action}`, reason ? { reason } : {});
  }
  saveTrack(eventId: string, input: Partial<EventTrack>, id?: string): Observable<EventTrack> { return id ? this.api.put(`events/${eventId}/tracks/${id}`, input) : this.api.post(`events/${eventId}/tracks`, input); }
  saveSpeaker(eventId: string, input: Partial<EventSpeaker>, id?: string): Observable<EventSpeaker> { return id ? this.api.put(`events/${eventId}/speakers/${id}`, input) : this.api.post(`events/${eventId}/speakers`, input); }
  saveSession(eventId: string, input: Partial<EventSession>, id?: string): Observable<EventSession> { return id ? this.api.put(`events/${eventId}/sessions/${id}`, input) : this.api.post(`events/${eventId}/sessions`, input); }
  removeChild(eventId: string, kind: 'tracks' | 'speakers' | 'sessions', id: string): Observable<null> { return this.api.delete(`events/${eventId}/${kind}/${id}`); }
  attendees(eventId: string, query: ListQuery = {}): Observable<Page<Attendee>> { return this.api.page(`events/${eventId}/attendees`, query); }
  addAttendee(eventId: string, input: Partial<Attendee>): Observable<Attendee> { return this.api.post(`events/${eventId}/attendees`, input); }
  updateAttendee(eventId: string, id: string, input: Partial<Attendee>): Observable<Attendee> { return this.api.put(`events/${eventId}/attendees/${id}`, input); }

  ticketTypes(eventId: string): Observable<TicketType[]> { return this.api.get(`events/${eventId}/ticket-types`); }
  saveTicketType(eventId: string, input: Partial<TicketType>, id?: string): Observable<TicketType> { return id ? this.api.put(`events/${eventId}/ticket-types/${id}`, input) : this.api.post(`events/${eventId}/ticket-types`, input); }
  orders(query: ListQuery = {}): Observable<Page<TicketOrder>> { return this.api.page('ticket-orders', query); }
  order(id: string): Observable<TicketOrder> { return this.api.get(`ticket-orders/${id}`); }
  sell(input: { event_id: string; items: { ticket_type_id: string; quantity: number }[]; customer_id?: string; buyer?: { name: string; email: string; phone?: string }; payment?: { provider: string }; idempotency_key?: string }): Observable<TicketOrder> {
    return this.api.post('ticket-orders', input);
  }
  cancelOrder(id: string, reason: string): Observable<TicketOrder> { return this.api.post(`ticket-orders/${id}/cancel`, { reason }); }
  tickets(query: ListQuery = {}): Observable<Page<Ticket>> { return this.api.page('tickets', query); }
  ticketPdf(ticket: Ticket): Observable<void> { return this.api.download(`tickets/${ticket.id}/pdf`, `${ticket.ticket_number}.pdf`); }
  scan(eventId: string, code: string, gate?: string): Observable<ScanResponse> { return this.api.post(`events/${eventId}/scan`, { code, gate }); }
  scannableEvents(): Observable<IndawoEvent[]> { return this.api.get('scannable-events'); }
  scanStats(eventId: string): Observable<ScanResponse['stats']> { return this.api.get(`events/${eventId}/scan-stats`); }
}

export const EVENT_TYPES = ['conference', 'workshop', 'seminar', 'wedding', 'concert', 'festival', 'exhibition', 'sports', 'party', 'other'];
export const SESSION_TYPES = ['session', 'keynote', 'workshop', 'panel', 'break', 'meal', 'networking', 'ceremony', 'other'];
export const TICKET_KINDS = ['general', 'vip', 'student', 'early_bird', 'complimentary', 'group', 'other'];
