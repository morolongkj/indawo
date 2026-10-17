import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { SessionService } from '../core/auth/session.service';
import { ToastService } from '../core/services/toast.service';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';
import { CateringService, KitchenRow, KitchenSchedule, MEAL_TYPES, mealLabel } from './catering.service';

const NEXT: Record<string, string> = { pending: 'preparing', preparing: 'ready', ready: 'served' };

/** Today's kitchen run-sheet: what to prepare, when, for whom, and dietary counts. */
@Component({
  selector: 'app-kitchen-page',
  imports: [FormsModule, RouterLink, StatusBadgeComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styles: `
    .slot { display: grid; grid-template-columns: 64px 1fr; gap: .75rem; background: #fff; border: 1px solid var(--in-border); border-radius: .75rem; padding: .9rem; }
    .slot .time { font-weight: 700; font-size: 1.05rem; }
    .qty { font-size: 1.25rem; font-weight: 700; }
    .totals span { background: #fff; border: 1px solid var(--in-border); border-radius: 999px; padding: .3rem .75rem; font-size: .8rem; }
  `,
  template: `
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div><h1 class="h3 mb-0">Kitchen schedule</h1><span class="text-muted-2 small">Confirmed catering only</span></div>
      <a routerLink="/catering" class="small">Catering orders</a>
    </div>
    <div class="row g-2 mb-3">
      <div class="col-6 col-md-3"><input type="date" class="form-control" [ngModel]="date()" (ngModelChange)="date.set($event); load()" aria-label="Date" /></div>
      <div class="col-6 col-md-3"><select class="form-select" [ngModel]="mealType()" (ngModelChange)="mealType.set($event); load()" aria-label="Meal"><option value="">All meals</option>@for (m of mealTypes; track m) { <option [value]="m">{{ label(m) }}</option> }</select></div>
      @if (branches().length > 1) { <div class="col-12 col-md-3"><select class="form-select" [ngModel]="branch()" (ngModelChange)="branch.set($event); load()" aria-label="Branch"><option value="">All branches</option>@for (b of branches(); track b.id) { <option [value]="b.id">{{ b.name }}</option> }</select></div> }
    </div>
    @if (schedule(); as s) {
      <div class="totals d-flex flex-wrap gap-2 mb-3">@for (t of totalsList(); track t.meal) { <span><strong>{{ t.qty }}</strong> {{ label(t.meal) }}</span> }</div>
      <div class="d-grid gap-2">
        @for (row of s.items; track row.id) {
          <article class="slot">
            <div class="time">{{ row.service_time?.slice(0, 5) ?? '—' }}</div>
            <div>
              <div class="d-flex flex-wrap justify-content-between gap-2">
                <div><strong>{{ row.event_name ?? row.title }}</strong><div class="small text-muted-2">{{ label(row.meal_type) }} · {{ row.description }}@if (row.location) { · {{ row.location }} }@if (row.booking_number) { · {{ row.booking_number }} }</div></div>
                <div class="text-end"><div class="qty">× {{ row.quantity }}</div><app-status-badge [status]="row.status ?? 'pending'" /></div>
              </div>
              @if (row.dietary.length) { <div class="small mt-2">@for (d of row.dietary; track $index) { <span class="badge badge-soft bg-warning me-1">{{ d.quantity }} {{ d.requirement.replace('_', ' ') }}@if (d.notes) { ({{ d.notes }}) }</span> }</div> }
              @if (row.kitchen_notes) { <div class="small text-muted-2 mt-1"><i class="bi bi-sticky me-1"></i>{{ row.kitchen_notes }}</div> }
              @if (next(row); as n) { <button class="btn btn-sm btn-outline-primary mt-2" [disabled]="busy()" (click)="advance(row, n)">Mark {{ n }}</button> }
            </div>
          </article>
        } @empty { <div class="card card-body text-center text-muted-2">Nothing scheduled for this day.</div> }
      </div>
    } @else { <div class="py-5 text-center"><span class="spinner-border text-primary"></span></div> }
  `,
})
export class KitchenPage {
  private readonly service = inject(CateringService);
  private readonly toast = inject(ToastService);
  private readonly session = inject(SessionService);
  protected readonly mealTypes = MEAL_TYPES;
  protected readonly label = mealLabel;
  protected readonly branches = computed(() => this.session.tenant()?.branches ?? []);
  protected readonly date = signal(new Date().toISOString().slice(0, 10));
  protected readonly mealType = signal('');
  protected readonly branch = signal('');
  protected readonly schedule = signal<KitchenSchedule | null>(null);
  protected readonly busy = signal(false);
  protected readonly totalsList = computed(() => Object.entries(this.schedule()?.totals ?? {}).map(([meal, qty]) => ({ meal, qty })));

  constructor() { this.load(); }

  protected load(): void {
    this.service.kitchen({ date: this.date(), meal_type: this.mealType(), branch_id: this.branch() }).subscribe({ next: (s) => this.schedule.set(s), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected next(row: KitchenRow): string | null { return NEXT[row.status ?? 'pending'] ?? null; }

  protected advance(row: KitchenRow, status: string): void {
    this.busy.set(true);
    this.service.itemStatus(row.id, status).subscribe({ next: () => { this.busy.set(false); this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }
}
