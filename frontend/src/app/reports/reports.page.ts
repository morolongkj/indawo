import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { SessionService } from '../core/auth/session.service';
import { ApiService } from '../core/services/api.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { errorMessage } from '../shared/utils/form-errors';

interface Column { key: string; label: string; format?: 'money' | 'percent' | 'number'; }
interface Report {
  key: string; title: string; period: { from: string; to: string }; currency: string;
  summary: { label: string; value: number | string; format?: Column['format'] }[];
  tables: { title: string; columns: Column[]; rows: Record<string, string | number>[] }[];
}

/** Module-aware reports with CSV/PDF export. Only reports for enabled modules are offered. */
@Component({
  selector: 'app-reports-page',
  imports: [FormsModule, PageHeaderComponent, EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Reports" subtitle="Bookings, occupancy, finance, events, catering and housekeeping.">
      @if (report() && canExport) {
        <button class="btn btn-outline-secondary btn-icon" (click)="export('csv')"><i class="bi bi-filetype-csv"></i>CSV</button>
        <button class="btn btn-outline-secondary btn-icon" (click)="export('pdf')"><i class="bi bi-file-pdf"></i>PDF</button>
      }
    </app-page-header>
    @if (available().length) {
      <nav class="in-tabs">@for (r of available(); track r.key) { <button [class.active]="key() === r.key" (click)="key.set(r.key); run()">{{ r.title }}</button> }</nav>
      <div class="row g-2 mb-3 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label" for="rf">From</label><input id="rf" type="date" class="form-control" [(ngModel)]="from" /></div>
        <div class="col-6 col-md-2"><label class="form-label" for="rt">To</label><input id="rt" type="date" class="form-control" [(ngModel)]="to" /></div>
        @if (branches().length > 1) { <div class="col-12 col-md-3"><label class="form-label" for="rb">Branch</label><select id="rb" class="form-select" [(ngModel)]="branch"><option value="">All branches</option>@for (b of branches(); track b.id) { <option [value]="b.id">{{ b.name }}</option> }</select></div> }
        <div class="col-12 col-md-2"><button class="btn btn-primary w-100" [disabled]="loading()" (click)="run()">Run report</button></div>
      </div>
      @if (loading()) { <div class="py-5 text-center"><span class="spinner-border text-primary"></span></div> }
      @else if (report(); as r) {
        <section class="in-metrics">@for (m of r.summary; track m.label) { <article><span>{{ m.label }}</span><strong>{{ format(m.value, m.format, r.currency) }}</strong></article> }</section>
        @for (t of r.tables; track t.title) {
          <div class="card mb-3"><div class="card-header">{{ t.title }}</div>
            @if (t.rows.length) {
              <div class="table-responsive"><table class="table"><thead><tr>@for (c of t.columns; track c.key) { <th [class.text-end]="!!c.format">{{ c.label }}</th> }</tr></thead><tbody>
                @for (row of t.rows; track $index) { <tr>@for (c of t.columns; track c.key) { <td [class.text-end]="!!c.format" class="text-capitalize-first">{{ format(row[c.key], c.format, r.currency) }}</td> }</tr> }
              </tbody></table></div>
            } @else { <div class="card-body text-muted-2 small">No data for this period.</div> }
          </div>
        }
      }
    } @else { <div class="card"><app-empty-state icon="bi-bar-chart-line" title="No reports available" message="Reports appear for the modules your organisation has enabled." /></div> }
  `,
})
export class ReportsPage {
  private readonly api = inject(ApiService);
  private readonly toast = inject(ToastService);
  private readonly session = inject(SessionService);
  protected readonly canExport = inject(PermissionService).can('report.export');
  protected readonly branches = computed(() => this.session.tenant()?.branches ?? []);
  protected readonly available = signal<{ key: string; title: string }[]>([]);
  protected readonly key = signal('');
  protected readonly report = signal<Report | null>(null);
  protected readonly loading = signal(false);
  private readonly decimal = new DecimalPipe('en-US');
  protected from = new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10);
  protected to = new Date().toISOString().slice(0, 10);
  protected branch = '';

  constructor() {
    this.api.get<{ key: string; title: string }[]>('reports').subscribe({
      next: (list) => { this.available.set(list); if (list.length) { this.key.set(list[0].key); this.run(); } },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }

  protected run(): void {
    this.loading.set(true);
    this.api.get<Report>(`reports/${this.key()}`, this.query()).subscribe({
      next: (r) => { this.report.set(r); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected export(format: 'csv' | 'pdf'): void {
    this.api.download(`reports/${this.key()}/export`, `${this.key()}-report-${this.from}-to-${this.to}.${format}`, { ...this.query(), format }).subscribe({ error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected format(value: string | number | undefined, format: Column['format'] | undefined, currency: string): string {
    if (value === undefined || value === null) return '';
    if (format === 'money') return `${currency} ${this.decimal.transform(value, '1.2-2')}`;
    if (format === 'percent') return `${this.decimal.transform(value, '1.1-1')}%`;
    if (format === 'number') return this.decimal.transform(value, '1.0-2') ?? String(value);
    return String(value);
  }

  private query() { return { from: this.from, to: this.to, branch_id: this.branch }; }
}
