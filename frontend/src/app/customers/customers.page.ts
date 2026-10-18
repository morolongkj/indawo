import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Pagination } from '../core/models/api.models';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { RecordDocumentsComponent } from '../documents/record-documents.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';
import { Customer, CustomerInput, CustomerStatus, CustomerType, CustomersService } from './customers.service';

@Component({
  selector: 'app-customers-page',
  imports: [ReactiveFormsModule, RouterLink, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent, FieldErrorComponent, RecordDocumentsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './customers.page.html',
})
export class CustomersPage {
  private readonly service = inject(CustomersService); private readonly toast = inject(ToastService); private readonly confirm = inject(ConfirmService); private readonly permissions = inject(PermissionService); private readonly fb = inject(FormBuilder);
  protected readonly canCreate = this.permissions.can('customer.create'); protected readonly canUpdate = this.permissions.can('customer.update'); protected readonly canDelete = this.permissions.can('customer.delete'); protected readonly canMerge = this.permissions.can('customer.merge');
  protected readonly items = signal<Customer[]>([]); protected readonly pagination = signal<Pagination | null>(null); protected readonly loading = signal(true); protected readonly saving = signal(false); protected readonly page = signal(1); protected readonly search = signal(''); protected readonly typeFilter = signal(''); protected readonly statusFilter = signal(''); protected readonly drawerOpen = signal(false); protected readonly editing = signal<Customer | null>(null);
  private readonly searchInput = new Subject<string>();
  protected readonly form = this.fb.nonNullable.group({
    type: ['individual' as CustomerType, Validators.required], name: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150)]], organisation_name: [''], email: ['', Validators.email], phone: [''], alternate_phone: [''], id_number: [''], registration_number: [''], tax_number: [''], status: ['active'], source: ['internal'], address_line1: [''], address_line2: [''], city: [''], region: [''], postal_code: [''], country: ['LS'], notes: [''],
  });
  constructor() { this.searchInput.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed()).subscribe((term) => { this.search.set(term); this.page.set(1); this.load(); }); this.load(); }
  protected onSearch(value: string): void { this.searchInput.next(value); }
  protected filter(type: string, status: string): void { this.typeFilter.set(type); this.statusFilter.set(status); this.page.set(1); this.load(); }
  protected goToPage(page: number): void { this.page.set(page); this.load(); }
  private load(): void { this.loading.set(true); this.service.list({ page: this.page(), per_page: 25, search: this.search(), type: this.typeFilter(), status: this.statusFilter() }).subscribe({ next: (page) => { this.items.set(page.items); this.pagination.set(page.pagination); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } }); }
  protected open(customer: Customer | null = null): void { if (customer && !this.canUpdate) return; this.editing.set(customer); const a = customer?.address ?? {}; this.form.reset(customer ? { type: customer.type, name: customer.name, organisation_name: customer.organisation_name ?? '', email: customer.email ?? '', phone: customer.phone ?? '', alternate_phone: customer.alternate_phone ?? '', id_number: customer.id_number ?? '', registration_number: customer.registration_number ?? '', tax_number: customer.tax_number ?? '', status: customer.status, source: customer.source, address_line1: a.line1 ?? '', address_line2: a.line2 ?? '', city: a.city ?? '', region: a.region ?? '', postal_code: a.postal_code ?? '', country: a.country ?? 'LS', notes: customer.notes ?? '' } : { type: 'individual', name: '', organisation_name: '', email: '', phone: '', alternate_phone: '', id_number: '', registration_number: '', tax_number: '', status: 'active', source: 'internal', address_line1: '', address_line2: '', city: '', region: '', postal_code: '', country: 'LS', notes: '' }); this.drawerOpen.set(true); }
  protected save(): void { if (this.form.invalid) { this.form.markAllAsTouched(); return; } const value = this.form.getRawValue(); const { address_line1, address_line2, city, region, postal_code, country, ...customer } = value; const input: CustomerInput = { ...customer, type: customer.type as CustomerType, status: customer.status as CustomerStatus, address: { line1: address_line1, line2: address_line2, city, region, postal_code, country } }; const current = this.editing(); this.saving.set(true); (current ? this.service.update(current.id, input) : this.service.create(input)).subscribe({ next: () => { this.saving.set(false); this.drawerOpen.set(false); this.toast.success(current ? 'Customer updated.' : 'Customer created.'); this.load(); }, error: (err) => { this.saving.set(false); applyServerErrors(this.form, err); this.toast.error(errorMessage(err)); } }); }
  protected async remove(customer: Customer): Promise<void> { if (!await this.confirm.ask({ title: 'Delete customer?', message: `“${customer.display_name}” will be removed. Historical transactions will remain linked.`, confirmLabel: 'Delete', danger: true })) return; this.service.delete(customer.id).subscribe({ next: () => { this.drawerOpen.set(false); this.toast.success('Customer deleted.'); this.load(); }, error: (err) => this.toast.error(errorMessage(err)) }); }
}
