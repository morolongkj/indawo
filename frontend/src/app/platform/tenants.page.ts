import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { Router } from '@angular/router';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { PlatformService, PlatformTenantRow } from './platform.service';
import { Plan } from '../settings/settings.service';
import { Pagination } from '../core/models/api.models';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-platform-tenants',
  imports: [
    DatePipe, ReactiveFormsModule, PageHeaderComponent, TableSkeletonComponent, PaginationComponent,
    StatusBadgeComponent, EmptyStateComponent, DrawerComponent, FieldErrorComponent,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Organisations" subtitle="Every tenant on the platform.">
      <button class="btn btn-primary btn-icon" (click)="openCreate()"><i class="bi bi-plus-lg"></i> New organisation</button>
    </app-page-header>

    <div class="card">
      <div class="card-header bg-white d-flex flex-wrap gap-2">
        <input class="form-control form-control-sm" style="max-width: 280px" type="search" placeholder="Search name, slug or email" aria-label="Search organisations"
               (change)="setQuery('search', $any($event.target).value)" />
        <select class="form-select form-select-sm w-auto" aria-label="Filter by status" (change)="setQuery('status', $any($event.target).value)">
          <option value="">Any status</option>
          @for (s of statuses; track s) { <option [value]="s">{{ s }}</option> }
        </select>
      </div>
      @if (loading()) {
        <app-table-skeleton [rows]="6" [cols]="5" />
      } @else if (rows().length === 0) {
        <app-empty-state icon="bi-buildings" title="No organisations found" />
      } @else {
        <div class="table-responsive">
          <table class="table table-hover">
            <thead><tr><th>Organisation</th><th>Plan</th><th class="d-none d-md-table-cell">Users</th><th class="d-none d-md-table-cell">Created</th><th>Status</th></tr></thead>
            <tbody>
              @for (t of rows(); track t.id) {
                <tr (click)="router.navigate(['/platform/tenants', t.id])">
                  <td><div class="fw-medium">{{ t.name }}</div><div class="small text-muted-2">/{{ t.slug }}</div></td>
                  <td class="small">{{ t.plan?.name ?? '—' }}</td>
                  <td class="d-none d-md-table-cell">{{ t.users_count }}</td>
                  <td class="small text-muted-2 d-none d-md-table-cell">{{ t.created_at | date: 'mediumDate' }}</td>
                  <td><app-status-badge [status]="t.status" /></td>
                </tr>
              }
            </tbody>
          </table>
        </div>
        <app-pagination [pagination]="pagination()" (pageChange)="setQuery('page', $event)" />
      }
    </div>

    <app-drawer [open]="drawerOpen()" title="New organisation" width="560px" (closed)="drawerOpen.set(false)">
      <form [formGroup]="form" (ngSubmit)="create()" id="tenant-form" novalidate>
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="t-name">Organisation name</label><input id="t-name" class="form-control" formControlName="name" /><app-field-error [control]="form.controls.name" label="Name" /></div>
          <div class="col-sm-6"><label class="form-label" for="t-slug">URL name (optional)</label><input id="t-slug" class="form-control" formControlName="slug" placeholder="auto" /><app-field-error [control]="form.controls.slug" label="Slug" /></div>
          <div class="col-sm-6"><label class="form-label" for="t-email">Email</label><input id="t-email" type="email" class="form-control" formControlName="email" /></div>
          <div class="col-sm-8"><label class="form-label" for="t-plan">Plan</label>
            <select id="t-plan" class="form-select" formControlName="plan_id">
              @for (p of plans(); track p.id) { <option [value]="p.id">{{ p.name }}</option> }
            </select>
            <app-field-error [control]="form.controls.plan_id" label="Plan" />
          </div>
          <div class="col-sm-4"><label class="form-label" for="t-trial">Trial days</label><input id="t-trial" type="number" min="0" class="form-control" formControlName="trial_days" /></div>
          <div class="col-12"><div class="small-caps mt-2">First administrator</div></div>
          <div class="col-sm-6"><label class="form-label" for="t-an">Name</label><input id="t-an" class="form-control" formControlName="admin_name" /><app-field-error [control]="form.controls.admin_name" label="Name" /></div>
          <div class="col-sm-6"><label class="form-label" for="t-ae">Email</label><input id="t-ae" type="email" class="form-control" formControlName="admin_email" /><app-field-error [control]="form.controls.admin_email" label="Email" /></div>
          <div class="col-12"><label class="form-label" for="t-ap">Temporary password</label><input id="t-ap" type="password" class="form-control" formControlName="admin_password" autocomplete="new-password" /><app-field-error [control]="form.controls.admin_password" label="Password" /></div>
        </div>
      </form>
      <ng-container drawer-footer>
        <button class="btn btn-light" (click)="drawerOpen.set(false)">Cancel</button>
        <button type="submit" form="tenant-form" class="btn btn-primary" [disabled]="saving()">Create organisation</button>
      </ng-container>
    </app-drawer>
  `,
})
export class PlatformTenantsPage {
  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  protected readonly router = inject(Router);

  protected readonly statuses = ['trial', 'active', 'past_due', 'suspended', 'cancelled'];
  protected readonly rows = signal<PlatformTenantRow[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly plans = signal<Plan[]>([]);
  protected readonly drawerOpen = signal(false);
  protected readonly saving = signal(false);
  private query: Record<string, string | number> = { page: 1 };

  protected readonly form = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    slug: ['', Validators.pattern(/^[a-z0-9-]{3,60}$/)],
    email: ['', Validators.email],
    plan_id: ['', Validators.required],
    trial_days: [14],
    admin_name: ['', Validators.required],
    admin_email: ['', [Validators.required, Validators.email]],
    admin_password: ['', [Validators.required, Validators.minLength(10)]],
  });

  constructor() {
    this.load();
    this.platform.plans().subscribe((p) => this.plans.set(p.filter((x) => x.is_active)));
  }

  protected setQuery(key: string, value: string | number): void {
    this.query = { ...this.query, [key]: value, ...(key === 'page' ? {} : { page: 1 }) };
    this.load();
  }

  private load(): void {
    this.loading.set(true);
    this.platform.tenants({ ...this.query, per_page: 25 }).subscribe((res) => {
      this.rows.set(res.items);
      this.pagination.set(res.pagination);
      this.loading.set(false);
    });
  }

  protected openCreate(): void {
    this.form.reset({ trial_days: 14, plan_id: this.plans()[0]?.id ?? '' });
    this.drawerOpen.set(true);
  }

  protected create(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    this.platform.createTenant(this.form.getRawValue()).subscribe({
      next: (t) => {
        this.saving.set(false);
        this.drawerOpen.set(false);
        this.toast.success('Organisation created.');
        void this.router.navigate(['/platform/tenants', t.id]);
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }
}
