import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Observable, Subject, debounceTime } from 'rxjs';
import { Pagination } from '../core/models/api.models';
import { PermissionService } from '../core/services/permission.service';
import { ModuleService } from '../core/services/module.service';
import { ToastService } from '../core/services/toast.service';
import { Customer, CustomersService } from '../customers/customers.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { FinanceService, FinanceSettings, FinanceSummary, Invoice, LineInput, PaymentMethod, Quotation, idempotencyKey } from './finance.service';
import { LineEditorComponent } from './line-editor.component';

type Tab = 'quotations' | 'invoices';

/** Quotations and invoices: list, edit, send, accept, convert, issue and record payments. */
@Component({
  selector: 'app-finance-page',
  imports: [DecimalPipe, FormsModule, RouterLink, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent, LineEditorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './finance.page.html',
  styleUrl: './finance.page.scss',
})
export class FinancePage {
  private readonly finance = inject(FinanceService);
  private readonly customersService = inject(CustomersService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly router = inject(Router);
  protected readonly permissions = inject(PermissionService);
  protected readonly modules = inject(ModuleService);

  protected readonly tab = signal<Tab>((inject(ActivatedRoute).snapshot.data['tab'] as Tab) ?? 'quotations');
  protected readonly summary = signal<FinanceSummary | null>(null);
  protected readonly settings = signal<FinanceSettings | null>(null);
  protected readonly quotations = signal<Quotation[]>([]);
  protected readonly invoices = signal<Invoice[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly page = signal(1);
  protected readonly status = signal('');
  protected readonly search = signal('');
  private readonly searchInput = new Subject<string>();

  // drawers
  protected readonly quote = signal<Quotation | null>(null);
  protected readonly quoteOpen = signal(false);
  protected readonly invoice = signal<Invoice | null>(null);
  protected readonly invoiceOpen = signal(false);
  protected readonly lines = signal<LineInput[]>([]);
  protected readonly customers = signal<Customer[]>([]);
  protected readonly methods = signal<PaymentMethod[]>([]);
  protected draft = { customer_id: '', title: '', valid_until: '', notes: '', terms: '', due_date: '' };
  protected payment = { provider: 'cash', amount: 0, external_reference: '' };
  protected credit = { amount: 0, reason: '' };

  protected readonly canQuote = this.permissions.can('finance.quotation.manage');
  protected readonly canInvoice = this.permissions.can('finance.invoice.create');
  protected readonly canManageInvoices = this.permissions.can('finance.invoice.manage');
  protected readonly canRefund = this.permissions.can('finance.refund');
  protected readonly canRecordPayment = computed(() => this.modules.isEnabled('payments') && this.permissions.can('payment.record'));
  protected readonly quoteEditable = computed(() => !this.quote() || this.quote()!.status === 'draft');
  protected readonly invoiceEditable = computed(() => !this.invoice() || this.invoice()!.status === 'draft');

  constructor() {
    this.searchInput.pipe(debounceTime(300), takeUntilDestroyed()).subscribe((term) => { this.search.set(term); this.page.set(1); this.load(); });
    this.finance.summary().subscribe({ next: (s) => this.summary.set(s), error: () => undefined });
    if (this.permissions.can('finance.settings.manage')) {
      this.finance.financeSettings().subscribe({ next: (s) => this.settings.set(s), error: () => undefined });
    }
    if (this.canRecordPayment()) {
      this.finance.methods().subscribe({ next: (m) => this.methods.set(m), error: () => undefined });
    }
    this.load();
  }

  protected setTab(tab: Tab): void {
    this.tab.set(tab);
    this.status.set('');
    this.page.set(1);
    this.router.navigate([tab === 'quotations' ? '/finance/quotations' : '/finance/invoices'], { replaceUrl: true });
    this.load();
  }
  protected onSearch(value: string): void { this.searchInput.next(value); }
  /** Summary cards open the matching filtered list. */
  protected showList(tab: Tab, status: string): void {
    if (this.tab() !== tab) {
      this.tab.set(tab);
      this.router.navigate([tab === 'quotations' ? '/finance/quotations' : '/finance/invoices'], { replaceUrl: true });
    }
    this.filter(status);
  }

  /** Change in invoicing against the same point last month, e.g. +12; null when there is nothing to compare. */
  protected trend(s: FinanceSummary): number | null {
    return s.issued_last_month_to_date > 0 ? Math.round(((s.issued_this_month - s.issued_last_month_to_date) / s.issued_last_month_to_date) * 100) : null;
  }

  protected collectedShare(s: FinanceSummary): number {
    return s.issued_this_month > 0 && s.collected_this_month !== null ? Math.min(100, Math.round((s.collected_this_month / s.issued_this_month) * 100)) : 0;
  }

  protected filter(status: string): void { this.status.set(status); this.page.set(1); this.load(); }
  protected goTo(page: number): void { this.page.set(page); this.load(); }

  private load(): void {
    this.loading.set(true);
    // "outstanding" is every unpaid invoice (issued, partly paid or overdue).
    const query = this.status() === 'outstanding'
      ? { page: this.page(), per_page: 25, search: this.search(), outstanding: 1 }
      : { page: this.page(), per_page: 25, search: this.search(), status: this.status() };
    const done = { error: (err: unknown) => { this.loading.set(false); this.toast.error(errorMessage(err)); } };
    if (this.tab() === 'quotations') {
      this.finance.quotations(query).subscribe({ ...done, next: (r) => { this.quotations.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); } });
    } else {
      this.finance.invoices(query).subscribe({ ...done, next: (r) => { this.invoices.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); } });
    }
  }

  protected findCustomers(term = ''): void {
    this.customersService.list({ per_page: 25, search: term, status: 'active' }).subscribe({ next: (r) => this.customers.set(r.items), error: () => undefined });
  }

  // ---- Quotations ----------------------------------------------------

  protected newQuote(): void {
    this.quote.set(null);
    this.draft = { customer_id: '', title: '', valid_until: '', notes: '', terms: '', due_date: '' };
    this.lines.set([{ item_type: 'custom', description: '', quantity: 1, unit_price: 0, discount: 0, tax_rate: null }]);
    this.findCustomers();
    this.quoteOpen.set(true);
  }

  protected openQuote(q: Quotation): void {
    this.quoteOpen.set(true);
    this.finance.quotation(q.id).subscribe({ next: (full) => this.showQuote(full), error: (err) => this.toast.error(errorMessage(err)) });
  }

  private showQuote(q: Quotation): void {
    this.quote.set(q);
    this.draft = { customer_id: q.customer_id, title: q.title, valid_until: q.valid_until ?? '', notes: q.notes ?? '', terms: q.terms ?? '', due_date: '' };
    this.lines.set((q.items ?? []).map((l) => ({ ...l })));
    this.customers.set(q.customer ? [q.customer] : []);
  }

  protected saveQuote(): void {
    const current = this.quote();
    const input = { ...(current ? {} : { customer_id: this.draft.customer_id }), title: this.draft.title, valid_until: this.draft.valid_until || null, notes: this.draft.notes, terms: this.draft.terms, items: this.lines() };
    this.run(current ? this.finance.updateQuotation(current.id, input) : this.finance.createQuotation(input), current ? 'Quotation saved.' : 'Quotation created.', (q) => this.showQuote(q as Quotation));
  }

  protected async quoteAction(action: 'send' | 'revise' | 'accept' | 'reject' | 'cancel'): Promise<void> {
    const q = this.quote();
    if (!q) return;
    const prompts: Partial<Record<typeof action, { title: string; message: string; danger?: boolean }>> = {
      send: { title: 'Send quotation?', message: `Version ${q.current_version} is locked once sent. You can revise it later as a new version.` },
      accept: { title: 'Record acceptance?', message: 'Mark this quotation as accepted on behalf of the customer. An invoice may be created automatically.' },
      cancel: { title: 'Cancel quotation?', message: 'The customer will no longer be able to accept it.', danger: true },
    };
    const prompt = prompts[action];
    if (prompt && !(await this.confirm.ask({ ...prompt, confirmLabel: action[0].toUpperCase() + action.slice(1) }))) return;
    this.run(this.finance.quotationAction(q.id, action), 'Quotation updated.', (r) => this.showQuote(r as Quotation));
  }

  protected convert(to: 'invoice' | 'booking'): void {
    const q = this.quote();
    if (!q) return;
    this.run(this.finance.convertQuotation(q.id, to), to === 'invoice' ? 'Invoice ready.' : 'Booking created.', () => this.openQuote(q));
  }

  protected quotePdf(): void { const q = this.quote(); if (q) this.finance.quotationPdf(q).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }

  // ---- Invoices ------------------------------------------------------

  protected newInvoice(): void {
    this.invoice.set(null);
    this.draft = { customer_id: '', title: '', valid_until: '', notes: '', terms: '', due_date: '' };
    this.lines.set([{ item_type: 'custom', description: '', quantity: 1, unit_price: 0, discount: 0, tax_rate: null }]);
    this.findCustomers();
    this.invoiceOpen.set(true);
  }

  protected openInvoice(id: string): void {
    this.invoiceOpen.set(true);
    this.quoteOpen.set(false);
    this.finance.invoice(id).subscribe({ next: (full) => this.showInvoice(full), error: (err) => this.toast.error(errorMessage(err)) });
  }

  private showInvoice(i: Invoice): void {
    this.invoice.set(i);
    this.draft = { ...this.draft, customer_id: i.customer_id, notes: i.notes ?? '', due_date: i.due_date ?? '' };
    this.lines.set((i.items ?? []).map((l) => ({ ...l })));
    const outstanding = i.deposit_outstanding > 0 ? i.deposit_outstanding : i.balance_due;
    this.payment = { provider: this.methods()[0]?.key ?? 'cash', amount: outstanding, external_reference: '' };
    this.credit = { amount: 0, reason: '' };
  }

  protected saveInvoice(): void {
    const current = this.invoice();
    const input = { customer_id: this.draft.customer_id, notes: this.draft.notes, due_date: this.draft.due_date || null, items: this.lines() };
    this.run(current ? this.finance.updateInvoice(current.id, input) : this.finance.createInvoice(input), 'Invoice saved.', (i) => this.showInvoice(i as Invoice));
  }

  protected issue(): void { const i = this.invoice(); if (i) this.run(this.finance.issueInvoice(i.id), 'Invoice issued.', (r) => this.showInvoice(r as Invoice)); }

  protected async cancelInvoice(): Promise<void> {
    const i = this.invoice();
    if (!i || !(await this.confirm.ask({ title: 'Cancel invoice?', message: 'Cancelled invoices are kept for audit but no longer count as revenue.', confirmLabel: 'Cancel invoice', danger: true }))) return;
    this.run(this.finance.cancelInvoice(i.id, 'Cancelled by staff'), 'Invoice cancelled.', (r) => this.showInvoice(r as Invoice));
  }

  protected recordPayment(): void {
    const i = this.invoice();
    if (!i || this.payment.amount <= 0) return;
    this.run(this.finance.recordPayment({ invoice_id: i.id, provider: this.payment.provider, amount: this.payment.amount, external_reference: this.payment.external_reference || undefined, idempotency_key: idempotencyKey('desk') }),
      'Payment recorded — receipt issued.', () => this.openInvoice(i.id));
  }

  protected issueCredit(): void {
    const i = this.invoice();
    if (!i || this.credit.amount <= 0 || this.credit.reason.trim().length < 2) return;
    this.run(this.finance.creditNote(i.id, this.credit.amount, this.credit.reason), 'Credit note issued.', () => this.openInvoice(i.id));
  }

  protected invoicePdf(): void { const i = this.invoice(); if (i) this.finance.invoicePdf(i).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }

  private run<T>(request: Observable<T>, message: string, after: (result: T) => void): void {
    this.busy.set(true);
    request.subscribe({
      next: (result) => { this.busy.set(false); this.toast.success(message); after(result); this.load(); this.finance.summary().subscribe({ next: (s) => this.summary.set(s), error: () => undefined }); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }
}
