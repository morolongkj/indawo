import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { PlatformService, PlatformTenantDetail, SubscriptionPayment } from './platform.service';
import { ModuleState, Plan } from '../settings/settings.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-platform-tenant-detail',
  imports: [DatePipe, FormsModule, PageHeaderComponent, StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (tenant(); as t) {
      <app-page-header [title]="t.name" [subtitle]="'/' + t.slug" [breadcrumbs]="[{ label: 'Organisations', link: '/platform/tenants' }, { label: t.name }]">
        <app-status-badge [status]="t.status" />
      </app-page-header>

      <div class="row g-4">
        <div class="col-lg-4">
          <div class="card mb-4">
            <div class="card-header">Status</div>
            <div class="card-body">
              <p class="small text-muted-2">Suspending or cancelling signs every user out immediately.</p>
              <div class="d-flex flex-wrap gap-2">
                @for (s of transitions(); track s) {
                  <button class="btn btn-sm" [class.btn-outline-danger]="s === 'suspended' || s === 'cancelled'" [class.btn-outline-primary]="s !== 'suspended' && s !== 'cancelled'" (click)="changeStatus(s)">
                    Set {{ s.replace('_', ' ') }}
                  </button>
                }
              </div>
            </div>
          </div>

          <div class="card mb-4">
            <div class="card-header">Subscription</div>
            <div class="card-body">
              @if (t.subscription.subscription; as sub) {
                <div class="fw-medium">{{ sub.plan.name }} <app-status-badge [status]="sub.status" /></div>
                <div class="small text-muted-2 mb-3">Since {{ sub.starts_at | date: 'mediumDate' }}{{ sub.trial_ends_at ? ' · trial ends ' + (sub.trial_ends_at | date: 'mediumDate') : '' }}</div>
              }
              <label class="form-label" for="plan">Change plan</label>
              <select id="plan" class="form-select form-select-sm mb-2" [(ngModel)]="selectedPlan">
                @for (p of plans(); track p.id) { <option [value]="p.id">{{ p.name }}</option> }
              </select>
              <div class="input-group input-group-sm mb-2">
                <span class="input-group-text">Trial days</span>
                <input type="number" min="0" class="form-control" [(ngModel)]="trialDays" />
              </div>
              <button class="btn btn-sm btn-primary" (click)="changePlan()">Apply plan</button>
            </div>
          </div>

          <div class="card mb-4">
            <div class="card-header">Subscription payments</div>
            <div class="card-body small">
              @if (t.subscription.subscription?.current_period_end) { <p class="mb-2">Paid until <strong>{{ t.subscription.subscription!.current_period_end | date: 'mediumDate' }}</strong></p> }
              <div class="row g-2 mb-2">
                <div class="col-5"><input type="number" min="0" step="0.01" class="form-control form-control-sm" placeholder="Amount (plan price)" [(ngModel)]="payment.amount" aria-label="Amount" /></div>
                <div class="col-7"><input class="form-control form-control-sm" placeholder="EFT / receipt reference" [(ngModel)]="payment.reference" aria-label="Reference" /></div>
                <div class="col-7"><select class="form-select form-select-sm" [(ngModel)]="payment.method" aria-label="Method"><option value="bank_transfer">Bank transfer</option><option value="cash">Cash</option><option value="card">Card</option><option value="mobile_money">Mobile money</option></select></div>
                <div class="col-5"><select class="form-select form-select-sm" [(ngModel)]="payment.billing_cycle" aria-label="Cycle"><option value="monthly">Monthly</option><option value="yearly">Yearly</option></select></div>
              </div>
              <button class="btn btn-sm btn-success" (click)="recordPayment()">Record payment &amp; renew</button>
              @for (p of payments(); track p.id) { <div class="d-flex justify-content-between border-top mt-2 pt-2"><span>{{ p.received_at | date: 'mediumDate' }} · {{ p.method.replace('_', ' ') }}@if (p.reference) { · {{ p.reference }} }</span><strong>{{ p.currency }} {{ p.amount }}</strong></div> }
            </div>
          </div>

          <div class="card">
            <div class="card-header">Limits</div>
            <div class="card-body small">
              @for (l of limitKeys; track l) {
                <div class="d-flex align-items-center gap-2 mb-2">
                  <span class="flex-fill">{{ l.replace('_', ' ') }} <span class="text-muted-2">({{ t.subscription.usage[l] ?? 0 }} used)</span></span>
                  <input type="number" min="0" class="form-control form-control-sm" style="width: 6rem" [placeholder]="t.subscription.limits[l] ?? '∞'" [(ngModel)]="overrides[l]" [attr.aria-label]="l + ' override'" />
                </div>
              }
              <div class="form-text mb-2">Leave blank to use the plan value.</div>
              <button class="btn btn-sm btn-outline-primary" (click)="saveLimits()">Save overrides</button>
            </div>
          </div>
        </div>

        <div class="col-lg-8">
          <div class="card">
            <div class="card-header">Modules</div>
            <ul class="list-group list-group-flush">
              @for (m of t.modules; track m.module_key) {
                <li class="list-group-item d-flex align-items-center gap-3">
                  <i class="bi {{ m.icon }} text-muted-2"></i>
                  <div class="flex-fill">
                    <span class="fw-medium">{{ m.name }}</span>
                    @if (m.is_core) { <span class="badge badge-soft bg-primary ms-1">Core</span> }
                    @if (m.availability === 'planned') { <span class="badge badge-soft bg-secondary ms-1">Planned</span> }
                    @if (!m.entitled && m.availability !== 'planned') { <span class="badge badge-soft bg-warning ms-1">Not in plan</span> }
                    @if (m.plan_override) { <span class="badge badge-soft bg-info ms-1">Override</span> }
                  </div>
                  @if (!m.is_core && m.availability === 'active') {
                    @if (m.enabled) {
                      <button class="btn btn-sm btn-outline-secondary" (click)="disable(m)">Disable</button>
                    } @else {
                      <button class="btn btn-sm btn-outline-primary" (click)="enable(m)">{{ m.entitled ? 'Enable' : 'Grant' }}</button>
                    }
                  } @else if (m.enabled) {
                    <span class="small text-success"><i class="bi bi-check-circle"></i> On</span>
                  }
                </li>
              }
            </ul>
          </div>
        </div>
      </div>
    }
  `,
})
export class PlatformTenantDetailPage {
  readonly id = input.required<string>();

  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);

  protected readonly tenant = signal<PlatformTenantDetail | null>(null);
  protected readonly plans = signal<Plan[]>([]);
  protected readonly limitKeys = ['users', 'branches', 'storage_mb', 'monthly_transactions'];
  protected overrides: Record<string, number | string> = {};
  protected selectedPlan = '';
  protected trialDays = 0;

  private readonly allowed: Record<string, string[]> = {
    trial: ['active', 'past_due', 'suspended', 'cancelled'],
    active: ['past_due', 'suspended', 'cancelled'],
    past_due: ['active', 'suspended', 'cancelled'],
    suspended: ['active', 'past_due', 'cancelled'],
    cancelled: ['active'],
  };
  protected readonly transitions = computed(() => this.allowed[this.tenant()?.status ?? ''] ?? []);

  ngOnInit(): void {
    this.load();
    this.platform.plans().subscribe((p) => this.plans.set(p));
  }

  private load(): void {
    this.platform.tenant(this.id()).subscribe((t) => this.set(t));
    this.loadPayments();
  }

  private set(t: PlatformTenantDetail): void {
    this.tenant.set(t);
    this.selectedPlan = t.subscription.subscription?.plan_id ?? '';
    this.overrides = {};
  }

  protected async changeStatus(status: string): Promise<void> {
    const ok = await this.confirm.ask({
      title: `Set status to ${status.replace('_', ' ')}?`,
      message: status === 'suspended' || status === 'cancelled' ? 'All users will be signed out and blocked.' : 'Users regain access immediately.',
      confirmLabel: 'Change status',
      danger: status === 'suspended' || status === 'cancelled',
    });
    if (ok) {
      this.platform.changeStatus(this.id(), status).subscribe({ next: (t) => { this.set(t); this.toast.success('Status updated.'); }, error: (e) => this.toast.error(errorMessage(e)) });
    }
  }

  protected readonly payments = signal<SubscriptionPayment[]>([]);
  protected payment: { amount: number | null; reference: string; method: string; billing_cycle: string } = { amount: null, reference: '', method: 'bank_transfer', billing_cycle: 'monthly' };

  protected loadPayments(): void { this.platform.subscriptionPayments(this.id()).subscribe({ next: (p) => this.payments.set(p) }); }

  protected recordPayment(): void {
    this.platform.recordSubscriptionPayment(this.id(), { ...this.payment, amount: this.payment.amount || undefined, reference: this.payment.reference || undefined }).subscribe({
      next: (r) => { this.toast.success(`Payment recorded — paid until ${r.period_end.slice(0, 10)}.`); this.payment = { amount: null, reference: '', method: 'bank_transfer', billing_cycle: 'monthly' }; this.loadPayments(); this.platform.tenant(this.id()).subscribe((t) => this.set(t)); },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }

  protected changePlan(): void {
    this.platform.changeSubscription(this.id(), { plan_id: this.selectedPlan, trial_days: Number(this.trialDays) || 0 }).subscribe({
      next: (t) => { this.set(t); this.toast.success('Subscription updated.'); },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  protected saveLimits(): void {
    const clean = Object.fromEntries(Object.entries(this.overrides).filter(([, v]) => v !== '' && v !== null));
    this.platform.updateLimits(this.id(), clean).subscribe({ next: (t) => { this.set(t); this.toast.success('Limits updated.'); }, error: (e) => this.toast.error(errorMessage(e)) });
  }

  protected enable(m: ModuleState): void {
    this.platform.enableModule(this.id(), m.module_key, !m.entitled).subscribe({ next: () => { this.load(); this.toast.success(`${m.name} enabled.`); }, error: (e) => this.toast.error(errorMessage(e)) });
  }

  protected disable(m: ModuleState): void {
    this.platform.disableModule(this.id(), m.module_key).subscribe({ next: () => { this.load(); this.toast.success(`${m.name} disabled.`); }, error: (e) => this.toast.error(errorMessage(e)) });
  }
}
