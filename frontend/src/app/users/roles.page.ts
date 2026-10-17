import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { PermissionGroup, Role, RolesService } from './users.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { CanDirective } from '../shared/directives/can.directive';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

/**
 * Role editor. Permissions are grouped by (enabled) module; wildcard grants
 * such as "booking.*" are shown as "all permissions in module".
 */
@Component({
  selector: 'app-roles-page',
  imports: [ReactiveFormsModule, PageHeaderComponent, TableSkeletonComponent, DrawerComponent, FieldErrorComponent, CanDirective],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Roles & permissions" subtitle="Roles bundle permissions. Access is always checked by permission.">
      <button *appCan="'role.manage'" class="btn btn-primary btn-icon" (click)="openCreate()"><i class="bi bi-plus-lg"></i> New role</button>
    </app-page-header>

    <div class="card">
      @if (loading()) {
        <app-table-skeleton [rows]="6" [cols]="3" />
      } @else {
        <div class="table-responsive">
          <table class="table table-hover">
            <thead><tr><th>Role</th><th class="d-none d-md-table-cell">Access</th><th class="text-end">Users</th></tr></thead>
            <tbody>
              @for (role of roles(); track role.id) {
                <tr (click)="openEdit(role)">
                  <td>
                    <span class="fw-medium">{{ role.name }}</span>
                    @if (role.is_system) { <span class="badge badge-soft bg-secondary ms-2">System</span> }
                    <div class="small text-muted-2">{{ role.description }}</div>
                  </td>
                  <td class="small d-none d-md-table-cell">{{ summary(role) }}</td>
                  <td class="text-end">{{ role.users_count }}</td>
                </tr>
              }
            </tbody>
          </table>
        </div>
      }
    </div>

    <app-drawer [open]="drawerOpen()" [title]="editing() ? editing()!.name : 'New role'" width="600px" (closed)="drawerOpen.set(false)">
      @if (editing()?.is_locked) {
        <div class="alert alert-info small"><i class="bi bi-lock me-1"></i> This role always has full access to every enabled module and cannot be changed.</div>
      }
      <form [formGroup]="form" (ngSubmit)="save()" id="role-form" novalidate>
        <div class="mb-3">
          <label class="form-label" for="r-name">Name</label>
          <input id="r-name" class="form-control" formControlName="name" />
          <app-field-error [control]="form.controls.name" label="Name" />
        </div>
        <div class="mb-4">
          <label class="form-label" for="r-desc">Description</label>
          <input id="r-desc" class="form-control" formControlName="description" />
        </div>
      </form>

      <div class="small-caps mb-2">Permissions</div>
      @for (group of catalog(); track group.module_key) {
        <div class="border rounded mb-3">
          <div class="d-flex align-items-center px-3 py-2 bg-light border-bottom">
            <span class="fw-medium">{{ group.module_name }}</span>
            <label class="form-check ms-auto mb-0 small">
              <input class="form-check-input" type="checkbox" [disabled]="readOnly()"
                     [checked]="moduleFullyGranted(group)" (change)="toggleModule(group, $any($event.target).checked)" />
              <span class="form-check-label">All</span>
            </label>
          </div>
          <div class="px-3 py-2 d-grid gap-1">
            @for (perm of group.permissions; track perm.key) {
              <label class="form-check mb-0">
                <input class="form-check-input" type="checkbox" [disabled]="readOnly()" [checked]="isGranted(perm.key)" (change)="togglePermission(perm.key, $any($event.target).checked)" />
                <span class="form-check-label">{{ perm.description }} <code class="small text-muted-2 ms-1">{{ perm.key }}</code></span>
              </label>
            }
          </div>
        </div>
      }

      <ng-container drawer-footer>
        @if (editing() && !editing()!.is_system) {
          <button *appCan="'role.manage'" class="btn btn-outline-danger me-auto" (click)="remove(editing()!)">Delete</button>
        }
        <button class="btn btn-light" (click)="drawerOpen.set(false)">Close</button>
        @if (!readOnly()) {
          <button type="submit" form="role-form" class="btn btn-primary" [disabled]="saving()">Save role</button>
        }
      </ng-container>
    </app-drawer>
  `,
})
export class RolesPage {
  private readonly api = inject(RolesService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly permissions = inject(PermissionService);
  private readonly fb = inject(FormBuilder);

  protected readonly roles = signal<Role[]>([]);
  protected readonly catalog = signal<PermissionGroup[]>([]);
  protected readonly loading = signal(true);
  protected readonly drawerOpen = signal(false);
  protected readonly editing = signal<Role | null>(null);
  protected readonly grants = signal<Set<string>>(new Set());
  protected readonly saving = signal(false);

  protected readonly readOnly = computed(() => !this.permissions.can('role.manage') || !!this.editing()?.is_locked);

  protected readonly form = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    description: [''],
  });

  constructor() {
    this.load();
    this.api.permissionCatalog().subscribe({ next: (c) => this.catalog.set(c), error: () => undefined });
  }

  protected load(): void {
    this.api.list().subscribe({
      next: (r) => {
        this.roles.set(r);
        this.loading.set(false);
      },
      error: (err) => {
        this.loading.set(false);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected summary(role: Role): string {
    if (role.permissions.includes('*')) {
      return 'Full access';
    }
    return `${role.permissions.length} permission grant(s)`;
  }

  /** A grant covers a key when equal, "*", or a matching "prefix.*". */
  protected isGranted(key: string): boolean {
    for (const grant of this.grants()) {
      if (grant === '*' || grant === key || (grant.endsWith('.*') && key.startsWith(grant.slice(0, -1)))) {
        return true;
      }
    }
    return false;
  }

  protected moduleFullyGranted(group: PermissionGroup): boolean {
    return group.permissions.every((p) => this.isGranted(p.key));
  }

  protected togglePermission(key: string, checked: boolean): void {
    this.grants.update((current) => {
      const next = this.expandWildcards(current);
      checked ? next.add(key) : next.delete(key);
      return next;
    });
  }

  protected toggleModule(group: PermissionGroup, checked: boolean): void {
    this.grants.update((current) => {
      const next = this.expandWildcards(current);
      for (const p of group.permissions) {
        checked ? next.add(p.key) : next.delete(p.key);
      }
      return next;
    });
  }

  protected openCreate(): void {
    this.editing.set(null);
    this.form.reset();
    this.form.enable();
    this.grants.set(new Set());
    this.drawerOpen.set(true);
  }

  protected openEdit(role: Role): void {
    this.editing.set(role);
    this.form.reset({ name: role.name, description: role.description ?? '' });
    this.readOnly() ? this.form.disable() : this.form.enable();
    this.grants.set(new Set(role.permissions));
    this.drawerOpen.set(true);
  }

  protected save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    const payload = { ...this.form.getRawValue(), permissions: [...this.grants()] };
    const current = this.editing();
    const request = current ? this.api.update(current.id, payload) : this.api.create(payload);
    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.drawerOpen.set(false);
        this.toast.success('Role saved.');
        this.load();
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected async remove(role: Role): Promise<void> {
    if (!(await this.confirm.ask({ title: 'Delete role?', message: `"${role.name}" will be removed.`, confirmLabel: 'Delete', danger: true }))) {
      return;
    }
    this.api.delete(role.id).subscribe({
      next: () => {
        this.drawerOpen.set(false);
        this.toast.success('Role deleted.');
        this.load();
      },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }

  /**
   * Converts wildcards for visible modules into concrete keys before editing,
   * so unticking one permission from "booking.*" works as expected. Wildcards
   * for modules not shown (e.g. disabled ones) are preserved.
   */
  private expandWildcards(current: Set<string>): Set<string> {
    const next = new Set<string>();
    const visible = this.catalog().flatMap((g) => g.permissions.map((p) => p.key));
    for (const grant of current) {
      if (grant === '*' || grant.endsWith('.*')) {
        const prefix = grant === '*' ? '' : grant.slice(0, -1);
        const covered = visible.filter((k) => k.startsWith(prefix));
        covered.forEach((k) => next.add(k));
        if (grant !== '*' && covered.length === 0) {
          next.add(grant);
        }
      } else {
        next.add(grant);
      }
    }
    return next;
  }
}
