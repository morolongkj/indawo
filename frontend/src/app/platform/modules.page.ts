import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { PlatformModule, PlatformService } from './platform.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-platform-modules',
  imports: [PageHeaderComponent, StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Modules & features" subtitle="The module registry. Disabling a module here switches it off for every organisation." />
    <div class="card">
      <div class="table-responsive">
        <table class="table">
          <thead><tr><th>Module</th><th class="d-none d-md-table-cell">Requires</th><th class="d-none d-lg-table-cell">Permissions / features</th><th>Status</th><th></th></tr></thead>
          <tbody>
            @for (m of modules(); track m.module_key) {
              <tr>
                <td><i class="bi {{ m.icon }} me-2 text-muted-2"></i><span class="fw-medium">{{ m.name }}</span> <code class="small text-muted-2">{{ m.module_key }}</code>
                  <div class="small text-muted-2">{{ m.description }}</div></td>
                <td class="small d-none d-md-table-cell">{{ m.dependencies.join(', ') || '—' }}</td>
                <td class="small d-none d-lg-table-cell">{{ m.permissions.length }} / {{ m.features.length }}</td>
                <td><app-status-badge [status]="m.is_core ? 'active' : m.availability" [text]="m.is_core ? 'Core' : ''" /></td>
                <td class="text-end">
                  @if (!m.is_core && m.availability !== 'planned') {
                    <button class="btn btn-sm" [class.btn-outline-danger]="m.availability === 'active'" [class.btn-outline-primary]="m.availability !== 'active'" (click)="toggle(m)">
                      {{ m.availability === 'active' ? 'Disable globally' : 'Enable' }}
                    </button>
                  }
                </td>
              </tr>
            }
          </tbody>
        </table>
      </div>
    </div>
  `,
})
export class PlatformModulesPage {
  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly modules = signal<PlatformModule[]>([]);

  constructor() {
    this.load();
  }

  private load(): void {
    this.platform.modules().subscribe((m) => this.modules.set(m));
  }

  protected async toggle(m: PlatformModule): Promise<void> {
    const disable = m.availability === 'active';
    if (disable && !(await this.confirm.ask({ title: `Disable ${m.name} for everyone?`, message: 'Every organisation loses access until it is re-enabled.', confirmLabel: 'Disable', danger: true }))) {
      return;
    }
    this.platform.setModuleStatus(m.module_key, disable ? 'disabled' : 'active').subscribe({
      next: () => { this.toast.success('Module updated.'); this.load(); },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
}
