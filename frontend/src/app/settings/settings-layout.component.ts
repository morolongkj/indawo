import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { SessionService } from '../core/auth/session.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';

/**
 * Settings sections come from module manifests (only enabled modules and
 * permitted sections are present in the session).
 */
@Component({
  selector: 'app-settings-layout',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, PageHeaderComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Settings" subtitle="Configure your organisation." />
    <div class="row g-4">
      <div class="col-lg-3">
        <nav class="list-group settings-nav" aria-label="Settings sections">
          @for (item of session.settingsNavigation(); track item.key) {
            <a class="list-group-item list-group-item-action d-flex align-items-center gap-2" [routerLink]="item.route" routerLinkActive="active">
              <i class="bi {{ item.icon }}"></i> {{ item.label }}
            </a>
          }
        </nav>
      </div>
      <div class="col-lg-9"><router-outlet /></div>
    </div>
  `,
  styles: `
    .settings-nav .list-group-item { border-color: var(--in-border); font-weight: 500; }
    .settings-nav .list-group-item.active { background: #eef2f7; color: var(--bs-primary); border-color: var(--in-border); }
    @media (max-width: 991px) { .settings-nav { flex-direction: row; overflow-x: auto; } .settings-nav .list-group-item { white-space: nowrap; } }
  `,
})
export class SettingsLayoutComponent {
  protected readonly session = inject(SessionService);
}
