import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Pagination } from '../core/models/api.models';
import { ToastService } from '../core/services/toast.service';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';
import { Commission, PlatformService, PlatformTenantRow, Promotion } from './platform.service';

const PROMO_TYPES = ['featured_tenant', 'featured_resource', 'homepage_spotlight', 'search_boost', 'featured_event'];

/** Super admin: marketplace commission ledger and paid promotions. */
@Component({
  selector: 'app-platform-monetisation',
  imports: [DatePipe, DecimalPipe, FormsModule, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Commissions & promotions" subtitle="Marketplace commission ledger and paid placements.">
      @if (tab() === 'promotions') { <button class="btn btn-primary btn-icon" (click)="editPromotion()"><i class="bi bi-plus-lg"></i>New promotion</button> }
    </app-page-header>
    <nav class="in-tabs"><button [class.active]="tab() === 'commissions'" (click)="tab.set('commissions'); loadCommissions()">Commissions</button><button [class.active]="tab() === 'promotions'" (click)="tab.set('promotions'); loadPromotions()">Promotions</button></nav>

    @if (tab() === 'commissions') {
      <section class="in-metrics">@for (s of summary(); track s.status + s.currency) { <article><span>{{ s.status }} ({{ s.count }})</span><strong>{{ s.currency }} {{ s.amount | number: '1.2-2' }}</strong></article> }</section>
      <div class="card border-0">
        <div class="card-header border-bottom d-flex flex-wrap gap-2 align-items-center">
          <select class="form-select form-select-sm" style="max-width: 180px" [ngModel]="status()" (ngModelChange)="status.set($event); loadCommissions()" aria-label="Status"><option value="">All statuses</option>@for (s of ['pending', 'earned', 'settled', 'waived', 'reversed']; track s) { <option [value]="s">{{ s }}</option> }</select>
          @if (selected().size) { <input class="form-control form-control-sm" style="max-width: 220px" [(ngModel)]="reference" placeholder="Settlement reference" aria-label="Settlement reference" /><button class="btn btn-sm btn-primary" [disabled]="!reference" (click)="settle()">Settle {{ selected().size }} selected</button> }
        </div>
        @if (!commissions().length) { <app-empty-state icon="bi-cash-stack" title="No commissions" message="Commissions are created when marketplace bookings are confirmed." /> }
        @else {
          <div class="table-responsive"><table class="table"><thead><tr><th></th><th>Organisation</th><th>Reference</th><th class="in-hide-mobile">Source</th><th class="text-end">Gross</th><th class="text-end">Commission</th><th>Status</th><th></th></tr></thead><tbody>
            @for (c of commissions(); track c.id) {
              <tr><td>@if (c.status === 'earned') { <input class="form-check-input" type="checkbox" [checked]="selected().has(c.id)" (change)="toggle(c.id)" [attr.aria-label]="'Select ' + c.reference" /> }</td>
                <td>{{ c.tenant_name }}</td><td>{{ c.reference }}<small class="d-block text-muted-2">{{ c.created_at | date: 'mediumDate' }}</small></td><td class="in-hide-mobile">{{ c.booking_source.replace('_', ' ') }}</td>
                <td class="text-end">{{ c.gross_amount | number: '1.2-2' }}</td><td class="text-end">{{ c.currency }} {{ (+c.commission_amount) + (+c.platform_fee) | number: '1.2-2' }}<small class="d-block text-muted-2">{{ c.commission_percentage }}%</small></td>
                <td><app-status-badge [status]="c.status" />@if (c.settlement_reference) { <small class="d-block text-muted-2">{{ c.settlement_reference }}</small> }</td>
                <td>@if (['pending', 'earned'].includes(c.status)) { <button class="btn btn-sm btn-link" (click)="waive(c)">Waive</button> }</td></tr>
            }
          </tbody></table></div>
        }
        <app-pagination [pagination]="pagination()" (pageChange)="page.set($event); loadCommissions()" />
      </div>
    } @else {
      <div class="card border-0">
        @if (!promotions().length) { <app-empty-state icon="bi-stars" title="No promotions" message="Sell featured listings, homepage spotlights and search boosts to organisations." /> }
        @else {
          <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Organisation</th><th>Type</th><th class="in-hide-mobile">Window</th><th class="text-end">Price</th><th>Payment</th><th>Status</th></tr></thead><tbody>
            @for (p of promotions(); track p.id) {
              <tr (click)="editPromotion(p)"><td>{{ p.tenant_name }}<small class="d-block text-muted-2">{{ p.title }}</small></td><td>{{ p.promotion_type.replace('_', ' ') }}</td>
                <td class="in-hide-mobile small">{{ p.starts_at?.slice(0, 10) ?? 'now' }} → {{ p.ends_at?.slice(0, 10) ?? 'open' }}</td><td class="text-end">{{ p.currency }} {{ p.price | number: '1.2-2' }}</td>
                <td><app-status-badge [status]="p.payment_status" /></td><td><app-status-badge [status]="p.status" /></td></tr>
            }
          </tbody></table></div>
        }
      </div>
    }

    <app-drawer [open]="promoOpen()" [title]="promo.id ? 'Edit promotion' : 'New promotion'" width="560px" (closed)="promoOpen.set(false)">
      <div class="row g-3">
        @if (!promo.id) { <div class="col-12"><label class="form-label" for="pt">Organisation</label><select id="pt" class="form-select" [(ngModel)]="promo.tenant_id"><option value="" disabled>Select organisation</option>@for (t of tenants(); track t.id) { <option [value]="t.id">{{ t.name }}</option> }</select></div> }
        <div class="col-md-6"><label class="form-label" for="pty">Type</label><select id="pty" class="form-select" [(ngModel)]="promo.promotion_type">@for (t of promoTypes; track t) { <option [value]="t">{{ t.replace('_', ' ') }}</option> }</select></div>
        <div class="col-md-6"><label class="form-label" for="ptitle">Title</label><input id="ptitle" class="form-control" [(ngModel)]="promo.title" /></div>
        @if (promo.promotion_type === 'featured_resource') { <div class="col-12"><label class="form-label" for="pres">Resource ID</label><input id="pres" class="form-control" [(ngModel)]="promo.resource_id" placeholder="Listing UUID" /></div> }
        @if (promo.promotion_type === 'featured_event') { <div class="col-12"><label class="form-label" for="pev">Event ID</label><input id="pev" class="form-control" [(ngModel)]="promo.event_id" placeholder="Event UUID" /></div> }
        <div class="col-md-6"><label class="form-label" for="ps">Starts</label><input id="ps" type="datetime-local" class="form-control" [(ngModel)]="promo.starts_at" /></div>
        <div class="col-md-6"><label class="form-label" for="pe">Ends</label><input id="pe" type="datetime-local" class="form-control" [(ngModel)]="promo.ends_at" /></div>
        <div class="col-md-4"><label class="form-label" for="pp">Priority</label><input id="pp" type="number" class="form-control" [(ngModel)]="promo.priority" /></div>
        <div class="col-md-4"><label class="form-label" for="pst">Status</label><select id="pst" class="form-select" [(ngModel)]="promo.status">@for (s of ['draft', 'scheduled', 'active', 'paused', 'expired']; track s) { <option [value]="s">{{ s }}</option> }</select></div>
        <div class="col-md-4"><label class="form-label" for="ppay">Payment</label><select id="ppay" class="form-select" [(ngModel)]="promo.payment_status"><option value="unpaid">Unpaid</option><option value="paid">Paid</option><option value="waived">Waived</option></select></div>
        <div class="col-md-4"><label class="form-label" for="ppr">Price</label><input id="ppr" type="number" min="0" step="0.01" class="form-control" [(ngModel)]="promo.price" /></div>
        <div class="col-md-3"><label class="form-label" for="pcur">Currency</label><input id="pcur" class="form-control" maxlength="3" [(ngModel)]="promo.currency" /></div>
        <div class="col-md-5"><label class="form-label" for="pbr">Billing reference</label><input id="pbr" class="form-control" [(ngModel)]="promo.billing_reference" /></div>
      </div>
      <div drawer-footer class="d-flex gap-2">@if (promo.id) { <button class="btn btn-outline-danger" (click)="deletePromotion()">Delete</button> }<button class="btn btn-primary" [disabled]="busy() || (!promo.id && !promo.tenant_id)" (click)="savePromotion()">Save</button></div>
    </app-drawer>
  `,
})
export class PlatformMonetisationPage {
  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  protected readonly promoTypes = PROMO_TYPES;
  protected readonly tab = signal<'commissions' | 'promotions'>('commissions');
  protected readonly commissions = signal<Commission[]>([]);
  protected readonly summary = signal<{ status: string; currency: string; amount: number; count: number }[]>([]);
  protected readonly promotions = signal<Promotion[]>([]);
  protected readonly tenants = signal<PlatformTenantRow[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly status = signal('earned');
  protected readonly page = signal(1);
  protected readonly selected = signal(new Set<string>());
  protected readonly busy = signal(false);
  protected readonly promoOpen = signal(false);
  protected readonly selectedCount = computed(() => this.selected().size);
  protected reference = '';
  protected promo = this.blank();

  constructor() { this.loadCommissions(); }

  protected loadCommissions(): void {
    this.platform.commissions({ page: this.page(), per_page: 50, status: this.status() }).subscribe({
      next: (r) => { this.commissions.set(r.items); this.pagination.set(r.pagination); this.selected.set(new Set()); },
      error: (err) => this.toast.error(errorMessage(err)),
    });
    this.platform.dashboard().subscribe({ next: (d) => this.summary.set([...d.commission_pending, ...d.commission_earned]) });
  }

  protected toggle(id: string): void { this.selected.update((s) => { const next = new Set(s); next.has(id) ? next.delete(id) : next.add(id); return next; }); }

  protected settle(): void {
    this.platform.settleCommissions([...this.selected()], this.reference).subscribe({
      next: (r) => { this.toast.success(`${r.settled} commission(s) settled.`); this.reference = ''; this.loadCommissions(); },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }

  protected waive(c: Commission): void {
    const note = prompt('Reason for waiving this commission?');
    if (!note || note.trim().length < 2) return;
    this.platform.waiveCommission(c.id, note).subscribe({ next: () => { this.toast.success('Commission waived.'); this.loadCommissions(); }, error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected loadPromotions(): void {
    this.platform.promotions().subscribe({ next: (p) => this.promotions.set(p), error: (err) => this.toast.error(errorMessage(err)) });
    if (!this.tenants().length) this.platform.tenants({ per_page: 100 }).subscribe({ next: (r) => this.tenants.set(r.items) });
  }

  protected editPromotion(p?: Promotion): void {
    this.promo = p ? { id: p.id, tenant_id: p.tenant_id, title: p.title ?? '', promotion_type: p.promotion_type, resource_id: p.resource_id ?? '', event_id: p.event_id ?? '',
      starts_at: p.starts_at?.replace(' ', 'T').slice(0, 16) ?? '', ends_at: p.ends_at?.replace(' ', 'T').slice(0, 16) ?? '', priority: p.priority, status: p.status,
      payment_status: p.payment_status, price: p.price, currency: p.currency, billing_reference: p.billing_reference ?? '' } : this.blank();
    if (!this.tenants().length) this.platform.tenants({ per_page: 100 }).subscribe({ next: (r) => this.tenants.set(r.items) });
    this.promoOpen.set(true);
  }

  protected savePromotion(): void {
    const { id, ...input } = this.promo;
    const body: Record<string, unknown> = { ...input, starts_at: input.starts_at.replace('T', ' ') || null, ends_at: input.ends_at.replace('T', ' ') || null, resource_id: input.resource_id || null, event_id: input.event_id || null };
    this.busy.set(true);
    this.platform.savePromotion(body, id || undefined).subscribe({
      next: () => { this.busy.set(false); this.promoOpen.set(false); this.toast.success('Promotion saved.'); this.loadPromotions(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected deletePromotion(): void {
    if (!this.promo.id || !confirm('Delete this promotion?')) return;
    this.platform.deletePromotion(this.promo.id).subscribe({ next: () => { this.promoOpen.set(false); this.toast.success('Promotion deleted.'); this.loadPromotions(); }, error: (err) => this.toast.error(errorMessage(err)) });
  }

  private blank() {
    return { id: '', tenant_id: '', title: '', promotion_type: 'featured_tenant', resource_id: '', event_id: '', starts_at: '', ends_at: '', priority: 1, status: 'active', payment_status: 'unpaid', price: 0, currency: 'USD', billing_reference: '' };
  }
}
