import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Subject, debounceTime, distinctUntilChanged } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Role, RolesService, StaffUser, UserInput, UsersService } from './users.service';
import { Pagination } from '../core/models/api.models';
import { SessionService } from '../core/auth/session.service';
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
  selector: 'app-users-page',
  imports: [
    ReactiveFormsModule, DatePipe, PageHeaderComponent, EmptyStateComponent, TableSkeletonComponent, PaginationComponent,
    StatusBadgeComponent, DrawerComponent, FieldErrorComponent, CanDirective,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './users.page.html',
})
export class UsersPage {
  private readonly users = inject(UsersService);
  private readonly rolesApi = inject(RolesService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly session = inject(SessionService);
  protected readonly permissions = inject(PermissionService);
  private readonly fb = inject(FormBuilder);

  protected readonly list = signal<StaffUser[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly roles = signal<Role[]>([]);
  protected readonly filters = signal({ search: '', status: '', role_id: '', page: 1 });

  protected readonly drawerOpen = signal(false);
  protected readonly editing = signal<StaffUser | null>(null);
  protected readonly saving = signal(false);
  protected readonly selectedRoles = signal<Set<string>>(new Set());
  protected readonly selectedBranches = signal<Set<string>>(new Set());

  protected readonly branches = computed(() => this.session.tenant()?.branches ?? []);
  protected readonly isSelf = computed(() => this.editing()?.id === this.session.user()?.id);
  /** Branch-restricted users cannot grant "all branches". */
  protected readonly canGrantAllBranches = computed(() => this.session.tenant()?.user.all_branches ?? false);

  protected readonly form = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    email: ['', [Validators.required, Validators.email]],
    phone: [''],
    job_title: [''],
    password: [''],
    status: ['active' as 'active' | 'disabled'],
    all_branches: [true],
  });

  private readonly searchInput = new Subject<string>();

  constructor() {
    this.searchInput.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed()).subscribe((search) => {
      this.filters.update((f) => ({ ...f, search, page: 1 }));
      this.load();
    });
    this.rolesApi.list().subscribe({ next: (r) => this.roles.set(r), error: () => undefined });
    this.load();
  }

  protected roleNames(user: StaffUser): string {
    return user.roles.map((r) => r.name).join(', ') || '—';
  }

  protected branchLabel(user: StaffUser): string {
    if (user.all_branches) {
      return 'All branches';
    }
    const names = this.branches().filter((b) => user.branch_ids.includes(b.id)).map((b) => b.name);
    return names.join(', ') || '—';
  }

  protected onSearch(term: string): void {
    this.searchInput.next(term);
  }

  protected setFilter(key: 'status' | 'role_id', value: string): void {
    this.filters.update((f) => ({ ...f, [key]: value, page: 1 }));
    this.load();
  }

  protected goToPage(page: number): void {
    this.filters.update((f) => ({ ...f, page }));
    this.load();
  }

  protected load(): void {
    this.loading.set(true);
    this.users.list({ ...this.filters(), per_page: 25 }).subscribe({
      next: (res) => {
        this.list.set(res.items);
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
    this.form.reset({ status: 'active', all_branches: this.canGrantAllBranches() });
    this.form.controls.password.setValidators([Validators.required, Validators.minLength(10)]);
    this.form.controls.password.updateValueAndValidity();
    this.selectedRoles.set(new Set());
    this.selectedBranches.set(new Set());
    this.drawerOpen.set(true);
  }

  protected openEdit(user: StaffUser): void {
    if (!this.permissions.can('user.update')) {
      return;
    }
    this.editing.set(user);
    this.form.reset({
      name: user.name,
      email: user.email,
      phone: user.phone ?? '',
      job_title: user.job_title ?? '',
      password: '',
      status: user.status,
      all_branches: user.all_branches,
    });
    this.form.controls.password.setValidators([Validators.minLength(10)]);
    this.form.controls.password.updateValueAndValidity();
    this.selectedRoles.set(new Set(user.role_ids));
    this.selectedBranches.set(new Set(user.branch_ids));
    this.drawerOpen.set(true);
  }

  protected toggle(set: 'roles' | 'branches', id: string, checked: boolean): void {
    const target = set === 'roles' ? this.selectedRoles : this.selectedBranches;
    target.update((s) => {
      const next = new Set(s);
      if (checked) {
        next.add(id);
      } else {
        next.delete(id);
      }
      return next;
    });
  }

  protected save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const value = this.form.getRawValue();
    const input: UserInput = {
      name: value.name,
      email: value.email,
      phone: value.phone || null,
      job_title: value.job_title || null,
      status: value.status,
      all_branches: value.all_branches,
      branch_ids: value.all_branches ? [] : [...this.selectedBranches()],
    };
    if (value.password) {
      input.password = value.password;
    }
    if (!this.isSelf()) {
      input.role_ids = [...this.selectedRoles()];
    }

    this.saving.set(true);
    const current = this.editing();
    const request = current ? this.users.update(current.id, input) : this.users.create(input);
    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.drawerOpen.set(false);
        this.toast.success(current ? 'User updated.' : 'User created.');
        this.load();
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected async remove(user: StaffUser): Promise<void> {
    const ok = await this.confirm.ask({
      title: 'Delete user?',
      message: `${user.name} will lose access immediately.`,
      confirmLabel: 'Delete user',
      danger: true,
    });
    if (!ok) {
      return;
    }
    this.users.delete(user.id).subscribe({
      next: () => {
        this.toast.success('User deleted.');
        this.drawerOpen.set(false);
        this.load();
      },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }
}
