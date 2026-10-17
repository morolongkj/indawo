import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { PlatformService } from './platform.service';
import { AuditEntry } from '../settings/settings.service';
import { Pagination } from '../core/models/api.models';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { AuditTableComponent } from '../shared/components/audit-table.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';

@Component({
  selector: 'app-platform-audit',
  imports: [PageHeaderComponent, AuditTableComponent, PaginationComponent, TableSkeletonComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Audit log" subtitle="Platform-wide activity." />
    <div class="card">
      <div class="card-header bg-white d-flex flex-wrap gap-2">
        <input class="form-control form-control-sm w-auto" type="search" placeholder="Search" aria-label="Search" (change)="set('search', $any($event.target).value)" />
        <select class="form-select form-select-sm w-auto" aria-label="Actor" (change)="set('actor_type', $any($event.target).value)">
          <option value="">Any actor</option><option value="user">Tenant users</option><option value="platform">Platform admins</option><option value="system">System</option>
        </select>
      </div>
      @if (loading()) { <app-table-skeleton [rows]="8" /> } @else {
        <app-audit-table [entries]="entries()" [showTenant]="true" />
        <app-pagination [pagination]="pagination()" (pageChange)="set('page', $event)" />
      }
    </div>
  `,
})
export class PlatformAuditPage {
  private readonly platform = inject(PlatformService);
  protected readonly entries = signal<AuditEntry[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  private query: Record<string, string | number> = { page: 1 };

  constructor() {
    this.load();
  }

  protected set(key: string, value: string | number): void {
    this.query = { ...this.query, [key]: value, ...(key === 'page' ? {} : { page: 1 }) };
    this.load();
  }

  private load(): void {
    this.loading.set(true);
    this.platform.auditLogs({ ...this.query, per_page: 50 }).subscribe((r) => {
      this.entries.set(r.items);
      this.pagination.set(r.pagination);
      this.loading.set(false);
    });
  }
}
