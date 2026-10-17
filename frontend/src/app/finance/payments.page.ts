import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { Pagination } from '../core/models/api.models';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { FinanceService, Payment, idempotencyKey } from './finance.service';

/** Payment ledger with a review queue for uploaded proofs of payment. */
@Component({
  selector: 'app-payments-page',
  imports: [DatePipe, DecimalPipe, FormsModule, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Payments" subtitle="Receipts, proof-of-payment review and refunds." [breadcrumbs]="[{ label: 'Finance', link: '/finance' }, { label: 'Payments' }]" />
    <nav class="in-tabs" aria-label="Payment filters">
      @for (f of filters; track f.value) {
        <button [class.active]="status() === f.value" (click)="filter(f.value)"><i class="bi" [class]="f.icon"></i>{{ f.label }}</button>
      }
    </nav>
    <div class="card border-0">
      @if (loading()) { <app-table-skeleton [rows]="6" [cols]="6" /> }
      @else if (!payments().length) { <app-empty-state icon="bi-credit-card-2-front" title="No payments" message="Payments recorded at the desk or submitted by customers appear here." /> }
      @else {
        <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Payment</th><th>Customer</th><th class="in-hide-mobile">Invoice</th><th class="in-hide-mobile">Method</th><th class="text-end">Amount</th><th>Status</th></tr></thead><tbody>
          @for (p of payments(); track p.id) {
            <tr (click)="open(p)"><td><strong>{{ p.payment_number }}</strong><small class="d-block text-muted-2">{{ (p.received_at ?? p.created_at) | date: 'mediumDate' }}@if (p.channel === 'customer') { · online }</small></td>
              <td>{{ p.customer?.display_name ?? '—' }}</td><td class="in-hide-mobile">{{ p.invoice?.invoice_number ?? 'Unallocated' }}</td><td class="in-hide-mobile">{{ p.provider_label }}</td>
              <td class="text-end text-nowrap">{{ p.currency }} {{ p.amount | number: '1.2-2' }}</td><td><app-status-badge [status]="p.status" />@if (p.has_proof) { <i class="bi bi-paperclip ms-1 text-muted-2" title="Proof attached"></i> }</td></tr>
          }
        </tbody></table></div>
      }
      <app-pagination [pagination]="pagination()" (pageChange)="goTo($event)" />
    </div>

    <app-drawer [open]="!!selected()" [title]="selected()?.payment_number ?? ''" width="560px" (closed)="selected.set(null)">
      @if (selected(); as p) {
        <div class="d-flex align-items-center gap-2 mb-3"><app-status-badge [status]="p.status" /><span class="small text-muted-2">{{ p.provider_label }} · {{ p.channel === 'customer' ? 'submitted by customer' : 'recorded by staff' }}</span></div>
        <dl class="row small mb-0">
          <dt class="col-5 text-muted-2 fw-normal">Customer</dt><dd class="col-7">{{ p.customer?.display_name }}</dd>
          <dt class="col-5 text-muted-2 fw-normal">Amount</dt><dd class="col-7 fw-semibold">{{ p.currency }} {{ p.amount | number: '1.2-2' }}</dd>
          <dt class="col-5 text-muted-2 fw-normal">Invoice</dt><dd class="col-7">{{ p.invoice?.invoice_number ?? 'Unallocated credit' }}@if (p.invoice) { · balance {{ p.invoice.balance_due | number: '1.2-2' }} }</dd>
          @if (p.external_reference) { <dt class="col-5 text-muted-2 fw-normal">Reference</dt><dd class="col-7">{{ p.external_reference }}</dd> }
          @if (p.rejection_reason) { <dt class="col-5 text-muted-2 fw-normal">Rejected</dt><dd class="col-7 text-danger">{{ p.rejection_reason }}</dd> }
          @if (p.amount_refunded > 0) { <dt class="col-5 text-muted-2 fw-normal">Refunded</dt><dd class="col-7">{{ p.amount_refunded | number: '1.2-2' }}</dd> }
        </dl>
        @if (p.has_proof) { <button class="btn btn-sm btn-outline-secondary btn-icon mt-3" (click)="proof(p)"><i class="bi bi-paperclip"></i>Download proof of payment</button> }
        @if (p.receipt) { <button class="btn btn-sm btn-outline-secondary btn-icon mt-3 ms-2" (click)="receipt(p)"><i class="bi bi-file-pdf"></i>Receipt {{ p.receipt.receipt_number }}</button> }

        @if (canApprove && ['pending', 'awaiting_review'].includes(p.status)) {
          <div class="in-section-title">Review</div>
          <p class="small text-muted-2">Approve only once the money is visible in your account. Approval allocates the payment and issues a receipt.</p>
          <input class="form-control mb-2" [(ngModel)]="rejectReason" placeholder="Reason if rejecting (sent to the customer)" aria-label="Rejection reason" />
        }
        @if (canRefund && ['completed', 'partially_refunded'].includes(p.status)) {
          <div class="in-section-title">Refund</div>
          <div class="row g-2"><div class="col-4"><input type="number" min="0.01" step="0.01" class="form-control" [(ngModel)]="refund.amount" aria-label="Refund amount" /></div>
            <div class="col-8"><input class="form-control" [(ngModel)]="refund.reason" placeholder="Reason" aria-label="Refund reason" /></div></div>
          <button class="btn btn-outline-danger btn-sm mt-2" [disabled]="busy() || refund.amount <= 0 || refund.reason.length < 2" (click)="doRefund(p)">Record refund</button>
        }
        @if (p.refunds?.length) {
          <div class="in-section-title">Refunds</div>
          <ul class="list-group small">@for (r of p.refunds!; track r.id) { <li class="list-group-item d-flex justify-content-between"><span>{{ r.refund_number }} · {{ r.reason }}</span><strong>{{ r.amount | number: '1.2-2' }}</strong></li> }</ul>
        }
      }
      <div drawer-footer class="d-flex gap-2">
        @if (selected(); as p) {
          @if (canApprove && ['pending', 'awaiting_review'].includes(p.status)) {
            <button class="btn btn-outline-danger" [disabled]="busy() || rejectReason.length < 2" (click)="reject(p)">Reject</button>
            <button class="btn btn-success" [disabled]="busy()" (click)="approve(p)">Approve payment</button>
          }
        }
      </div>
    </app-drawer>
  `,
})
export class PaymentsPage {
  private readonly finance = inject(FinanceService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly permissions = inject(PermissionService);
  protected readonly canApprove = this.permissions.can('payment.approve');
  protected readonly canRefund = this.permissions.can('payment.refund');
  protected readonly filters = [
    { value: 'awaiting_review', label: 'To review', icon: 'bi-patch-question' }, { value: 'pending', label: 'Pending', icon: 'bi-hourglass' },
    { value: 'completed', label: 'Completed', icon: 'bi-check2-circle' }, { value: '', label: 'All', icon: 'bi-list' },
  ];
  protected readonly payments = signal<Payment[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly status = signal(this.canApprove ? 'awaiting_review' : '');
  protected readonly page = signal(1);
  protected readonly selected = signal<Payment | null>(null);
  protected rejectReason = '';
  protected refund = { amount: 0, reason: '' };

  constructor() { this.load(); }

  protected filter(status: string): void { this.status.set(status); this.page.set(1); this.load(); }
  protected goTo(page: number): void { this.page.set(page); this.load(); }

  private load(): void {
    this.loading.set(true);
    this.finance.payments({ page: this.page(), per_page: 25, status: this.status() }).subscribe({
      next: (r) => { this.payments.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected open(p: Payment): void {
    this.rejectReason = '';
    this.refund = { amount: 0, reason: '' };
    this.finance.payment(p.id).subscribe({ next: (full) => { this.selected.set(full); this.refund.amount = full.amount - full.amount_refunded; }, error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected proof(p: Payment): void { this.finance.proof(p).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }
  protected receipt(p: Payment): void { if (p.receipt) this.finance.receiptPdf(p.receipt).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }

  protected async approve(p: Payment): Promise<void> {
    if (!(await this.confirm.ask({ title: 'Approve payment?', message: `Confirm ${p.currency} ${p.amount.toFixed(2)} has been received.`, confirmLabel: 'Approve' }))) return;
    this.run(this.finance.approvePayment(p.id), 'Payment approved — receipt issued.', p.id);
  }

  protected reject(p: Payment): void { this.run(this.finance.rejectPayment(p.id, this.rejectReason), 'Payment rejected; the customer has been notified.', p.id); }

  protected async doRefund(p: Payment): Promise<void> {
    if (!(await this.confirm.ask({ title: 'Record refund?', message: `Record a refund of ${p.currency} ${this.refund.amount.toFixed(2)}. Make sure the money has been returned to the customer.`, confirmLabel: 'Record refund', danger: true }))) return;
    this.run(this.finance.refundPayment(p.id, this.refund.amount, this.refund.reason, idempotencyKey('refund')), 'Refund recorded.', p.id);
  }

  private run(request: Observable<unknown>, message: string, id: string): void {
    this.busy.set(true);
    request.subscribe({
      next: () => { this.busy.set(false); this.toast.success(message); this.load(); this.finance.payment(id).subscribe({ next: (full) => this.selected.set(full) }); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }
}
