import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { CurrencyPipe } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { PlatformFeature, PlatformModule, PlatformService } from './platform.service';
import { Plan } from '../settings/settings.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

/** Plans are pure data: name, prices, limits, modules and feature flags. */
@Component({
  selector: 'app-platform-plans',
  imports: [CurrencyPipe, ReactiveFormsModule, PageHeaderComponent, DrawerComponent, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Subscription plans" subtitle="Create and change plans without code changes.">
      <button class="btn btn-primary btn-icon" (click)="openCreate()"><i class="bi bi-plus-lg"></i> New plan</button>
    </app-page-header>

    <div class="row g-3">
      @for (plan of plans(); track plan.id) {
        <div class="col-md-6 col-xl-4">
          <div class="card h-100" role="button" tabindex="0" (click)="openEdit(plan)" (keydown.enter)="openEdit(plan)">
            <div class="card-body">
              <div class="d-flex align-items-center mb-1">
                <span class="fw-semibold">{{ plan.name }}</span>
                <code class="small ms-2 text-muted-2">{{ plan.code }}</code>
                @if (!plan.is_active) { <span class="badge badge-soft bg-secondary ms-auto">Inactive</span> }
                @else if (!plan.is_public) { <span class="badge badge-soft bg-info ms-auto">Private</span> }
              </div>
              <div class="fs-5 fw-semibold mb-2">{{ +plan.price_monthly | currency: plan.currency : 'symbol' : '1.0-0' }}<span class="small text-muted-2 fw-normal">/mo</span></div>
              <div class="small text-muted-2 mb-2">{{ plan.max_users ?? '∞' }} users · {{ plan.max_branches ?? '∞' }} branches · {{ plan.trial_days }}-day trial</div>
              <div class="d-flex flex-wrap gap-1">
                @for (m of plan.modules; track m) { <span class="badge badge-soft bg-primary">{{ m }}</span> }
              </div>
              <div class="small text-muted-2 mt-2">{{ plan.tenants_count ?? 0 }} organisation(s)</div>
            </div>
          </div>
        </div>
      }
    </div>

    <app-drawer [open]="drawerOpen()" [title]="editing() ? 'Edit ' + editing()!.name : 'New plan'" width="640px" (closed)="drawerOpen.set(false)">
      <form [formGroup]="form" (ngSubmit)="save()" id="plan-form" novalidate>
        <div class="row g-3">
          <div class="col-sm-4"><label class="form-label" for="p-code">Code</label><input id="p-code" class="form-control" formControlName="code" /><app-field-error [control]="form.controls.code" label="Code" /></div>
          <div class="col-sm-8"><label class="form-label" for="p-name">Name</label><input id="p-name" class="form-control" formControlName="name" /><app-field-error [control]="form.controls.name" label="Name" /></div>
          <div class="col-12"><label class="form-label" for="p-desc">Description</label><textarea id="p-desc" rows="2" class="form-control" formControlName="description"></textarea></div>
          <div class="col-sm-4"><label class="form-label" for="p-pm">Monthly price</label><input id="p-pm" type="number" min="0" step="0.01" class="form-control" formControlName="price_monthly" /></div>
          <div class="col-sm-4"><label class="form-label" for="p-py">Yearly price</label><input id="p-py" type="number" min="0" step="0.01" class="form-control" formControlName="price_yearly" /></div>
          <div class="col-sm-4"><label class="form-label" for="p-cur">Currency</label><input id="p-cur" class="form-control text-uppercase" maxlength="3" formControlName="currency" /></div>
          <div class="col-6 col-sm-3"><label class="form-label" for="p-u">Max users</label><input id="p-u" type="number" min="0" class="form-control" formControlName="max_users" placeholder="∞" /></div>
          <div class="col-6 col-sm-3"><label class="form-label" for="p-b">Max branches</label><input id="p-b" type="number" min="0" class="form-control" formControlName="max_branches" placeholder="∞" /></div>
          <div class="col-6 col-sm-3"><label class="form-label" for="p-s">Storage MB</label><input id="p-s" type="number" min="0" class="form-control" formControlName="max_storage_mb" placeholder="∞" /></div>
          <div class="col-6 col-sm-3"><label class="form-label" for="p-t">Trial days</label><input id="p-t" type="number" min="0" class="form-control" formControlName="trial_days" /></div>
          <div class="col-12 d-flex gap-4">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="p-act" formControlName="is_active" /><label class="form-check-label" for="p-act">Active</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="p-pub" formControlName="is_public" /><label class="form-check-label" for="p-pub">Shown on signup / upgrade</label></div>
          </div>
        </div>
      </form>

      <div class="small-caps mt-4 mb-2">Modules</div>
      <p class="form-text mt-0">Core modules are always included. Dependencies must be in the same plan.</p>
      <div class="row g-1 mb-4">
        @for (m of optionalModules(); track m.module_key) {
          <div class="col-sm-6">
            <label class="form-check">
              <input class="form-check-input" type="checkbox" [checked]="modules().has(m.module_key)" (change)="toggleModule(m, $any($event.target).checked)" />
              <span class="form-check-label">{{ m.name }} @if (m.status === 'planned') { <span class="text-muted-2 small">(planned)</span> }</span>
            </label>
          </div>
        }
      </div>

      <div class="small-caps mb-2">Feature flags</div>
      <div class="row g-1">
        @for (f of features(); track f.feature_key) {
          <div class="col-sm-6">
            <label class="form-check">
              <input class="form-check-input" type="checkbox" [checked]="featureFlags().has(f.feature_key)" (change)="toggleFeature(f.feature_key, $any($event.target).checked)" />
              <span class="form-check-label">{{ f.name }}</span>
            </label>
          </div>
        }
      </div>

      <ng-container drawer-footer>
        @if (editing()) { <button class="btn btn-outline-danger me-auto" (click)="remove()">Delete</button> }
        <button class="btn btn-light" (click)="drawerOpen.set(false)">Cancel</button>
        <button type="submit" form="plan-form" class="btn btn-primary" [disabled]="saving()">Save plan</button>
      </ng-container>
    </app-drawer>
  `,
})
export class PlatformPlansPage {
  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);

  protected readonly plans = signal<Plan[]>([]);
  protected readonly optionalModules = signal<PlatformModule[]>([]);
  private allModules: PlatformModule[] = [];
  protected readonly features = signal<PlatformFeature[]>([]);
  protected readonly drawerOpen = signal(false);
  protected readonly editing = signal<Plan | null>(null);
  protected readonly saving = signal(false);
  protected readonly modules = signal<Set<string>>(new Set());
  protected readonly featureFlags = signal<Set<string>>(new Set());

  protected readonly form = inject(FormBuilder).group({
    code: ['', [Validators.required, Validators.pattern(/^[a-z0-9_-]+$/)]],
    name: ['', Validators.required],
    description: [''],
    price_monthly: [0 as number | null],
    price_yearly: [0 as number | null],
    currency: ['USD'],
    max_users: [null as number | null],
    max_branches: [null as number | null],
    max_storage_mb: [null as number | null],
    trial_days: [14],
    is_active: [true],
    is_public: [true],
  });

  constructor() {
    this.load();
    this.platform.modules().subscribe((m) => {
      this.allModules = m;
      this.optionalModules.set(m.filter((x) => !x.is_core));
    });
    this.platform.features().subscribe((f) => this.features.set(f));
  }

  private load(): void {
    this.platform.plans().subscribe((p) => this.plans.set(p));
  }

  protected openCreate(): void {
    this.editing.set(null);
    this.form.reset({ currency: 'USD', trial_days: 14, is_active: true, is_public: true, price_monthly: 0, price_yearly: 0 });
    this.form.controls.code.enable();
    this.modules.set(new Set());
    this.featureFlags.set(new Set());
    this.drawerOpen.set(true);
  }

  protected openEdit(plan: Plan): void {
    this.editing.set(plan);
    this.form.reset({ ...plan, price_monthly: +plan.price_monthly, price_yearly: +plan.price_yearly, is_active: !!plan.is_active, is_public: !!plan.is_public });
    this.form.controls.code.disable();
    this.modules.set(new Set(plan.modules));
    this.featureFlags.set(new Set(Object.entries(plan.features ?? {}).filter(([, on]) => on).map(([k]) => k)));
    this.drawerOpen.set(true);
  }

  /** Ticking a module also ticks its (non-core) dependencies. */
  protected toggleModule(module: PlatformModule, checked: boolean): void {
    this.modules.update((s) => {
      const next = new Set(s);
      if (checked) {
        const add = (key: string): void => {
          const m = this.allModules.find((x) => x.module_key === key);
          if (!m || m.is_core) return;
          next.add(key);
          m.dependencies.forEach(add);
        };
        add(module.module_key);
      } else {
        next.delete(module.module_key);
      }
      return next;
    });
  }

  protected toggleFeature(key: string, checked: boolean): void {
    this.featureFlags.update((s) => {
      const next = new Set(s);
      checked ? next.add(key) : next.delete(key);
      return next;
    });
  }

  protected save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    const payload = {
      ...this.form.getRawValue(),
      modules: [...this.modules()],
      features: Object.fromEntries(this.features().map((f) => [f.feature_key, this.featureFlags().has(f.feature_key)])),
    } as unknown as Partial<Plan>;
    const current = this.editing();
    const req = current ? this.platform.updatePlan(current.id, payload) : this.platform.createPlan(payload);
    req.subscribe({
      next: () => {
        this.saving.set(false);
        this.drawerOpen.set(false);
        this.toast.success('Plan saved.');
        this.load();
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected async remove(): Promise<void> {
    const plan = this.editing();
    if (!plan || !(await this.confirm.ask({ title: 'Delete plan?', message: 'Plans in use are deactivated instead of deleted.', confirmLabel: 'Delete', danger: true }))) {
      return;
    }
    this.platform.deletePlan(plan.id).subscribe({
      next: () => { this.drawerOpen.set(false); this.toast.success('Plan deleted.'); this.load(); },
      error: (e) => { this.toast.info(errorMessage(e)); this.drawerOpen.set(false); this.load(); },
    });
  }
}
