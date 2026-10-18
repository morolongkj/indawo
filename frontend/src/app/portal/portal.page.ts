import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { GoogleSignInButtonComponent } from '../shared/components/google-sign-in-button.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';
import { PortalService } from './portal.service';

type Section = 'bookings' | 'stays' | 'events' | 'tickets' | 'quotations' | 'invoices' | 'payments' | 'documents' | 'reviews' | 'profile';
const LABELS: Record<Section, { label: string; icon: string }> = {
  bookings: { label: 'My bookings', icon: 'bi-calendar-check' }, stays: { label: 'My stays', icon: 'bi-house-door' }, events: { label: 'My events', icon: 'bi-calendar-event' },
  tickets: { label: 'My tickets', icon: 'bi-ticket-perforated' }, quotations: { label: 'Quotations', icon: 'bi-file-earmark-text' }, invoices: { label: 'Invoices', icon: 'bi-receipt' },
  payments: { label: 'Payments', icon: 'bi-credit-card' }, documents: { label: 'Documents', icon: 'bi-folder2-open' }, reviews: { label: 'Reviews', icon: 'bi-star' }, profile: { label: 'Profile', icon: 'bi-person' },
};

// Loose shapes: the portal endpoints return customer-safe subsets.
type Row = Record<string, any>;

/** Customer self-service portal for one organisation (/:slug/portal). */
@Component({
  selector: 'app-portal-page',
  imports: [DatePipe, DecimalPipe, FormsModule, RouterLink, StatusBadgeComponent, GoogleSignInButtonComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './portal.page.scss',
  templateUrl: './portal.page.html',
})
export class PortalPage {
  private readonly portal = inject(PortalService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly labels = LABELS;
  protected readonly slug = this.route.snapshot.paramMap.get('organisationSlug') ?? '';
  protected readonly profile = this.portal.profile;
  protected readonly state = signal<'loading' | 'signin' | 'sent' | 'ready'>('loading');
  protected readonly section = signal<Section>('bookings');
  protected readonly rows = signal<Row[]>([]);
  protected readonly detail = signal<Row | null>(null);
  protected readonly loading = signal(false);
  protected readonly busy = signal(false);
  protected readonly methods = signal<{ key: string; label: string }[]>([]);
  protected readonly instructions = signal<Row | null>(null);
  protected readonly pendingPayment = signal<Row | null>(null);
  protected readonly invoices = signal<Row[]>([]);
  protected readonly sections = computed<Section[]>(() => [...((this.profile()?.sections ?? []) as Section[]), 'profile']);
  protected readonly scoped = computed(() => !!this.profile()?.scope);
  protected email = '';
  protected payMethod = '';
  protected proof: File | null = null;
  protected profileForm = { name: '', phone: '' };

  constructor() {
    this.portal.use(this.slug);
    const token = this.route.snapshot.queryParamMap.get('token');
    if (token) {
      this.portal.exchange(token).subscribe({
        next: () => { this.router.navigate([], { queryParams: {}, replaceUrl: true }); this.start(); },
        error: (err) => { this.toast.error(errorMessage(err)); this.showSignIn(); },
      });
    } else if (this.portal.token()) {
      this.start();
    } else {
      this.showSignIn();
    }
  }

  protected readonly googleClientId = signal<string | null>(null);

  private showSignIn(): void { this.state.set('signin'); this.loadSignInOptions(); }

  private loadSignInOptions(): void {
    if (this.googleClientId() !== null) return;
    this.portal.options().subscribe({ next: (o) => this.googleClientId.set(o.google_client_id), error: () => this.googleClientId.set(null) });
  }

  protected signInWithGoogle(credential: string): void {
    this.busy.set(true);
    this.portal.google(credential).subscribe({
      next: (session) => { this.busy.set(false); if (session.created) this.toast.success('Welcome! Your account has been created.'); this.start(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected requestLink(): void {
    this.busy.set(true);
    this.portal.requestLink(this.email).subscribe({ next: () => { this.busy.set(false); this.state.set('sent'); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }

  protected signOut(): void { this.portal.signOut(); this.showSignIn(); }

  private start(): void {
    this.portal.me().subscribe({
      next: (p) => {
        this.state.set('ready');
        this.profileForm = { name: p.customer.display_name, phone: p.customer.phone ?? '' };
        const preferred: Section = p.scope?.type === 'ticket_order' ? 'tickets' : p.scope?.type === 'invoice' ? 'invoices' : p.scope?.type === 'quotation' ? 'quotations' : 'bookings';
        this.open(p.sections.includes(preferred) ? preferred : ((p.sections[0] as Section) ?? 'profile'));
      },
      error: () => { this.portal.signOut(); this.showSignIn(); },
    });
  }

  protected open(section: Section): void {
    this.section.set(section);
    this.detail.set(null);
    this.instructions.set(null);
    this.rows.set([]);
    if (section === 'profile') return;
    if (section === 'reviews') { this.loadReviews(); return; }
    const path = { bookings: 'bookings', stays: 'stays', events: 'events', tickets: 'tickets', quotations: 'quotations', invoices: 'invoices', payments: 'payments', documents: 'documents' }[section];
    this.loading.set(true);
    const request: Observable<Row[]> = section === 'events'
      ? this.portal.get<Row[]>(path)
      : new Observable<Row[]>((sub) => this.portal.page<Row>(path, { per_page: 50 }).subscribe({ next: (p) => { sub.next(p.items); sub.complete(); }, error: (e) => sub.error(e) }));
    request.subscribe({ next: (rows) => { this.rows.set(rows); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } });
    if (section === 'bookings' && this.sections().includes('invoices')) {
      this.portal.page<Row>('invoices', { per_page: 50 }).subscribe({ next: (p) => this.invoices.set(p.items) });
    }
  }

  protected show(row: Row): void {
    const s = this.section();
    if (s === 'bookings') this.portal.get<Row>(`bookings/${row['id']}`).subscribe({ next: (d) => this.detail.set(d), error: (e) => this.toast.error(errorMessage(e)) });
    if (s === 'stays') this.portal.get<Row>(`stays/${row['id']}`).subscribe({ next: (d) => this.detail.set(d), error: (e) => this.toast.error(errorMessage(e)) });
    if (s === 'quotations') this.portal.get<Row>(`quotations/${row['id']}`).subscribe({ next: (d) => this.detail.set(d), error: (e) => this.toast.error(errorMessage(e)) });
    if (s === 'tickets') this.portal.get<Row>(`tickets/${row['id']}`).subscribe({ next: (d) => this.detail.set(d), error: (e) => this.toast.error(errorMessage(e)) });
    if (s === 'invoices') this.showInvoice(row['id']);
  }

  protected showInvoice(id: string): void {
    this.section.set('invoices');
    this.instructions.set(null);
    this.portal.get<Row>(`invoices/${id}`).subscribe({ next: (d) => this.detail.set(d), error: (e) => this.toast.error(errorMessage(e)) });
    if (this.sections().includes('payments') && !this.methods().length) {
      this.portal.get<{ enabled: boolean; methods: { key: string; label: string }[] }>('payment-methods').subscribe({ next: (m) => { this.methods.set(m.enabled ? m.methods : []); this.payMethod = m.methods[0]?.key ?? ''; } });
    }
  }

  protected readonly reviewable = signal<Row[]>([]);
  protected readonly reviewing = signal<Row | null>(null);
  protected reviewForm = { rating: 5, title: '', body: '' };
  protected readonly stars = [1, 2, 3, 4, 5];

  private loadReviews(): void {
    this.loading.set(true);
    this.portal.get<{ reviews: Row[]; reviewable: Row[] }>('reviews').subscribe({
      next: (r) => { this.rows.set(r.reviews); this.reviewable.set(r.reviewable); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected startReview(booking: Row): void { this.reviewing.set(booking); this.reviewForm = { rating: 5, title: '', body: '' }; }

  protected submitReview(): void {
    const booking = this.reviewing(); if (!booking) return;
    this.run(this.portal.post<Row>('reviews', { booking_id: booking['id'], ...this.reviewForm }), 'Thank you for your review!', () => { this.reviewing.set(null); this.loadReviews(); });
  }

  protected bookingInvoices(bookingId: string): Row[] { return this.invoices().filter((i) => i['booking_id'] === bookingId); }

  protected async respond(accept: boolean): Promise<void> {
    const q = this.detail();
    if (!q) return;
    if (!(await this.confirm.ask({ title: accept ? 'Accept quotation?' : 'Decline quotation?', message: accept ? `You agree to ${q['currency']} ${(+q['total']).toFixed(2)} and the terms shown.` : 'The organisation will be notified.', confirmLabel: accept ? 'Accept' : 'Decline', danger: !accept }))) return;
    this.run(this.portal.post<Row>(`quotations/${q['id']}/${accept ? 'accept' : 'reject'}`), accept ? 'Quotation accepted — thank you!' : 'Quotation declined.', (d) => this.detail.set(d));
  }

  protected async cancelBooking(): Promise<void> {
    const b = this.detail();
    if (!b || !(await this.confirm.ask({ title: 'Cancel booking?', message: 'Your reservation will be released.', confirmLabel: 'Cancel booking', danger: true }))) return;
    this.run(this.portal.post<Row>(`bookings/${b['id']}/cancel`), 'Your booking has been cancelled.', (d) => this.detail.set(d));
  }

  protected pay(): void {
    const invoice = this.detail();
    if (!invoice || !this.payMethod) return;
    this.run(this.portal.post<{ payment: Row; instructions: Row }>(`invoices/${invoice['id']}/pay`, { provider: this.payMethod }), 'Payment started.', (r) => { this.instructions.set(r.instructions); this.pendingPayment.set(r.payment); });
  }

  protected uploadProof(): void {
    const payment = this.pendingPayment();
    if (!payment || !this.proof) return;
    const form = new FormData();
    form.append('proof', this.proof);
    this.run(this.portal.post<Row>(`payments/${payment['id']}/proof`, form), 'Thank you — we will confirm your payment shortly.', () => { this.instructions.set(null); this.proof = null; this.showInvoice(this.detail()!['id']); });
  }

  protected downloadGuide(): void {
    this.portal.download('help/manual', 'indawo-customer-guide.pdf').subscribe({ error: (e) => this.toast.error(errorMessage(e)) });
  }

  protected pdf(kind: 'invoice' | 'quotation' | 'ticket' | 'receipt' | 'document', row: Row): void {
    const map = {
      invoice: [`invoices/${row['id']}/pdf`, `${row['invoice_number']}.pdf`], quotation: [`quotations/${row['id']}/pdf`, `${row['quotation_number']}.pdf`],
      ticket: [`tickets/${row['id']}/pdf`, `${row['ticket_number']}.pdf`], receipt: [`receipts/${row['receipt']?.id}/pdf`, `${row['receipt']?.receipt_number}.pdf`],
      document: [`documents/${row['id']}/download`, row['original_name']],
    } as const;
    const [path, name] = map[kind];
    this.portal.download(path, name).subscribe({ error: (e) => this.toast.error(errorMessage(e)) });
  }

  protected saveProfile(): void { this.run(this.portal.put<unknown>('me', this.profileForm), 'Profile updated.', () => this.portal.me().subscribe()); }

  private run<T>(request: Observable<T>, message: string, after: (r: T) => void): void {
    this.busy.set(true);
    request.subscribe({ next: (r) => { this.busy.set(false); this.toast.success(message); after(r); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }
}
