import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Branch, BranchesService } from './branches.service';
import { Pagination } from '../core/models/api.models';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { CanDirective } from '../shared/directives/can.directive';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-branches-page',
  imports: [
    ReactiveFormsModule, PageHeaderComponent, EmptyStateComponent, TableSkeletonComponent, PaginationComponent,
    StatusBadgeComponent, DrawerComponent, FieldErrorComponent, CanDirective,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './branches.page.html',
})
export class BranchesPage {
  private readonly service = inject(BranchesService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly permissions = inject(PermissionService);
  private readonly fb = inject(FormBuilder);

  protected readonly branches = signal<Branch[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly search = signal('');
  protected readonly page = signal(1);

  protected readonly drawerOpen = signal(false);
  protected readonly editing = signal<Branch | null>(null);
  protected readonly saving = signal(false);

  protected readonly form = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150)]],
    code: ['', [Validators.required, Validators.maxLength(20), Validators.pattern(/^[A-Za-z0-9_-]+$/)]],
    email: ['', Validators.email],
    phone: [''],
    address_line1: [''],
    city: [''],
    region: [''],
    country: ['LS', Validators.pattern(/^[A-Za-z]{2}$/)],
    latitude: ['', [Validators.min(-90), Validators.max(90)]],
    longitude: ['', [Validators.min(-180), Validators.max(180)]],
    is_main: [false],
    is_active: [true],
  });

  private readonly searchInput = new Subject<string>();

  constructor() {
    this.searchInput.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed()).subscribe((term) => {
      this.search.set(term);
      this.page.set(1);
      this.load();
    });
    this.load();
  }

  protected onSearch(term: string): void {
    this.searchInput.next(term);
  }

  protected goToPage(page: number): void {
    this.page.set(page);
    this.load();
  }

  protected load(): void {
    this.loading.set(true);
    this.service.list({ page: this.page(), search: this.search(), per_page: 25 }).subscribe({
      next: (res) => {
        this.branches.set(res.items);
        this.pagination.set(res.pagination);
        this.loading.set(false);
      },
      error: (err) => {
        this.loading.set(false);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected openCreate(): void {
    this.editing.set(null);
    this.form.reset({ country: 'LS', is_active: true, is_main: false });
    this.form.controls.code.enable();
    this.drawerOpen.set(true);
  }

  protected openEdit(branch: Branch): void {
    if (!this.permissions.can('branch.update')) {
      return;
    }
    this.editing.set(branch);
    this.form.reset({
      name: branch.name,
      code: branch.code,
      email: branch.email ?? '',
      phone: branch.phone ?? '',
      address_line1: branch.address_line1 ?? '',
      city: branch.city ?? '',
      region: branch.region ?? '',
      country: branch.country ?? '',
      latitude: branch.latitude === null ? '' : String(branch.latitude),
      longitude: branch.longitude === null ? '' : String(branch.longitude),
      is_main: branch.is_main,
      is_active: branch.is_active,
    });
    this.drawerOpen.set(true);
  }

  protected save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    const raw = this.form.getRawValue();
    const value = { ...raw, latitude: raw.latitude === '' ? null : raw.latitude, longitude: raw.longitude === '' ? null : raw.longitude };
    const current = this.editing();
    const request = current ? this.service.update(current.id, value) : this.service.create(value);

    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.drawerOpen.set(false);
        this.toast.success(current ? 'Branch updated.' : 'Branch created.');
        this.load();
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected async remove(branch: Branch): Promise<void> {
    const ok = await this.confirm.ask({
      title: 'Delete branch?',
      message: `"${branch.name}" will be removed. Historical records are kept.`,
      confirmLabel: 'Delete',
      danger: true,
    });
    if (!ok) {
      return;
    }
    this.service.delete(branch.id).subscribe({
      next: () => {
        this.toast.success('Branch deleted.');
        this.drawerOpen.set(false);
        this.load();
      },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }
}
