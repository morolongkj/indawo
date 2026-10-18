import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { Pagination } from '../core/models/api.models';
import { ModuleService } from '../core/services/module.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { RecordDocumentsComponent } from '../documents/record-documents.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { Attendee, EVENT_TYPES, EventsService, EventSession, IndawoEvent, SESSION_TYPES, TICKET_KINDS, TicketType } from './events.service';

type Tab = 'details' | 'programme' | 'attendees' | 'tickets' | 'documents';

@Component({
  selector: 'app-events-page',
  imports: [DatePipe, DecimalPipe, FormsModule, RouterLink, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent, RecordDocumentsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './events.page.html',
})
export class EventsPage {
  private readonly service = inject(EventsService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly modules = inject(ModuleService);
  private readonly permissions = inject(PermissionService);
  protected readonly canManage = this.permissions.can('event.manage');
  protected readonly canPublish = this.permissions.can('event.publish');
  protected readonly canAttendees = this.permissions.can('event.attendees.manage');
  protected readonly canTickets = computed(() => this.modules.isEnabled('ticketing') && this.permissions.can('ticket.view'));
  protected readonly canDocuments = this.modules.isEnabled('documents') && this.permissions.can('document.view');
  protected readonly canManageTickets = this.permissions.can('ticket.manage');
  protected readonly eventTypes = EVENT_TYPES;
  protected readonly sessionTypes = SESSION_TYPES;
  protected readonly ticketKinds = TICKET_KINDS;

  protected readonly events = signal<IndawoEvent[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly page = signal(1);
  protected readonly upcoming = signal(true);
  protected readonly open = signal(false);
  protected readonly tab = signal<Tab>('details');
  protected readonly selected = signal<IndawoEvent | null>(null);
  protected readonly attendees = signal<Attendee[]>([]);
  protected readonly ticketTypes = signal<TicketType[]>([]);
  protected form = this.blank();
  protected session = this.blankSession();
  protected speaker = { name: '', title: '', organisation: '' };
  protected track = { name: '', color: '#1f3a5f' };
  protected attendee = { name: '', email: '', organisation: '', dietary_requirements: '' };
  protected ticketType = this.blankType();

  protected readonly sessionsByDay = computed(() => {
    const groups = new Map<string, EventSession[]>();
    for (const s of this.selected()?.sessions ?? []) {
      const day = s.starts_at.slice(0, 10);
      groups.set(day, [...(groups.get(day) ?? []), s]);
    }
    return [...groups.entries()].map(([day, sessions]) => ({ day, sessions }));
  });

  constructor() { this.load(); }

  protected toggleUpcoming(): void { this.upcoming.update((v) => !v); this.page.set(1); this.load(); }
  protected goTo(page: number): void { this.page.set(page); this.load(); }

  private load(): void {
    this.loading.set(true);
    this.service.list({ page: this.page(), per_page: 20, upcoming: this.upcoming() ? 1 : '' , sort: 'starts_at' }).subscribe({
      next: (r) => { this.events.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected create(): void { this.selected.set(null); this.form = this.blank(); this.tab.set('details'); this.open.set(true); }

  protected show(event: IndawoEvent, tab: Tab = 'details'): void {
    this.open.set(true);
    this.tab.set(tab);
    this.service.get(event.id).subscribe({ next: (full) => this.select(full), error: (err) => this.toast.error(errorMessage(err)) });
  }

  private select(event: IndawoEvent): void {
    this.selected.set(event);
    this.form = {
      name: event.name, summary: event.summary ?? '', description: event.description ?? '', event_type: event.event_type, visibility: event.visibility,
      starts_at: event.starts_at.replace(' ', 'T').slice(0, 16), ends_at: event.ends_at.replace(' ', 'T').slice(0, 16), venue_name: event.venue_name ?? '',
      city: event.city ?? '', capacity: event.capacity,
    };
    this.session = this.blankSession(event.starts_at.slice(0, 10));
    this.loadTab();
  }

  protected setTab(tab: Tab): void { this.tab.set(tab); this.loadTab(); }

  private loadTab(): void {
    const event = this.selected();
    if (!event) return;
    if (this.tab() === 'attendees') {
      this.service.attendees(event.id, { per_page: 100 }).subscribe({ next: (r) => this.attendees.set(r.items), error: (err) => this.toast.error(errorMessage(err)) });
    }
    if (this.tab() === 'tickets' && this.canTickets()) {
      this.service.ticketTypes(event.id).subscribe({ next: (t) => this.ticketTypes.set(t), error: (err) => this.toast.error(errorMessage(err)) });
    }
  }

  protected save(): void {
    const current = this.selected();
    const input = { ...this.form, starts_at: this.form.starts_at.replace('T', ' '), ends_at: this.form.ends_at.replace('T', ' '), capacity: this.form.capacity || null };
    this.run(current ? this.service.update(current.id, input) : this.service.create(input), current ? 'Event saved.' : 'Event created as a draft.', (e) => this.select(e as IndawoEvent));
  }

  protected async transition(action: 'publish' | 'unpublish' | 'open-registration' | 'close-registration' | 'start' | 'complete' | 'cancel'): Promise<void> {
    const event = this.selected();
    if (!event) return;
    let reason: string | undefined;
    if (action === 'cancel') {
      if (!(await this.confirm.ask({ title: 'Cancel event?', message: 'The event is hidden from the public. Ticket holders should be refunded from the Tickets page.', confirmLabel: 'Cancel event', danger: true }))) return;
      reason = 'Cancelled by organiser';
    }
    this.run(this.service.transition(event.id, action, reason), 'Event status updated.', (e) => this.select(e as IndawoEvent));
  }

  protected addTrack(): void { this.child(this.service.saveTrack(this.selected()!.id, this.track), 'Track added.', () => (this.track = { name: '', color: '#1f3a5f' })); }
  protected addSpeaker(): void { this.child(this.service.saveSpeaker(this.selected()!.id, this.speaker), 'Speaker added.', () => (this.speaker = { name: '', title: '', organisation: '' })); }
  protected addSession(): void {
    const s = this.session;
    this.child(this.service.saveSession(this.selected()!.id, { ...s, starts_at: `${s.date} ${s.start}`, ends_at: `${s.date} ${s.end}`, track_id: s.track_id || null }), 'Session added.', () => (this.session = this.blankSession(s.date)));
  }
  protected removeChild(kind: 'tracks' | 'speakers' | 'sessions', id: string): void { this.child(this.service.removeChild(this.selected()!.id, kind, id), 'Removed.', () => undefined); }
  protected speakerNames(ids: string[]): string { return (this.selected()?.speakers ?? []).filter((s) => ids.includes(s.id)).map((s) => s.name).join(', '); }

  protected addAttendee(): void {
    const event = this.selected()!;
    this.busy.set(true);
    this.service.addAttendee(event.id, this.attendee).subscribe({
      next: () => { this.busy.set(false); this.attendee = { name: '', email: '', organisation: '', dietary_requirements: '' }; this.toast.success('Attendee registered.'); this.loadTab(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected checkIn(a: Attendee): void {
    this.service.updateAttendee(this.selected()!.id, a.id, { status: a.status === 'checked_in' ? 'registered' : 'checked_in' }).subscribe({ next: () => this.loadTab(), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected saveType(): void {
    const event = this.selected()!;
    const t = this.ticketType;
    const input = { ...t, capacity: t.capacity || null, max_per_customer: t.max_per_customer || null, sale_starts_at: t.sale_starts_at?.replace('T', ' ') || null, sale_ends_at: t.sale_ends_at?.replace('T', ' ') || null };
    this.busy.set(true);
    this.service.saveTicketType(event.id, input, t.id || undefined).subscribe({
      next: () => { this.busy.set(false); this.ticketType = this.blankType(); this.toast.success('Ticket type saved.'); this.loadTab(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected editType(t: TicketType): void {
    this.ticketType = { id: t.id, name: t.name, kind: t.kind, price: t.price, capacity: t.capacity, max_per_order: t.max_per_order, max_per_customer: t.max_per_customer,
      sale_starts_at: t.sale_starts_at?.replace(' ', 'T').slice(0, 16) ?? '', sale_ends_at: t.sale_ends_at?.replace(' ', 'T').slice(0, 16) ?? '', status: t.status, description: t.description ?? '' };
  }

  private child(request: Observable<unknown>, message: string, reset: () => void): void {
    this.busy.set(true);
    request.subscribe({
      next: () => { this.busy.set(false); reset(); this.toast.success(message); this.service.get(this.selected()!.id).subscribe({ next: (e) => this.selected.set(e) }); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  private run<T>(request: Observable<T>, message: string, after: (r: T) => void): void {
    this.busy.set(true);
    request.subscribe({
      next: (r) => { this.busy.set(false); this.toast.success(message); after(r); this.load(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  private blank() {
    const start = new Date(Date.now() + 30 * 86400000);
    const day = start.toISOString().slice(0, 10);
    return { name: '', summary: '', description: '', event_type: 'conference', visibility: 'public' as 'public' | 'unlisted' | 'private', starts_at: `${day}T08:00`, ends_at: `${day}T17:00`, venue_name: '', city: '', capacity: null as number | null };
  }

  private blankSession(date = '') { return { title: '', session_type: 'session', date, start: '09:00', end: '10:00', room: '', track_id: '', speaker_ids: [] as string[] }; }

  private blankType() {
    return { id: '', name: 'General Admission', kind: 'general', price: 0, capacity: null as number | null, max_per_order: 10, max_per_customer: null as number | null, sale_starts_at: '', sale_ends_at: '', status: 'active' as 'active' | 'hidden' | 'closed', description: '' };
  }
}
