import { KeyValuePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ToastService } from '../core/services/toast.service';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { Customer, CustomersService, DuplicateGroup, MergePreview } from './customers.service';

const FIELD_LABELS: Record<string, string> = {
  type: 'Type', name: 'Name', organisation_name: 'Organisation', email: 'Email', phone: 'Phone', alternate_phone: 'Alternate phone',
  id_number: 'ID number', registration_number: 'Registration number', tax_number: 'Tax number', address: 'Address', billing_address: 'Billing address',
};

/** Review likely duplicate customers and merge them into one record. */
@Component({
  selector: 'app-customer-duplicates-page',
  imports: [KeyValuePipe, RouterLink, PageHeaderComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
<app-page-header title="Duplicate customers" subtitle="Customers that share an email, phone number or name. Merge them so history stays together.">
  <a class="btn btn-light btn-icon" routerLink="/customers"><i class="bi bi-arrow-left"></i>Customers</a>
</app-page-header>

@if (loading()) { <div class="card border-0"><app-table-skeleton [rows]="4" [cols]="4" /></div> }
@else if (!groups().length) { <div class="card border-0"><app-empty-state icon="bi-people" title="No duplicates found" message="No customers share an email, phone number or name." /></div> }
@else {
  @for (group of groups(); track $index; let g = $index) {
    <div class="card border-0 mb-3">
      <div class="card-header border-bottom d-flex flex-wrap gap-2 align-items-center">
        <strong>{{ group.customers.length }} possible duplicates</strong>
        @for (reason of group.reasons; track reason) { <span class="badge badge-soft bg-info">Same {{ reason }}</span> }
        <small class="text-muted-2 ms-auto">Choose the customer to keep, then merge the others into it.</small>
      </div>
      <div class="table-responsive"><table class="table mb-0"><thead><tr><th style="width: 70px">Keep</th><th>Customer</th><th>Email</th><th>Phone</th><th>Created</th><th>Status</th><th></th></tr></thead><tbody>
        @for (customer of group.customers; track customer.id) {
          <tr>
            <td><input class="form-check-input" type="radio" [name]="'keep-' + g" [checked]="keeper(g, group) === customer.id" (change)="keep(g, customer.id)" [attr.aria-label]="'Keep ' + customer.display_name" /></td>
            <td><strong class="d-block">{{ customer.display_name }}</strong><small class="text-muted-2">{{ customer.customer_number }}</small></td>
            <td>{{ customer.email || '—' }}</td><td>{{ customer.phone || '—' }}</td><td class="text-nowrap">{{ customer.created_at.slice(0, 10) }}</td>
            <td><app-status-badge [status]="customer.status" /></td>
            <td class="text-end">@if (keeper(g, group) !== customer.id) { <button class="btn btn-sm btn-outline-primary text-nowrap" type="button" (click)="review(keeper(g, group), customer.id)">Merge into kept</button> }</td>
          </tr>
        }
      </tbody></table></div>
    </div>
  }
}

<app-drawer [open]="!!preview() || previewLoading()" title="Merge customers" width="760px" (closed)="close()">
  @if (previewLoading()) { <div class="p-5 text-center"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div> }
  @else if (preview(); as p) {
    <p class="small text-muted-2">All of <strong>{{ p.source.display_name }}</strong>'s records move to <strong>{{ p.target.display_name }}</strong>. The duplicate is then removed and its portal links stop working. Blank details on the kept customer are filled from the duplicate; tick a field to use the duplicate's value instead.</p>
    <div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Field</th><th>Kept · {{ p.target.customer_number }}</th><th>Duplicate · {{ p.source.customer_number }}</th><th class="text-center">Use duplicate</th></tr></thead><tbody>
      @for (field of p.mergeable_fields; track field) {
        @if (show(p.target, field) || show(p.source, field)) {
          <tr><td class="small-caps">{{ label(field) }}</td><td>{{ show(p.target, field) || '—' }}</td><td>{{ show(p.source, field) || '—' }}</td>
          <td class="text-center">@if (show(p.source, field) && show(p.source, field) !== show(p.target, field)) { <input class="form-check-input" type="checkbox" [checked]="take().includes(field)" (change)="toggle(field)" [attr.aria-label]="'Use duplicate ' + label(field)" /> }</td></tr>
        }
      }
    </tbody></table></div>
    <div class="small-caps mb-2">Records that will move</div>
    @if (!(p.records | keyvalue).length) { <p class="text-muted-2 small">The duplicate has no linked records.</p> }
    @else { <ul class="list-group mb-3">@for (row of p.records | keyvalue; track row.key) { <li class="list-group-item d-flex justify-content-between py-1 small"><span>{{ tableLabel(row.key) }}</span><strong>{{ row.value }}</strong></li> }</ul> }
    @if (p.source.status === 'blocked' && p.target.status !== 'blocked') { <div class="alert alert-warning small">The duplicate is blocked, so the merged customer will be blocked too.</div> }
  }
  <div drawer-footer class="d-flex gap-2 w-100 justify-content-end">
    <button class="btn btn-light" type="button" (click)="close()">Cancel</button>
    <button class="btn btn-danger" type="button" [disabled]="!preview() || merging()" (click)="merge()">@if (merging()) { <span class="spinner-border spinner-border-sm me-1"></span> }Merge customers</button>
  </div>
</app-drawer>
`,
})
export class CustomerDuplicatesPage {
  private readonly service = inject(CustomersService); private readonly toast = inject(ToastService);
  protected readonly groups = signal<DuplicateGroup[]>([]); protected readonly loading = signal(true); protected readonly keepers = signal<Record<number, string>>({});
  protected readonly preview = signal<MergePreview | null>(null); protected readonly previewLoading = signal(false); protected readonly merging = signal(false); protected readonly take = signal<string[]>([]);

  constructor() { this.load(); }

  private load(): void { this.loading.set(true); this.service.duplicates().subscribe({ next: (groups) => { this.groups.set(groups); this.keepers.set({}); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } }); }
  protected keeper(index: number, group: DuplicateGroup): string { return this.keepers()[index] ?? group.customers[0].id; }
  protected keep(index: number, id: string): void { this.keepers.update((map) => ({ ...map, [index]: id })); }
  protected review(targetId: string, sourceId: string): void { this.take.set([]); this.previewLoading.set(true); this.service.mergePreview(targetId, sourceId).subscribe({ next: (preview) => { this.preview.set(preview); this.previewLoading.set(false); }, error: (err) => { this.previewLoading.set(false); this.toast.error(errorMessage(err)); } }); }
  protected toggle(field: string): void { this.take.update((fields) => fields.includes(field) ? fields.filter((f) => f !== field) : [...fields, field]); }
  protected close(): void { this.preview.set(null); this.previewLoading.set(false); }
  protected merge(): void { const p = this.preview(); if (!p) return; this.merging.set(true); this.service.merge(p.target.id, p.source.id, this.take()).subscribe({ next: () => { this.merging.set(false); this.close(); this.toast.success(`${p.source.display_name} merged into ${p.target.display_name}.`); this.load(); }, error: (err) => { this.merging.set(false); this.toast.error(errorMessage(err)); } }); }
  protected label(field: string): string { return FIELD_LABELS[field] ?? field; }
  protected tableLabel(table: string): string { const text = table.replace(/_/g, ' '); return text.charAt(0).toUpperCase() + text.slice(1); }
  protected show(customer: Customer, field: string): string {
    const value = (customer as unknown as Record<string, unknown>)[field];
    if (value === null || value === undefined || value === '') return '';
    if (typeof value === 'object') return Object.values(value as Record<string, string>).filter(Boolean).join(', ');
    return String(value);
  }
}
