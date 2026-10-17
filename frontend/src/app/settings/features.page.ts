import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FeatureState, SettingsService } from './settings.service';
import { AuthService } from '../core/auth/auth.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-features-settings',
  imports: [EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="card">
      <div class="card-header">Features</div>
      @if (loading()) {
        <div class="card-body"><span class="skeleton mb-3"></span><span class="skeleton"></span></div>
      } @else if (features().length === 0) {
        <app-empty-state icon="bi-toggles" title="No optional features" message="Features appear here for the modules you have enabled." />
      } @else {
        <ul class="list-group list-group-flush">
          @for (f of features(); track f.feature_key) {
            <li class="list-group-item d-flex align-items-center gap-3 py-3">
              <div class="flex-fill">
                <div class="fw-medium">{{ f.name }}</div>
                <div class="small text-muted-2">{{ f.description }}</div>
                @if (f.overridden && f.plan_default !== null) {
                  <div class="small text-muted-2 mt-1">Plan default: {{ f.plan_default ? 'on' : 'off' }}</div>
                }
              </div>
              <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" role="switch" [attr.aria-label]="f.name" [checked]="f.enabled" [disabled]="!canManage || busy()"
                       (change)="set(f, $any($event.target).checked)" />
              </div>
            </li>
          }
        </ul>
      }
    </div>
  `,
})
export class FeaturesSettingsPage {
  private readonly settings = inject(SettingsService);
  private readonly auth = inject(AuthService);
  private readonly toast = inject(ToastService);
  protected readonly canManage = inject(PermissionService).can('feature.manage');

  protected readonly features = signal<FeatureState[]>([]);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);

  constructor() {
    this.settings.features().subscribe({
      next: (f) => {
        this.features.set(f);
        this.loading.set(false);
      },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }

  protected set(feature: FeatureState, enabled: boolean): void {
    this.busy.set(true);
    this.settings.setFeature(feature.feature_key, enabled).subscribe({
      next: (list) => {
        this.features.set(list);
        this.busy.set(false);
        this.toast.success(`${feature.name} ${enabled ? 'enabled' : 'disabled'}.`);
        this.auth.loadTenantSession().subscribe();
      },
      error: (err) => {
        this.busy.set(false);
        this.toast.error(errorMessage(err));
      },
    });
  }
}
