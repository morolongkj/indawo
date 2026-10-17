import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/services/api.service';
import { ToastService } from '../core/services/toast.service';
import { DrawerComponent } from '../shared/components/drawer.component';
import { errorMessage } from '../shared/utils/form-errors';

interface Component_ { component_type: string; description: string; quantity: number; }
interface BookingPackage { id: string; name: string; description: string | null; package_type: string; pricing_type: string; price: number; currency: string; minimum_quantity: number; is_public: number; active: number; components: Component_[]; }

/** Reusable packages (Wedding, Conference, Retreat) added to quotations at a server-side price. */
@Component({
  selector: 'app-booking-packages',
  imports: [DecimalPipe, FormsModule, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">Booking packages <button class="btn btn-sm btn-primary" (click)="edit()">New package</button></div>
      <div class="list-group list-group-flush">
        @for (p of packages(); track p.id) {
          <button class="list-group-item list-group-item-action d-flex justify-content-between" (click)="edit(p)"><span><strong>{{ p.name }}</strong><small class="d-block text-muted-2">{{ p.package_type.replace('_', ' ') }} · {{ p.components.length }} component(s)</small></span><span>{{ p.currency }} {{ p.price | number: '1.2-2' }} <small class="text-muted-2">{{ p.pricing_type.replace('_', ' ') }}</small></span></button>
        } @empty { <div class="p-4 text-center text-muted-2 small">No packages yet. Example: Conference Package — hall, tea, lunch and AV at M450 per person.</div> }
      </div>
    </div>
    <app-drawer [open]="open()" [title]="draft.id ? 'Edit package' : 'New package'" width="620px" (closed)="open.set(false)">
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label" for="bn">Name</label><input id="bn" class="form-control" [(ngModel)]="draft.name" /></div>
        <div class="col-md-4"><label class="form-label" for="bt">Type</label><select id="bt" class="form-select" [(ngModel)]="draft.package_type">@for (t of ['wedding', 'conference', 'corporate_retreat', 'accommodation', 'celebration', 'other']; track t) { <option [value]="t">{{ t.replace('_', ' ') }}</option> }</select></div>
        <div class="col-md-4"><label class="form-label" for="bp">Pricing</label><select id="bp" class="form-select" [(ngModel)]="draft.pricing_type">@for (t of ['fixed', 'per_person', 'per_hour', 'per_day', 'per_night']; track t) { <option [value]="t">{{ t.replace('_', ' ') }}</option> }</select></div>
        <div class="col-md-4"><label class="form-label" for="bpr">Price</label><input id="bpr" type="number" min="0" step="0.01" class="form-control" [(ngModel)]="draft.price" /></div>
        <div class="col-md-4"><label class="form-label" for="bm">Minimum quantity</label><input id="bm" type="number" min="1" class="form-control" [(ngModel)]="draft.minimum_quantity" /></div>
        <div class="col-12"><label class="form-label" for="bd">Description</label><textarea id="bd" class="form-control" rows="2" [(ngModel)]="draft.description"></textarea></div>
        <div class="col-12"><div class="in-section-title mt-0">Included</div>
          @for (c of draft.components; track $index; let i = $index) {
            <div class="row g-2 mb-1"><div class="col-4"><select class="form-select form-select-sm" [(ngModel)]="c.component_type" aria-label="Component type">@for (t of ['resource', 'room_type', 'meal_package', 'equipment', 'service', 'extra']; track t) { <option [value]="t">{{ t.replace('_', ' ') }}</option> }</select></div>
              <div class="col-5"><input class="form-control form-control-sm" [(ngModel)]="c.description" placeholder="Main hall (full day)" aria-label="Description" /></div>
              <div class="col-2"><input type="number" min="1" class="form-control form-control-sm" [(ngModel)]="c.quantity" aria-label="Quantity" /></div>
              <div class="col-1"><button class="btn btn-sm btn-link text-danger" (click)="draft.components.splice(i, 1)" aria-label="Remove"><i class="bi bi-x-lg"></i></button></div></div>
          }
          <button class="btn btn-sm btn-outline-secondary" (click)="draft.components.push({ component_type: 'service', description: '', quantity: 1 })">Add component</button></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="ba" [(ngModel)]="draft.active" /><label class="form-check-label" for="ba">Active</label></div><div class="form-check"><input class="form-check-input" type="checkbox" id="bpub" [(ngModel)]="draft.is_public" /><label class="form-check-label" for="bpub">Show on public pages</label></div></div>
      </div>
      <div drawer-footer><button class="btn btn-primary" [disabled]="!draft.name" (click)="save()">Save package</button></div>
    </app-drawer>
  `,
})
export class BookingPackagesPage {
  private readonly api = inject(ApiService);
  private readonly toast = inject(ToastService);
  protected readonly packages = signal<BookingPackage[]>([]);
  protected readonly open = signal(false);
  protected draft = this.blank();

  constructor() { this.load(); }

  private load(): void { this.api.get<BookingPackage[]>('booking-packages').subscribe({ next: (p) => this.packages.set(p), error: (e) => this.toast.error(errorMessage(e)) }); }

  protected edit(p?: BookingPackage): void {
    this.draft = p ? { id: p.id, name: p.name, description: p.description ?? '', package_type: p.package_type, pricing_type: p.pricing_type, price: p.price, minimum_quantity: p.minimum_quantity, active: !!p.active, is_public: !!p.is_public, components: p.components.map((c) => ({ ...c })) } : this.blank();
    this.open.set(true);
  }

  protected save(): void {
    const { id, ...input } = this.draft;
    const request = id ? this.api.put(`booking-packages/${id}`, input) : this.api.post('booking-packages', input);
    request.subscribe({ next: () => { this.open.set(false); this.toast.success('Package saved.'); this.load(); }, error: (e) => this.toast.error(errorMessage(e)) });
  }

  private blank() { return { id: '', name: '', description: '', package_type: 'conference', pricing_type: 'per_person', price: 0, minimum_quantity: 1, active: true, is_public: false, components: [] as Component_[] }; }
}
