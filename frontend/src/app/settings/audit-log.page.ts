import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { AuditEntry, SettingsService } from './settings.service';
import { Pagination } from '../core/models/api.models';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { AuditTableComponent } from '../shared/components/audit-table.component';

@Component({
  selector: 'app-audit-log-page',
  imports: [TableSkeletonComponent, PaginationComponent, EmptyStateComponent, AuditTableComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="card">
      <div class="card-header bg-white d-flex flex-wrap gap-2 align-items-center">
        <span class="me-auto">Audit log</span>
        <input class="form-control form-control-sm w-auto" type="search" placeholder="Search action or user" aria-label="Search audit log"
               (change)="search($any($event.target).value)" />
        <input class="form-control form-control-sm w-auto" type="date" aria-label="From date" (change)="setDate('from', $any($event.target).value)" />
        <input class="form-control form-control-sm w-auto" type="date" aria-label="To date" (change)="setDate('to', $any($event.target).value)" />
      </div>
      @if (loading()) {
        <app-table-skeleton [rows]="8" [cols]="4" />
      } @else if (entries().length === 0) {
        <app-empty-state icon="bi-journal-text" title="No activity found" />
      } @else {
        <app-audit-table [entries]="entries()" />
        <app-pagination [pagination]="pagination()" (pageChange)="go($event)" />
      }
    </div>
  `,
})
export class AuditLogPage {
  private readonly settings = inject(SettingsService);

  protected readonly entries = signal<AuditEntry[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  private query: Record<string, string | number> = { page: 1 };

  constructor() {
    this.load();
  }

  protected search(term: string): void {
    this.query = { ...this.query, search: term, page: 1 };
    this.load();
  }

  protected setDate(key: 'from' | 'to', value: string): void {
    this.query = { ...this.query, [key]: value, page: 1 };
    this.load();
  }

  protected go(page: number): void {
    this.query = { ...this.query, page };
    this.load();
  }

  private load(): void {
    this.loading.set(true);
    this.settings.auditLogs({ ...this.query, per_page: 50 }).subscribe((res) => {
      this.entries.set(res.items);
      this.pagination.set(res.pagination);
      this.loading.set(false);
    });
  }
}
