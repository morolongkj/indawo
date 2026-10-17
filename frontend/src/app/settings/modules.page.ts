import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { ModuleState, SettingsService } from './settings.service';
import { AuthService } from '../core/auth/auth.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ApiError } from '../core/models/api.models';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';

/**
 * Module activation. Dependency and plan rules are enforced by the API; the
 * UI explains them and offers to enable dependencies / disable dependents.
 */
@Component({
  selector: 'app-modules-settings',
  imports: [StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="card mb-3">
      <div class="card-body small text-muted-2">
        <i class="bi bi-info-circle me-1"></i>
        Turn on only the capabilities you need. Disabling a module hides it and blocks its features — your data is kept.
      </div>
    </div>

    @if (loading()) {
      <div class="card"><div class="card-body"><span class="skeleton mb-3"></span><span class="skeleton mb-3"></span><span class="skeleton"></span></div></div>
    } @else {
      @for (group of groups(); track group.title) {
        @if (group.items.length) {
          <h2 class="small-caps mt-4 mb-2">{{ group.title }}</h2>
          <div class="card">
            <ul class="list-group list-group-flush">
              @for (m of group.items; track m.module_key) {
                <li class="list-group-item d-flex gap-3 py-3 align-items-start">
                  <span class="module-icon" [class.on]="m.enabled"><i class="bi {{ m.icon }}"></i></span>
                  <div class="flex-fill">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                      <span class="fw-medium">{{ m.name }}</span>
                      @if (m.is_core) { <span class="badge badge-soft bg-primary">Core</span> }
                      @if (m.availability === 'planned') { <app-status-badge status="planned" text="Coming soon" /> }
                      @else if (!m.entitled) { <span class="badge badge-soft bg-warning">Not in plan</span> }
                      @if (m.plan_override) { <span class="badge badge-soft bg-info">Granted</span> }
                    </div>
                    <div class="small text-muted-2">{{ m.description }}</div>
                    @if (m.dependencies.length) {
                      <div class="small mt-1 text-muted-2">Requires: {{ names(m.dependencies) }}</div>
                    }
                  </div>
                  @if (!m.is_core) {
                    <div class="form-check form-switch m-0">
                      <input class="form-check-input" type="checkbox" role="switch" [attr.aria-label]="'Enable ' + m.name"
                             [checked]="m.enabled" [disabled]="!canManage || busy() === m.module_key || !m.entitled || m.availability !== 'active'"
                             (change)="toggle(m, $any($event.target))" />
                    </div>
                  }
                </li>
              }
            </ul>
          </div>
        }
      }
    }
  `,
  styles: `
    .module-icon { width: 2.25rem; height: 2.25rem; border-radius: 0.5rem; display: grid; place-items: center; background: #f1f2f4; color: #6b7280; flex-shrink: 0; }
    .module-icon.on { background: #e8edf4; color: var(--bs-primary); }
    .form-switch .form-check-input { width: 2.5em; height: 1.35em; }
  `,
})
export class ModulesSettingsPage {
  private readonly settings = inject(SettingsService);
  private readonly auth = inject(AuthService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly canManage = inject(PermissionService).can('module.manage');

  protected readonly modules = signal<ModuleState[]>([]);
  protected readonly loading = signal(true);
  protected readonly busy = signal<string | null>(null);

  protected readonly groups = computed(() => {
    const all = this.modules();
    return [
      { title: 'Core', items: all.filter((m) => m.is_core) },
      { title: 'Available', items: all.filter((m) => !m.is_core && m.availability !== 'planned') },
      { title: 'Coming soon', items: all.filter((m) => m.availability === 'planned') },
    ];
  });

  constructor() {
    this.load();
  }

  protected names(keys: string[]): string {
    const byKey = new Map(this.modules().map((m) => [m.module_key, m.name]));
    return keys.map((k) => byKey.get(k) ?? k).join(', ');
  }

  private load(): void {
    this.settings.modules().subscribe({
      next: (m) => {
        this.modules.set(m);
        this.loading.set(false);
      },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }

  protected async toggle(module: ModuleState, input: HTMLInputElement): Promise<void> {
    const enable = input.checked;
    input.checked = module.enabled; // reflect server state until confirmed
    this.busy.set(module.module_key);

    try {
      if (enable) {
        await this.enable(module);
      } else {
        await this.disable(module);
      }
    } finally {
      this.busy.set(null);
    }
  }

  private async enable(module: ModuleState): Promise<void> {
    try {
      await this.call(this.settings.enableModule(module.module_key));
    } catch (err) {
      if (err instanceof ApiError && err.code === 'MODULE_DEPENDENCIES_MISSING') {
        const missing = (err.errors as unknown as { missing_dependencies: string[] }).missing_dependencies ?? [];
        const ok = await this.confirm.ask({
          title: `Enable ${module.name}?`,
          message: `${module.name} also needs: ${this.names(missing)}. Enable them too?`,
          confirmLabel: 'Enable all',
        });
        if (ok) {
          await this.call(this.settings.enableModule(module.module_key, true)).catch((e) => this.toast.error(errorMessage(e)));
        }
        return;
      }
      this.toast.error(errorMessage(err));
    }
  }

  private async disable(module: ModuleState): Promise<void> {
    try {
      const ok = await this.confirm.ask({
        title: `Disable ${module.name}?`,
        message: 'Its pages and features will be hidden for everyone. Data is kept and returns when you re-enable it.',
        confirmLabel: 'Disable',
        danger: true,
      });
      if (ok) {
        await this.call(this.settings.disableModule(module.module_key));
      }
    } catch (err) {
      if (err instanceof ApiError && err.code === 'MODULE_HAS_DEPENDENTS') {
        const dependents = (err.errors as unknown as { active_dependents: string[] }).active_dependents ?? [];
        const ok = await this.confirm.ask({
          title: 'Other modules depend on this',
          message: `${this.names(dependents)} will also be disabled. Continue?`,
          confirmLabel: 'Disable all',
          danger: true,
        });
        if (ok) {
          await this.call(this.settings.disableModule(module.module_key, true)).catch((e) => this.toast.error(errorMessage(e)));
        }
        return;
      }
      this.toast.error(errorMessage(err));
    }
  }

  /** Runs the request, then refreshes the catalog and the session (navigation). */
  private call(request: import('rxjs').Observable<unknown>): Promise<void> {
    return new Promise((resolve, reject) => {
      request.subscribe({
        next: () => {
          this.toast.success('Modules updated.');
          this.load();
          this.auth.loadTenantSession().subscribe();
          resolve();
        },
        error: reject,
      });
    });
  }
}
