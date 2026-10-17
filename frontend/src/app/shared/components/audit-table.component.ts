import { ChangeDetectionStrategy, Component, input, signal } from '@angular/core';
import { DatePipe, JsonPipe } from '@angular/common';

export interface AuditRow {
  id: string;
  tenant_id: string | null;
  actor_type: string;
  user_name: string | null;
  action: string;
  entity: string | null;
  entity_id: string | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  metadata: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

/** Shared by the tenant and platform audit log pages. Rows expand to show changes. */
@Component({
  selector: 'app-audit-table',
  imports: [DatePipe, JsonPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="table-responsive">
      <table class="table table-hover">
        <thead>
          <tr><th>When</th><th>Action</th><th class="d-none d-md-table-cell">Who</th><th class="d-none d-lg-table-cell">Entity</th>
            @if (showTenant()) { <th class="d-none d-lg-table-cell">Tenant</th> }
          </tr>
        </thead>
        <tbody>
          @for (e of entries(); track e.id) {
            <tr (click)="expanded.set(expanded() === e.id ? null : e.id)">
              <td class="small text-nowrap">{{ e.created_at | date: 'medium' }}</td>
              <td><code class="text-body small">{{ e.action }}</code></td>
              <td class="small d-none d-md-table-cell">{{ e.user_name || e.actor_type }}</td>
              <td class="small text-muted-2 d-none d-lg-table-cell">{{ e.entity }}</td>
              @if (showTenant()) { <td class="small text-muted-2 d-none d-lg-table-cell text-truncate" style="max-width: 10rem">{{ e.tenant_id || 'platform' }}</td> }
            </tr>
            @if (expanded() === e.id) {
              <tr class="bg-light">
                <td [attr.colspan]="showTenant() ? 5 : 4">
                  <div class="row g-3 small">
                    <div class="col-md-6"><div class="small-caps mb-1">Before</div><pre class="mb-0">{{ e.old_values | json }}</pre></div>
                    <div class="col-md-6"><div class="small-caps mb-1">After</div><pre class="mb-0">{{ e.new_values | json }}</pre></div>
                    <div class="col-12 text-muted-2">IP {{ e.ip_address || '—' }} · {{ e.entity }} {{ e.entity_id }}</div>
                  </div>
                </td>
              </tr>
            }
          }
        </tbody>
      </table>
    </div>
  `,
  styles: `pre { white-space: pre-wrap; word-break: break-word; font-size: 0.75rem; }`,
})
export class AuditTableComponent {
  readonly entries = input.required<AuditRow[]>();
  readonly showTenant = input(false);
  protected readonly expanded = signal<string | null>(null);
}
