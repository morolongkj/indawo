import { CurrencyPipe, DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Title } from '@angular/platform-browser';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { ApiService } from '../core/services/api.service';
import { PublicFooterComponent } from '../marketplace/public-footer.component';
import { PublicHeaderComponent } from '../marketplace/public-header.component';
import { errorMessage } from '../shared/utils/form-errors';

interface PublicEvent {
  id: string; slug: string; name: string; summary: string | null; description: string | null; event_type: string; status: string; starts_at: string; ends_at: string;
  venue_name: string | null; city: string | null; ticketing_enabled: boolean;
  tracks: { id: string; name: string; color: string | null }[]; speakers: { id: string; name: string; title: string | null; organisation: string | null; bio: string | null }[];
  sessions: { id: string; track_id: string | null; title: string; session_type: string; starts_at: string; ends_at: string; room: string | null; speaker_ids: string[] }[];
}
interface PublicTicketType { id: string; name: string; description: string | null; kind: string; price: number; currency: string; max_per_order: number; remaining: number | null; on_sale: boolean; }
interface OrderResult { order_number: string; status: string; total: number; currency: string; reserved_until: string | null; quantity: number; portal_url: string | null; }

/** Public event page: programme, speakers and ticket purchase. */
@Component({
  selector: 'app-public-event-page',
  imports: [CurrencyPipe, DatePipe, FormsModule, RouterLink, PublicHeaderComponent, PublicFooterComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styles: `
    .hero { background: #173c2c; color: #fff; padding: 3rem 0 2.5rem; }
    .hero h1 { color: #fff; font-family: Georgia, serif; font-size: clamp(1.8rem, 4vw, 2.8rem); }
    .ticket { background: #fff; border: 1px solid #e7e5df; padding: 1rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
    .session { display: grid; grid-template-columns: 96px 1fr; gap: 1rem; padding: .8rem 0; border-bottom: 1px solid #eceae5; }
  `,
  template: `
    <app-public-header />
    @if (event(); as e) {
      <section class="hero"><div class="market-container">
        <span class="small text-uppercase" style="letter-spacing: .14em; color: #e8c986">{{ e.event_type }}</span>
        <h1 class="mt-2">{{ e.name }}</h1>
        <p class="mb-1"><i class="bi bi-calendar-event me-2"></i>{{ e.starts_at | date: 'EEEE d MMMM y, HH:mm' }} – {{ e.ends_at | date: 'EEE d MMM, HH:mm' }}</p>
        @if (e.venue_name || e.city) { <p class="mb-0"><i class="bi bi-geo-alt me-2"></i>{{ e.venue_name }}@if (e.city) { , {{ e.city }} }</p> }
      </div></section>
      <main class="market-container py-4">
        <div class="row g-4">
          <div class="col-lg-7">
            @if (e.summary) { <p class="lead">{{ e.summary }}</p> }
            @if (e.description) { <p style="white-space: pre-line">{{ e.description }}</p> }
            @if (e.sessions.length) {
              <h2 class="h4 mt-4">Programme</h2>
              @for (s of e.sessions; track s.id) {
                <div class="session"><div class="fw-semibold">{{ s.starts_at | date: 'EEE HH:mm' }}<small class="d-block text-muted">{{ s.ends_at | date: 'HH:mm' }}</small></div>
                  <div><strong>{{ s.title }}</strong><div class="small text-muted">@if (s.room) { {{ s.room }} }@if (speakers(s.speaker_ids)) { · {{ speakers(s.speaker_ids) }} }</div></div></div>
              }
            }
            @if (e.speakers.length) {
              <h2 class="h4 mt-4">Speakers</h2>
              <div class="row g-3">@for (sp of e.speakers; track sp.id) { <div class="col-sm-6"><strong>{{ sp.name }}</strong><div class="small text-muted">{{ sp.title }}@if (sp.organisation) { · {{ sp.organisation }} }</div></div> }</div>
            }
          </div>
          <div class="col-lg-5">
            @if (result(); as r) {
              <div class="card card-body">
                <h2 class="h5"><i class="bi bi-check-circle text-success me-2"></i>Tickets reserved</h2>
                <p class="mb-1">Order <strong>{{ r.order_number }}</strong> · {{ r.quantity }} ticket(s) · {{ r.total | currency: r.currency : 'symbol-narrow' }}</p>
                @if (r.status === 'paid') { <p>Your tickets are ready.</p> } @else { <p class="small text-muted">Complete payment@if (r.reserved_until) { before {{ r.reserved_until | date: 'short' }} } to receive your QR tickets.</p> }
                @if (r.portal_url) { <a class="btn btn-success btn-lg" [href]="r.portal_url">{{ r.status === 'paid' ? 'View my tickets' : 'Pay & get my tickets' }}</a> }
              </div>
            } @else if (e.ticketing_enabled && types().length) {
              <div class="card card-body">
                <h2 class="h5">Tickets</h2>
                @for (t of types(); track t.id) {
                  <div class="ticket mb-2">
                    <div><strong>{{ t.name }}</strong>@if (t.description) { <div class="small text-muted">{{ t.description }}</div> }<div>{{ t.price === 0 ? 'Free' : (t.price | currency: t.currency : 'symbol-narrow') }}@if (t.remaining !== null && t.remaining < 20) { <small class="text-danger ms-2">{{ t.remaining }} left</small> }</div></div>
                    @if (t.on_sale) { <input type="number" min="0" [max]="t.max_per_order" class="form-control" style="width: 80px" [ngModel]="qty()[t.id] ?? 0" (ngModelChange)="setQty(t.id, $event)" [attr.aria-label]="'Quantity of ' + t.name" /> } @else { <span class="small text-muted">Not on sale</span> }
                  </div>
                }
                @if (count() > 0) {
                  <div class="row g-2 mt-2">
                    <div class="col-12"><input class="form-control" placeholder="Full name" [(ngModel)]="buyer.name" aria-label="Full name" autocomplete="name" /></div>
                    <div class="col-sm-7"><input type="email" class="form-control" placeholder="Email for your tickets" [(ngModel)]="buyer.email" aria-label="Email" autocomplete="email" /></div>
                    <div class="col-sm-5"><input class="form-control" placeholder="Phone" [(ngModel)]="buyer.phone" aria-label="Phone" autocomplete="tel" /></div>
                  </div>
                  <div class="d-flex justify-content-between fw-semibold mt-3"><span>{{ count() }} ticket(s)</span><span>{{ total() | currency: types()[0].currency : 'symbol-narrow' }}</span></div>
                  @if (error()) { <div class="alert alert-danger small mt-2 mb-0">{{ error() }}</div> }
                  <button class="btn btn-success btn-lg w-100 mt-3" [disabled]="busy() || !buyer.name || !buyer.email" (click)="order()">Reserve tickets</button>
                }
              </div>
            } @else if (e.status === 'sold_out') {
              <div class="card card-body text-center"><h2 class="h5">Sold out</h2></div>
            }
          </div>
        </div>
      </main>
    } @else if (notFound()) {
      <main class="market-container py-5 text-center"><h1 class="h4">Event not found</h1><a routerLink="/search" [queryParams]="{ intent: 'events' }">Browse events</a></main>
    } @else { <div class="py-5 text-center"><span class="spinner-border"></span></div> }
    <app-public-footer />
  `,
})
export class PublicEventPage {
  private readonly api = inject(ApiService);
  private readonly route = inject(ActivatedRoute);
  private readonly title = inject(Title);
  private readonly slug = this.route.snapshot.paramMap.get('organisationSlug') ?? '';
  private readonly eventSlug = this.route.snapshot.paramMap.get('eventSlug') ?? '';
  private readonly referral = this.route.snapshot.queryParamMap.get('ref') ?? '';
  protected readonly event = signal<PublicEvent | null>(null);
  protected readonly types = signal<PublicTicketType[]>([]);
  protected readonly qty = signal<Record<string, number>>({});
  protected readonly result = signal<OrderResult | null>(null);
  protected readonly notFound = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal('');
  protected readonly count = computed(() => Object.values(this.qty()).reduce((a, b) => a + b, 0));
  protected readonly total = computed(() => this.types().reduce((sum, t) => sum + t.price * (this.qty()[t.id] ?? 0), 0));
  protected buyer = { name: '', email: '', phone: '' };

  constructor() {
    this.api.get<PublicEvent>(`public/${this.slug}/events/${this.eventSlug}`).subscribe({
      next: (e) => {
        this.event.set(e);
        this.title.setTitle(`${e.name} · Indawo`);
        if (e.ticketing_enabled) this.api.get<PublicTicketType[]>(`public/${this.slug}/events/${this.eventSlug}/tickets`).subscribe({ next: (t) => this.types.set(t) });
      },
      error: () => this.notFound.set(true),
    });
  }

  protected speakers(ids: string[]): string { return (this.event()?.speakers ?? []).filter((s) => ids.includes(s.id)).map((s) => s.name).join(', '); }
  protected setQty(id: string, value: number): void { this.qty.update((q) => ({ ...q, [id]: Math.max(0, Math.floor(+value || 0)) })); }

  protected order(): void {
    const items = Object.entries(this.qty()).filter(([, q]) => q > 0).map(([ticket_type_id, quantity]) => ({ ticket_type_id, quantity }));
    this.busy.set(true);
    this.error.set('');
    this.api.post<OrderResult>(`public/${this.slug}/events/${this.eventSlug}/orders`, {
      items, buyer: this.buyer, idempotency_key: `web-${crypto.randomUUID()}`, ...(this.referral ? { marketplace_ref: this.referral } : {}),
    }).subscribe({
      next: (r) => { this.busy.set(false); this.result.set(r); },
      error: (err) => { this.busy.set(false); this.error.set(errorMessage(err)); },
    });
  }
}
