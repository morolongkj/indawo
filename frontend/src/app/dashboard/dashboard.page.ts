import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService } from '../core/services/api.service';
import { SessionService } from '../core/auth/session.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';

interface DashboardCard {
  key: string;
  module: string;
  label: string;
  icon: string;
  route?: string;
  value: number | string;
}

/**
 * Cards are contributed by enabled modules on the backend; a disabled module's
 * cards never arrive, so nothing needs hiding here.
 */
@Component({
  selector: 'app-dashboard-page',
  imports: [RouterLink, PageHeaderComponent, EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header [title]="greeting()" [subtitle]="session.organisation()?.name ?? ''" />

    @if (loading()) {
      <div class="row g-3">
        @for (i of [1, 2, 3, 4]; track i) {
          <div class="col-sm-6 col-xl-3"><div class="card"><div class="card-body"><span class="skeleton mb-3" style="width: 40%"></span><span class="skeleton" style="height: 1.5rem; width: 30%"></span></div></div></div>
        }
      </div>
    } @else if (cards().length) {
      <div class="row g-3">
        @for (card of cards(); track card.key) {
          <div class="col-sm-6 col-xl-3">
            <a class="card stat-card h-100 text-body" [routerLink]="card.route ?? null">
              <div class="card-body d-flex align-items-start justify-content-between">
                <div>
                  <div class="small-caps mb-2">{{ card.label }}</div>
                  <div class="stat-value">{{ card.value }}</div>
                </div>
                <span class="stat-icon"><i class="bi {{ card.icon }}"></i></span>
              </div>
            </a>
          </div>
        }
      </div>
    } @else {
      <div class="card"><app-empty-state icon="bi-speedometer2" title="Nothing to show yet" message="Dashboard cards appear here as you enable modules." /></div>
    }

    <div class="row g-3 mt-1">
      <div class="col-lg-7">
        <div class="card h-100">
          <div class="card-header">Getting started</div>
          <ul class="list-group list-group-flush">
            <li class="list-group-item d-flex gap-3 py-3">
              <i class="bi bi-building text-primary"></i>
              <div><div class="fw-medium">Complete your organisation profile</div><div class="small text-muted-2">Contact details, currency and timezone.</div></div>
              <a routerLink="/settings/general" class="ms-auto small align-self-center">Open</a>
            </li>
            <li class="list-group-item d-flex gap-3 py-3">
              <i class="bi bi-palette text-primary"></i>
              <div><div class="fw-medium">Add your branding</div><div class="small text-muted-2">Logo and colours for your public booking page.</div></div>
              <a routerLink="/settings/branding" class="ms-auto small align-self-center">Open</a>
            </li>
            <li class="list-group-item d-flex gap-3 py-3">
              <i class="bi bi-people text-primary"></i>
              <div><div class="fw-medium">Invite your team</div><div class="small text-muted-2">Give each person a role and branch access.</div></div>
              <a routerLink="/users" class="ms-auto small align-self-center">Open</a>
            </li>
          </ul>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="card h-100">
          <div class="card-header">Your modules</div>
          <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
              @for (m of session.tenant()?.modules ?? []; track m) {
                <span class="badge badge-soft bg-primary text-capitalize">{{ m }}</span>
              }
            </div>
            <a routerLink="/settings/modules" class="small">Manage modules <i class="bi bi-arrow-right"></i></a>
          </div>
        </div>
      </div>
    </div>
  `,
  styles: `
    .stat-card { transition: box-shadow 0.15s ease, transform 0.15s ease; }
    .stat-card:hover { box-shadow: var(--bs-box-shadow); transform: translateY(-1px); }
    .stat-value { font-size: 1.625rem; font-weight: 600; line-height: 1; color: #111827; }
    .stat-icon { width: 2.25rem; height: 2.25rem; border-radius: 0.5rem; display: grid; place-items: center; background: #eef2f7; color: var(--bs-primary); }
  `,
})
export class DashboardPage {
  protected readonly session = inject(SessionService);
  private readonly api = inject(ApiService);

  protected readonly loading = signal(true);
  protected readonly cards = signal<DashboardCard[]>([]);

  protected readonly greeting = computed(() => {
    const hour = new Date().getHours();
    const part = hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
    const first = this.session.user()?.name.split(' ')[0] ?? '';
    return `${part}, ${first}`;
  });

  constructor() {
    this.api.get<{ cards: DashboardCard[] }>('dashboard').subscribe({
      next: (res) => {
        this.cards.set(res.cards);
        this.loading.set(false);
      },
      error: () => this.loading.set(false),
    });
  }
}
