import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { PlatformDashboard, PlatformService } from './platform.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';

@Component({
  selector: 'app-platform-dashboard',
  imports: [DecimalPipe, DatePipe, RouterLink, PageHeaderComponent, StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Platform overview" subtitle="Organisations, plans and trials across Indawo." />
    @if (data(); as d) {
      <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Organisations</div><div class="fs-3 fw-semibold">{{ d.tenants_total }}</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Active</div><div class="fs-3 fw-semibold">{{ d.tenants_by_status['active'] }}</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">In trial</div><div class="fs-3 fw-semibold">{{ d.tenants_by_status['trial'] }}</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Suspended</div><div class="fs-3 fw-semibold">{{ d.tenants_by_status['suspended'] }}</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">MRR estimate</div><div class="fs-5 fw-semibold">@for (m of d.mrr_estimate; track m.currency) { <div>{{ m.currency }} {{ m.amount | number: '1.0-0' }}</div> } @empty { — }</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Marketplace bookings</div><div class="fs-3 fw-semibold">{{ d.marketplace_bookings }}</div><small class="text-muted-2">{{ d.marketplace_bookings_30d }} in 30 days</small></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Commission earned</div><div class="fs-5 fw-semibold">@for (c of d.commission_earned; track c.currency + c.status) { <div>{{ c.currency }} {{ c.amount | number: '1.2-2' }} <small class="text-muted-2">{{ c.status }}</small></div> } @empty { — }</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Active adverts / promotions</div><div class="fs-3 fw-semibold">{{ d.active_adverts }} / {{ d.active_promotions }}</div></div></div></div>
        <div class="col-6 col-xl-3"><div class="card"><div class="card-body"><div class="small-caps mb-2">Users</div><div class="fs-3 fw-semibold">{{ d.users_total }}</div></div></div></div>
      </div>
      <div class="row g-3">
        <div class="col-lg-4">
          <div class="card h-100"><div class="card-header">By status</div>
            <ul class="list-group list-group-flush">
              @for (s of statuses; track s) {
                <li class="list-group-item d-flex justify-content-between"><app-status-badge [status]="s" /><span>{{ d.tenants_by_status[s] ?? 0 }}</span></li>
              }
            </ul>
          </div>
        </div>
        <div class="col-lg-4">
          <div class="card h-100"><div class="card-header">By plan</div>
            <ul class="list-group list-group-flush">
              @for (p of d.tenants_by_plan; track p.code) {
                <li class="list-group-item d-flex justify-content-between"><span>{{ p.name }}</span><span>{{ p.tenants }}</span></li>
              } @empty { <li class="list-group-item text-muted-2 small">No subscriptions yet.</li> }
            </ul>
          </div>
        </div>
        <div class="col-lg-4">
          <div class="card h-100"><div class="card-header">Trials ending within 7 days</div>
            <ul class="list-group list-group-flush">
              @for (t of d.trials_ending; track t.id) {
                <a class="list-group-item list-group-item-action d-flex justify-content-between" [routerLink]="['/platform/tenants', t.id]">
                  <span>{{ t.name }}</span><span class="small text-muted-2">{{ t.trial_ends_at | date: 'mediumDate' }}</span>
                </a>
              } @empty { <li class="list-group-item text-muted-2 small">None.</li> }
            </ul>
          </div>
        </div>
      </div>
    } @else {
      <div class="card"><div class="card-body"><span class="skeleton mb-3"></span><span class="skeleton"></span></div></div>
    }
  `,
})
export class PlatformDashboardPage {
  protected readonly data = signal<PlatformDashboard | null>(null);
  protected readonly statuses = ['trial', 'active', 'past_due', 'suspended', 'cancelled'];

  constructor() {
    inject(PlatformService).dashboard().subscribe((d) => this.data.set(d));
  }
}
