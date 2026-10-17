import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { Pagination } from '../core/models/api.models';
import { ModuleService } from '../core/services/module.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { Booking, BookingsService } from '../bookings/bookings.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { CateringItem, CateringOrder, CateringService, DIETARY, DietaryRequirement, MEAL_TYPES, MealPackage, PRICING_TYPES, mealLabel } from './catering.service';

type Tab = 'orders' | 'packages';

@Component({
  selector: 'app-catering-page',
  imports: [DecimalPipe, FormsModule, RouterLink, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Catering" subtitle="Meal packages, catering orders and dietary requirements.">
      @if (canKitchen) { <a class="btn btn-outline-secondary btn-icon" routerLink="/catering/kitchen"><i class="bi bi-fire"></i>Kitchen</a> }
      @if (canManage && tab() === 'orders') { <button class="btn btn-primary btn-icon" (click)="newOrder()"><i class="bi bi-plus-lg"></i>New order</button> }
      @if (canManage && tab() === 'packages') { <button class="btn btn-primary btn-icon" (click)="editPackage()"><i class="bi bi-plus-lg"></i>New package</button> }
    </app-page-header>
    <nav class="in-tabs"><button [class.active]="tab() === 'orders'" (click)="setTab('orders')"><i class="bi bi-cup-hot"></i>Orders</button><button [class.active]="tab() === 'packages'" (click)="setTab('packages')"><i class="bi bi-box-seam"></i>Meal packages</button></nav>

    @if (tab() === 'orders') {
      <div class="card border-0">
        @if (loading()) { <app-table-skeleton [rows]="5" [cols]="5" /> }
        @else if (!orders().length) { <app-empty-state icon="bi-cup-hot" title="No catering orders" message="Add catering to a booking or event, e.g. Lunch × 100 guests." /> }
        @else {
          <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Order</th><th>Customer</th><th class="in-hide-mobile">Guests</th><th class="text-end">Total</th><th>Status</th></tr></thead><tbody>
            @for (o of orders(); track o.id) { <tr (click)="openOrder(o)"><td><strong>{{ o.title }}</strong><small class="d-block text-muted-2">{{ o.order_number }}</small></td><td>{{ o.customer?.display_name }}</td><td class="in-hide-mobile">{{ o.guest_count ?? '—' }}</td><td class="text-end text-nowrap">{{ o.currency }} {{ o.total | number: '1.2-2' }}</td><td><app-status-badge [status]="o.status" /></td></tr> }
          </tbody></table></div>
        }
        <app-pagination [pagination]="pagination()" (pageChange)="page.set($event); load()" />
      </div>
    } @else {
      <div class="row g-3">
        @for (p of packages(); track p.id) {
          <div class="col-md-6 col-xl-4"><div class="card h-100" role="button" tabindex="0" (click)="editPackage(p)" (keydown.enter)="editPackage(p)"><div class="card-body">
            <div class="d-flex justify-content-between"><span class="small-caps">{{ meal(p.meal_type) }}</span>@if (!p.active) { <span class="badge badge-soft bg-secondary">Inactive</span> }</div>
            <h3 class="h6 mt-1 mb-1">{{ p.name }}</h3><p class="small text-muted-2 mb-2">{{ p.description }}</p>
            <strong>{{ p.currency }} {{ p.price | number: '1.2-2' }}</strong> <span class="small text-muted-2">{{ p.pricing_type.replace('_', ' ') }}@if (p.minimum_quantity > 1) { · min {{ p.minimum_quantity }} }</span>
          </div></div></div>
        } @empty { <div class="col-12"><div class="card"><app-empty-state icon="bi-box-seam" title="No meal packages" message="Create packages such as Conference Lunch at M180 per person." /></div></div> }
      </div>
    }

    <app-drawer [open]="orderOpen()" [title]="order()?.order_number ?? 'New catering order'" width="900px" (closed)="orderOpen.set(false)">
      @if (order(); as o) { <div class="d-flex gap-2 align-items-center mb-3"><app-status-badge [status]="o.status" /><span class="small text-muted-2">{{ o.customer?.display_name }}</span></div> }
      <div class="row g-3 mb-3">
        @if (!order()) {
          <div class="col-md-6"><label class="form-label" for="cb">Booking</label><select id="cb" class="form-select" [(ngModel)]="draft.booking_id" (ngModelChange)="pickBooking($event)"><option value="" disabled>Select booking</option>@for (b of bookings(); track b.id) { <option [value]="b.id">{{ b.booking_number }} · {{ b.title }}</option> }</select></div>
        }
        <div class="col-md-4"><label class="form-label" for="ct">Title</label><input id="ct" class="form-control" [(ngModel)]="draft.title" [disabled]="!editable()" /></div>
        <div class="col-md-2"><label class="form-label" for="cg">Guests</label><input id="cg" type="number" min="1" class="form-control" [(ngModel)]="draft.guest_count" [disabled]="!editable()" /></div>
      </div>
      <div class="in-section-title">Meals</div>
      <div class="table-responsive border rounded"><table class="table in-lines"><thead><tr><th>Meal</th><th style="width: 140px">Date</th><th style="width: 100px">Time</th><th style="width: 90px">Qty</th><th class="in-hide-mobile">Price</th><th class="text-end">Total</th>@if (editable()) {<th></th>}</tr></thead><tbody>
        @for (item of items(); track $index; let i = $index) {
          <tr>
            <td>@if (editable()) {<select class="form-select form-select-sm" [ngModel]="item.meal_package_id ?? ''" (ngModelChange)="setPackage(i, $event)" aria-label="Package"><option value="">Custom meal…</option>@for (p of activePackages(); track p.id) { <option [value]="p.id">{{ p.name }}</option> }</select>
                @if (!item.meal_package_id) { <input class="form-control form-control-sm mt-1" placeholder="Description" [ngModel]="item.description" (ngModelChange)="patch(i, { description: $event })" aria-label="Description" /> }} @else { {{ item.description }} <small class="d-block text-muted-2">{{ meal(item.meal_type) }}</small> }</td>
            <td><input type="date" class="form-control form-control-sm" [ngModel]="item.service_date" (ngModelChange)="patch(i, { service_date: $event })" [disabled]="!editable()" aria-label="Date" /></td>
            <td><input type="time" class="form-control form-control-sm" [ngModel]="item.service_time?.slice(0, 5)" (ngModelChange)="patch(i, { service_time: $event })" [disabled]="!editable()" aria-label="Time" /></td>
            <td><input type="number" min="1" class="form-control form-control-sm" [ngModel]="item.quantity" (ngModelChange)="patch(i, { quantity: +$event })" [disabled]="!editable()" aria-label="Quantity" /></td>
            <td class="in-hide-mobile">@if (!item.meal_package_id && editable()) { <input type="number" min="0" step="0.01" class="form-control form-control-sm" [ngModel]="item.unit_price" (ngModelChange)="patch(i, { unit_price: +$event })" aria-label="Unit price" /> } @else { {{ priceLabel(item) }} }</td>
            <td class="text-end text-nowrap">{{ lineTotal(item) | number: '1.2-2' }}</td>
            @if (editable()) { <td><button class="btn btn-sm btn-link text-danger" (click)="removeItem(i)" aria-label="Remove meal"><i class="bi bi-x-lg"></i></button></td> }
          </tr>
        } @empty { <tr><td colspan="7" class="text-center text-muted-2 py-3">No meals yet.</td></tr> }
      </tbody></table></div>
      <div class="d-flex justify-content-between mt-2">@if (editable()) { <button class="btn btn-sm btn-outline-primary" (click)="addItem()"><i class="bi bi-plus-lg me-1"></i>Add meal</button> } @else { <span></span> }<strong>Estimated total {{ estimate() | number: '1.2-2' }}</strong></div>

      <div class="in-section-title">Dietary requirements</div>
      @for (d of dietary(); track $index; let i = $index) {
        <div class="row g-2 mb-1"><div class="col-5"><select class="form-select form-select-sm" [ngModel]="d.requirement" (ngModelChange)="patchDietary(i, { requirement: $event })" [disabled]="!editable()" aria-label="Requirement">@for (r of dietaryOptions; track r) { <option [value]="r">{{ r.replace('_', ' ') }}</option> }</select></div>
          <div class="col-2"><input type="number" min="1" class="form-control form-control-sm" [ngModel]="d.quantity" (ngModelChange)="patchDietary(i, { quantity: +$event })" [disabled]="!editable()" aria-label="Guests" /></div>
          <div class="col-4"><input class="form-control form-control-sm" placeholder="Notes (e.g. peanuts)" [ngModel]="d.notes" (ngModelChange)="patchDietary(i, { notes: $event })" [disabled]="!editable()" aria-label="Notes" /></div>
          @if (editable()) { <div class="col-1"><button class="btn btn-sm btn-link text-danger" (click)="removeDietary(i)" aria-label="Remove"><i class="bi bi-x-lg"></i></button></div> }</div>
      }
      @if (editable()) { <button class="btn btn-sm btn-outline-secondary" (click)="addDietary()">Add requirement</button> }
      <label class="form-label mt-3" for="kn">Kitchen notes</label><textarea id="kn" class="form-control" rows="2" [(ngModel)]="draft.kitchen_notes" [disabled]="!editable()"></textarea>

      <div drawer-footer class="d-flex flex-wrap gap-2">
        @if (order(); as o) {
          @if (o.status === 'draft' && canManage) { <button class="btn btn-outline-danger" [disabled]="busy()" (click)="transition('cancel')">Cancel</button><button class="btn btn-outline-primary" [disabled]="busy()" (click)="save()">Save</button><button class="btn btn-primary" [disabled]="busy()" (click)="transition('confirm')">Confirm order</button> }
          @if (o.status === 'confirmed' && canManage) { <button class="btn btn-outline-secondary" [disabled]="busy()" (click)="transition('reopen')">Edit (back to draft)</button><button class="btn btn-outline-danger" [disabled]="busy()" (click)="transition('cancel')">Cancel</button> }
          @if (['confirmed', 'in_preparation', 'completed'].includes(o.status) && canInvoice()) { <button class="btn btn-outline-primary" [disabled]="busy()" (click)="invoice()">Invoice separately</button> }
        } @else { <button class="btn btn-primary" [disabled]="busy() || !draft.booking_id || !items().length" (click)="save()">Create order</button> }
      </div>
    </app-drawer>

    <app-drawer [open]="packageOpen()" [title]="pkg.id ? 'Edit meal package' : 'New meal package'" width="520px" (closed)="packageOpen.set(false)">
      <div class="row g-3">
        <div class="col-12"><label class="form-label" for="pn">Name</label><input id="pn" class="form-control" [(ngModel)]="pkg.name" placeholder="Conference lunch" /></div>
        <div class="col-6"><label class="form-label" for="pm">Meal</label><select id="pm" class="form-select" [(ngModel)]="pkg.meal_type">@for (m of mealTypes; track m) { <option [value]="m">{{ meal(m) }}</option> }</select></div>
        <div class="col-6"><label class="form-label" for="pp">Pricing</label><select id="pp" class="form-select" [(ngModel)]="pkg.pricing_type">@for (p of pricingTypes; track p) { <option [value]="p">{{ p.replace('_', ' ') }}</option> }</select></div>
        <div class="col-6"><label class="form-label" for="ppr">Price</label><input id="ppr" type="number" min="0" step="0.01" class="form-control" [(ngModel)]="pkg.price" /></div>
        <div class="col-6"><label class="form-label" for="pmin">Minimum guests</label><input id="pmin" type="number" min="1" class="form-control" [(ngModel)]="pkg.minimum_quantity" /></div>
        <div class="col-12"><label class="form-label" for="pd">Description</label><textarea id="pd" class="form-control" rows="3" [(ngModel)]="pkg.description"></textarea></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="pa" [(ngModel)]="pkg.active" /><label class="form-check-label" for="pa">Available for new orders</label></div></div>
      </div>
      <div drawer-footer><button class="btn btn-primary" [disabled]="busy() || !pkg.name" (click)="savePackage()">Save package</button></div>
    </app-drawer>
  `,
})
export class CateringPage {
  private readonly service = inject(CateringService);
  private readonly bookingsService = inject(BookingsService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly permissions = inject(PermissionService);
  private readonly modules = inject(ModuleService);
  protected readonly canManage = this.permissions.can('catering.manage');
  protected readonly canKitchen = this.permissions.can('catering.kitchen');
  protected readonly canInvoice = computed(() => this.modules.isEnabled('finance') && this.permissions.can('finance.invoice.create'));
  protected readonly mealTypes = MEAL_TYPES;
  protected readonly pricingTypes = PRICING_TYPES;
  protected readonly dietaryOptions = DIETARY;
  protected readonly meal = mealLabel;
  protected readonly tab = signal<Tab>('orders');
  protected readonly orders = signal<CateringOrder[]>([]);
  protected readonly packages = signal<MealPackage[]>([]);
  protected readonly activePackages = computed(() => this.packages().filter((p) => !!p.active));
  protected readonly bookings = signal<Booking[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly page = signal(1);
  protected readonly order = signal<CateringOrder | null>(null);
  protected readonly orderOpen = signal(false);
  protected readonly packageOpen = signal(false);
  protected readonly items = signal<CateringItem[]>([]);
  protected readonly dietary = signal<DietaryRequirement[]>([]);
  protected readonly editable = computed(() => !this.order() || this.order()!.status === 'draft');
  protected readonly estimate = computed(() => this.items().reduce((sum, i) => sum + this.lineTotal(i), 0));
  protected draft = { booking_id: '', title: '', guest_count: null as number | null, kitchen_notes: '' };
  protected pkg = this.blankPackage();

  constructor() {
    this.service.packages().subscribe({ next: (p) => this.packages.set(p) });
    this.load();
  }

  protected setTab(tab: Tab): void { this.tab.set(tab); }

  protected load(): void {
    this.loading.set(true);
    this.service.orders({ page: this.page(), per_page: 25 }).subscribe({
      next: (r) => { this.orders.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected newOrder(): void {
    this.order.set(null);
    this.draft = { booking_id: '', title: '', guest_count: null, kitchen_notes: '' };
    this.items.set([]);
    this.dietary.set([]);
    this.bookingsService.list({ per_page: 100, sort: 'starts_at' }).subscribe({ next: (r) => this.bookings.set(r.items.filter((b) => !['cancelled', 'completed', 'draft'].includes(b.status))) });
    this.orderOpen.set(true);
  }

  protected pickBooking(id: string): void {
    const booking = this.bookings().find((b) => b.id === id);
    if (booking) {
      this.draft.title = this.draft.title || booking.title;
      this.draft.guest_count = this.draft.guest_count ?? booking.attendee_count;
    }
  }

  protected openOrder(o: CateringOrder): void {
    this.orderOpen.set(true);
    this.service.order(o.id).subscribe({ next: (full) => this.showOrder(full), error: (err) => this.toast.error(errorMessage(err)) });
  }

  private showOrder(o: CateringOrder): void {
    this.order.set(o);
    this.draft = { booking_id: o.booking_id ?? '', title: o.title, guest_count: o.guest_count, kitchen_notes: o.kitchen_notes ?? '' };
    this.items.set((o.items ?? []).map((i) => ({ ...i })));
    this.dietary.set((o.dietary_requirements ?? []).map((d) => ({ ...d })));
  }

  protected addItem(): void {
    const first = this.items()[0];
    this.items.update((items) => [...items, { meal_package_id: null, meal_type: 'custom', description: '', service_date: first?.service_date ?? new Date().toISOString().slice(0, 10), service_time: '13:00', quantity: this.draft.guest_count ?? 1, unit_price: 0, pricing_type: 'custom' }]);
  }
  protected removeItem(i: number): void { this.items.update((items) => items.filter((_, x) => x !== i)); }
  protected patch(i: number, change: Partial<CateringItem>): void { this.items.update((items) => items.map((item, x) => (x === i ? { ...item, ...change } : item))); }
  protected setPackage(i: number, id: string): void {
    const p = this.packages().find((x) => x.id === id);
    this.patch(i, p ? { meal_package_id: p.id, meal_type: p.meal_type, description: p.name, pricing_type: p.pricing_type, unit_price: p.price } : { meal_package_id: null, pricing_type: 'custom' });
  }
  protected priceLabel(item: CateringItem): string { return `${item.unit_price ?? 0} ${(item.pricing_type ?? '').replace('_', ' ')}`; }
  protected lineTotal(item: CateringItem): number {
    const price = item.unit_price ?? 0;
    return item.pricing_type === 'fixed' ? price : item.pricing_type === 'per_day' ? price * (item.days ?? 1) : price * (item.quantity || 0);
  }

  protected addDietary(): void { this.dietary.update((d) => [...d, { requirement: 'vegetarian', quantity: 1, notes: '' }]); }
  protected removeDietary(i: number): void { this.dietary.update((d) => d.filter((_, x) => x !== i)); }
  protected patchDietary(i: number, change: Partial<DietaryRequirement>): void { this.dietary.update((d) => d.map((r, x) => (x === i ? { ...r, ...change } : r))); }

  protected save(): void {
    const current = this.order();
    const input = {
      ...(current ? {} : { booking_id: this.draft.booking_id }), title: this.draft.title, guest_count: this.draft.guest_count, kitchen_notes: this.draft.kitchen_notes,
      items: this.items().map((i) => ({ meal_package_id: i.meal_package_id || null, meal_type: i.meal_type, description: i.description, service_date: i.service_date, service_time: i.service_time, quantity: i.quantity, days: i.days ?? 1, unit_price: i.unit_price, location: i.location })),
      dietary_requirements: this.dietary(),
    };
    this.run(current ? this.service.updateOrder(current.id, input) : this.service.createOrder(input), 'Catering order saved.', (o) => this.showOrder(o as CateringOrder));
  }

  protected async transition(action: 'confirm' | 'start' | 'complete' | 'cancel' | 'reopen'): Promise<void> {
    const o = this.order();
    if (!o) return;
    if (action === 'cancel' && !(await this.confirm.ask({ title: 'Cancel catering order?', message: 'It will be removed from the kitchen schedule and the booking invoice.', confirmLabel: 'Cancel order', danger: true }))) return;
    this.run(this.service.transition(o.id, action), 'Catering order updated.', (r) => this.showOrder(r as CateringOrder));
  }

  protected invoice(): void { const o = this.order(); if (o) this.run(this.service.invoice(o.id), 'Invoice created.', () => undefined); }

  protected editPackage(p?: MealPackage): void {
    this.pkg = p ? { id: p.id, name: p.name, description: p.description ?? '', meal_type: p.meal_type, pricing_type: p.pricing_type, price: p.price, minimum_quantity: p.minimum_quantity, active: !!p.active } : this.blankPackage();
    this.packageOpen.set(true);
  }

  protected savePackage(): void {
    const { id, ...input } = this.pkg;
    this.run(this.service.savePackage(input, id || undefined), 'Meal package saved.', () => { this.packageOpen.set(false); this.service.packages().subscribe({ next: (p) => this.packages.set(p) }); });
  }

  private run<T>(request: Observable<T>, message: string, after: (r: T) => void): void {
    this.busy.set(true);
    request.subscribe({ next: (r) => { this.busy.set(false); this.toast.success(message); after(r); this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }

  private blankPackage() { return { id: '', name: '', description: '', meal_type: 'lunch', pricing_type: 'per_person', price: 0, minimum_quantity: 1, active: true }; }
}
