import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Pagination } from '../core/models/api.models';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { Customer, CustomersService } from '../customers/customers.service';
import { FinanceService, PaymentMethod, idempotencyKey } from '../finance/finance.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { EventsService, IndawoEvent, Ticket, TicketOrder, TicketType } from './events.service';

/** Ticket orders: box-office sales, order detail, ticket PDFs, cancellation and refunds. */
@Component({
  selector: 'app-tickets-page',
  imports: [DatePipe, DecimalPipe, FormsModule, RouterLink, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Tickets" subtitle="Orders, box-office sales and refunds.">
      @if (canScan) { <a class="btn btn-outline-secondary btn-icon" routerLink="/tickets/scan"><i class="bi bi-qr-code-scan"></i>Scanner</a> }
      @if (canSell) { <button class="btn btn-primary btn-icon" (click)="openSell()"><i class="bi bi-plus-lg"></i>Sell tickets</button> }
    </app-page-header>
    <div class="card border-0">
      <div class="card-header border-bottom d-flex flex-wrap gap-2">
        <select class="form-select form-select-sm" style="max-width: 280px" [ngModel]="eventFilter()" (ngModelChange)="eventFilter.set($event); load()" aria-label="Event"><option value="">All events</option>@for (e of events(); track e.id) { <option [value]="e.id">{{ e.name }}</option> }</select>
        <select class="form-select form-select-sm" style="max-width: 180px" [ngModel]="statusFilter()" (ngModelChange)="statusFilter.set($event); load()" aria-label="Status"><option value="">All statuses</option>@for (s of ['reserved', 'paid', 'cancelled', 'expired', 'refunded']; track s) { <option [value]="s">{{ s }}</option> }</select>
      </div>
      @if (loading()) { <app-table-skeleton [rows]="6" [cols]="5" /> }
      @else if (!orders().length) { <app-empty-state icon="bi-ticket-perforated" title="No ticket orders" message="Orders from your public event pages and the box office appear here." /> }
      @else {
        <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Order</th><th>Buyer</th><th class="in-hide-mobile">Event</th><th class="text-end">Tickets</th><th class="text-end">Total</th><th>Status</th></tr></thead><tbody>
          @for (o of orders(); track o.id) {
            <tr (click)="openOrder(o)"><td><strong>{{ o.order_number }}</strong><small class="d-block text-muted-2">{{ o.created_at | date: 'medium' }} · {{ o.source }}</small></td><td>{{ o.buyer_name }}<small class="d-block text-muted-2">{{ o.buyer_email }}</small></td>
              <td class="in-hide-mobile">{{ o.event?.name }}</td><td class="text-end">{{ o.quantity }}</td><td class="text-end text-nowrap">{{ o.currency }} {{ o.total | number: '1.2-2' }}</td><td><app-status-badge [status]="o.status" /></td></tr>
          }
        </tbody></table></div>
      }
      <app-pagination [pagination]="pagination()" (pageChange)="page.set($event); load()" />
    </div>

    <app-drawer [open]="!!order()" [title]="order()?.order_number ?? ''" width="640px" (closed)="order.set(null)">
      @if (order(); as o) {
        <div class="d-flex gap-2 align-items-center mb-3"><app-status-badge [status]="o.status" /><span class="small text-muted-2">{{ o.buyer_name }} · {{ o.event?.name }}</span></div>
        @if (o.status === 'reserved' && o.reserved_until) { <div class="alert alert-warning small">Awaiting payment — reserved until {{ o.reserved_until | date: 'short' }}. Record the payment on invoice {{ o.invoice?.invoice_number }} to issue the tickets.</div> }
        @if (o.invoice) { <p class="small">Invoice <strong>{{ o.invoice.invoice_number }}</strong> · <app-status-badge [status]="o.invoice.status" /> · balance {{ o.invoice.balance_due | number: '1.2-2' }}</p> }
        <ul class="list-group">
          @for (t of o.tickets ?? []; track t.id) {
            <li class="list-group-item d-flex justify-content-between align-items-center"><span><strong>{{ t.ticket_number }}</strong> · {{ t.ticket_type_name }}<small class="d-block text-muted-2">{{ t.attendee_name }}@if (t.checked_in_at) { · in at {{ t.checked_in_at.slice(11, 16) }} }</small></span>
              <span class="d-flex gap-2 align-items-center"><app-status-badge [status]="t.status" />@if (['issued', 'checked_in'].includes(t.status)) { <button class="btn btn-sm btn-outline-secondary" (click)="pdf(t)" aria-label="Download ticket"><i class="bi bi-file-pdf"></i></button> }</span></li>
          }
        </ul>
      }
      <div drawer-footer>
        @if (order(); as o) { @if (canRefund && ['reserved', 'paid'].includes(o.status)) { <button class="btn btn-outline-danger" [disabled]="busy()" (click)="cancel(o)">{{ o.status === 'paid' ? 'Cancel & refund' : 'Cancel reservation' }}</button> } }
      </div>
    </app-drawer>

    <app-drawer [open]="sellOpen()" title="Sell tickets" width="560px" (closed)="sellOpen.set(false)">
      <label class="form-label" for="se">Event</label>
      <select id="se" class="form-select mb-3" [ngModel]="sellEvent()" (ngModelChange)="pickEvent($event)"><option value="" disabled>Select event</option>@for (e of events(); track e.id) { <option [value]="e.id">{{ e.name }} · {{ e.starts_at.slice(0, 10) }}</option> }</select>
      @for (t of types(); track t.id) {
        <div class="d-flex justify-content-between align-items-center border-bottom py-2"><span><strong>{{ t.name }}</strong><small class="d-block text-muted-2">{{ t.currency }} {{ t.price | number: '1.2-2' }}@if (t.remaining !== null) { · {{ t.remaining }} left }</small></span>
          <input type="number" min="0" [max]="t.max_per_order" class="form-control form-control-sm" style="width: 80px" [ngModel]="qty()[t.id] ?? 0" (ngModelChange)="setQty(t.id, $event)" [attr.aria-label]="'Quantity ' + t.name" /></div>
      }
      <label class="form-label mt-3" for="sc">Customer</label>
      <input class="form-control form-control-sm mb-1" placeholder="Search customers…" (input)="findCustomers($any($event.target).value)" aria-label="Search customers" />
      <select id="sc" class="form-select" [(ngModel)]="customerId"><option value="">Walk-in buyer (enter below)</option>@for (c of customers(); track c.id) { <option [value]="c.id">{{ c.display_name }}</option> }</select>
      @if (!customerId) { <div class="row g-2 mt-1"><div class="col-6"><input class="form-control" placeholder="Name" [(ngModel)]="buyer.name" aria-label="Buyer name" /></div><div class="col-6"><input type="email" class="form-control" placeholder="Email" [(ngModel)]="buyer.email" aria-label="Buyer email" /></div></div> }
      <label class="form-label mt-3" for="sp">Payment received now</label>
      <select id="sp" class="form-select" [(ngModel)]="paymentMethod"><option value="">Not yet — reserve and invoice</option>@for (m of methods(); track m.key) { <option [value]="m.key">{{ m.label }}</option> }</select>
      <div class="d-flex justify-content-between mt-3 fw-semibold"><span>Total</span><span>{{ sellTotal() | number: '1.2-2' }}</span></div>
      <div drawer-footer><button class="btn btn-primary" [disabled]="busy() || !sellEvent() || sellTotalQty() === 0 || (!customerId && (!buyer.name || !buyer.email))" (click)="sell()">Complete sale</button></div>
    </app-drawer>
  `,
})
export class TicketsPage {
  private readonly service = inject(EventsService);
  private readonly finance = inject(FinanceService);
  private readonly customersService = inject(CustomersService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly permissions = inject(PermissionService);
  protected readonly canSell = this.permissions.can('ticket.sell');
  protected readonly canRefund = this.permissions.can('ticket.refund');
  protected readonly canScan = this.permissions.can('ticket.scan');
  protected readonly orders = signal<TicketOrder[]>([]);
  protected readonly events = signal<IndawoEvent[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly page = signal(1);
  protected readonly eventFilter = signal('');
  protected readonly statusFilter = signal('');
  protected readonly order = signal<TicketOrder | null>(null);
  protected readonly sellOpen = signal(false);
  protected readonly sellEvent = signal('');
  protected readonly types = signal<TicketType[]>([]);
  protected readonly qty = signal<Record<string, number>>({});
  protected readonly customers = signal<Customer[]>([]);
  protected readonly methods = signal<PaymentMethod[]>([]);
  protected customerId = '';
  protected buyer = { name: '', email: '' };
  protected paymentMethod = '';
  protected readonly sellTotalQty = computed(() => Object.values(this.qty()).reduce((a, b) => a + (+b || 0), 0));
  protected readonly sellTotal = computed(() => this.types().reduce((sum, t) => sum + t.price * (this.qty()[t.id] || 0), 0));

  constructor() {
    this.service.list({ per_page: 100, upcoming: 1 }).subscribe({ next: (r) => this.events.set(r.items) });
    this.load();
  }

  protected load(): void {
    this.loading.set(true);
    this.service.orders({ page: this.page(), per_page: 25, event_id: this.eventFilter(), status: this.statusFilter() }).subscribe({
      next: (r) => { this.orders.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected openOrder(o: TicketOrder): void { this.service.order(o.id).subscribe({ next: (full) => this.order.set(full), error: (err) => this.toast.error(errorMessage(err)) }); }
  protected pdf(t: Ticket): void { this.service.ticketPdf(t).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }

  protected async cancel(o: TicketOrder): Promise<void> {
    const paid = o.status === 'paid';
    if (!(await this.confirm.ask({ title: paid ? 'Cancel and refund?' : 'Cancel reservation?', message: paid ? 'All tickets are cancelled, payments refunded and a credit note issued.' : 'The tickets are released for sale.', confirmLabel: 'Confirm', danger: true }))) return;
    this.busy.set(true);
    this.service.cancelOrder(o.id, paid ? 'Refunded by staff' : 'Reservation cancelled').subscribe({
      next: (r) => { this.busy.set(false); this.order.set(r); this.toast.success('Order updated.'); this.load(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected openSell(): void {
    this.sellOpen.set(true);
    this.qty.set({});
    this.customerId = '';
    this.buyer = { name: '', email: '' };
    this.findCustomers();
    if (!this.methods().length) this.finance.methods().subscribe({ next: (m) => this.methods.set(m) });
  }

  protected pickEvent(id: string): void {
    this.sellEvent.set(id);
    this.qty.set({});
    this.service.ticketTypes(id).subscribe({ next: (t) => this.types.set(t.filter((x) => x.status === 'active')), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected setQty(id: string, value: number): void { this.qty.update((q) => ({ ...q, [id]: Math.max(0, +value || 0) })); }
  protected findCustomers(term = ''): void { this.customersService.list({ per_page: 20, search: term, status: 'active' }).subscribe({ next: (r) => this.customers.set(r.items) }); }

  protected sell(): void {
    const items = Object.entries(this.qty()).filter(([, q]) => q > 0).map(([ticket_type_id, quantity]) => ({ ticket_type_id, quantity }));
    this.busy.set(true);
    this.service.sell({
      event_id: this.sellEvent(), items, ...(this.customerId ? { customer_id: this.customerId } : { buyer: this.buyer }),
      ...(this.paymentMethod ? { payment: { provider: this.paymentMethod } } : {}), idempotency_key: idempotencyKey('box'),
    }).subscribe({
      next: (o) => { this.busy.set(false); this.sellOpen.set(false); this.toast.success(o.status === 'paid' ? 'Tickets issued.' : 'Tickets reserved — awaiting payment.'); this.load(); this.order.set(o); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }
}
