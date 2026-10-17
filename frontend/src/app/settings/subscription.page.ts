import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { CurrencyPipe, DatePipe } from '@angular/common';
import { Plan, SettingsService, SubscriptionSummary } from './settings.service';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';

const LIMIT_LABELS: Record<string, string> = {
  users: 'Users',
  branches: 'Branches',
  storage_mb: 'Storage (MB)',
  monthly_transactions: 'Transactions / month',
};

@Component({
  selector: 'app-subscription-settings',
  imports: [DatePipe, CurrencyPipe, StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (summary(); as s) {
      <div class="card mb-4">
        <div class="card-header d-flex align-items-center">
          Current plan
          <app-status-badge class="ms-auto" [status]="s.tenant_status" />
        </div>
        <div class="card-body">
          @if (s.subscription; as sub) {
            <div class="d-flex flex-wrap align-items-end gap-3 mb-4">
              <div>
                <div class="fs-4 fw-semibold">{{ sub.plan.name }}</div>
                <div class="small text-muted-2">
                  @if (sub.status === 'trialing') {
                    Trial ends {{ sub.trial_ends_at | date: 'mediumDate' }}
                  } @else {
                    Renews {{ sub.current_period_end | date: 'mediumDate' }} · {{ sub.billing_cycle }}
                  }
                </div>
              </div>
            </div>
            <div class="row g-3">
              @for (limit of limits(); track limit.key) {
                <div class="col-sm-6">
                  <div class="d-flex justify-content-between small mb-1">
                    <span>{{ limit.label }}</span>
                    <span class="text-muted-2">{{ limit.used }} / {{ limit.max === null ? 'Unlimited' : limit.max }}</span>
                  </div>
                  <div class="progress" style="height: 6px" role="progressbar" [attr.aria-label]="limit.label">
                    <div class="progress-bar" [class.bg-warning]="limit.pct >= 80" [class.bg-danger]="limit.pct >= 100" [style.width.%]="limit.pct"></div>
                  </div>
                </div>
              }
            </div>
          } @else {
            <p class="mb-0 text-muted-2">No active subscription. Please contact support.</p>
          }
        </div>
      </div>
    }

    <h2 class="small-caps mb-2">Available plans</h2>
    <div class="row g-3">
      @for (plan of plans(); track plan.id) {
        <div class="col-md-4">
          <div class="card h-100" [class.border-primary]="plan.id === summary()?.subscription?.plan_id">
            <div class="card-body d-flex flex-column">
              <div class="fw-semibold">{{ plan.name }}</div>
              <div class="fs-4 fw-semibold my-2">{{ +plan.price_monthly | currency: plan.currency : 'symbol' : '1.0-0' }}<span class="fs-6 text-muted-2 fw-normal">/mo</span></div>
              <p class="small text-muted-2">{{ plan.description }}</p>
              <ul class="small list-unstyled d-grid gap-1 mb-3">
                <li><i class="bi bi-people me-2 text-muted-2"></i>{{ plan.max_users ?? 'Unlimited' }} users</li>
                <li><i class="bi bi-geo-alt me-2 text-muted-2"></i>{{ plan.max_branches ?? 'Unlimited' }} branches</li>
                <li><i class="bi bi-puzzle me-2 text-muted-2"></i>{{ plan.modules.length }} modules</li>
              </ul>
              @if (plan.id === summary()?.subscription?.plan_id) {
                <span class="badge badge-soft bg-primary align-self-start mt-auto">Current plan</span>
              } @else {
                <span class="small text-muted-2 mt-auto">Contact support to change plan.</span>
              }
            </div>
          </div>
        </div>
      }
    </div>
  `,
})
export class SubscriptionSettingsPage {
  private readonly settings = inject(SettingsService);

  protected readonly summary = signal<SubscriptionSummary | null>(null);
  protected readonly plans = signal<Plan[]>([]);

  protected readonly limits = computed(() => {
    const s = this.summary();
    if (!s) {
      return [];
    }
    return Object.entries(s.limits).map(([key, max]) => {
      const used = s.usage[key] ?? 0;
      return { key, label: LIMIT_LABELS[key] ?? key, used, max, pct: max ? Math.min(100, Math.round((used / max) * 100)) : max === 0 ? 100 : 0 };
    });
  });

  constructor() {
    this.settings.subscription().subscribe((s) => this.summary.set(s));
    this.settings.plans().subscribe((p) => this.plans.set(p));
  }
}
