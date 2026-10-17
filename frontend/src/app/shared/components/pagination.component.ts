import { ChangeDetectionStrategy, Component, computed, input, output } from '@angular/core';
import { Pagination } from '../../core/models/api.models';

@Component({
  selector: 'app-pagination',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (pagination(); as p) {
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 border-top small">
        <span class="text-muted-2">{{ from() }}–{{ to() }} of {{ p.total }}</span>
        @if (p.last_page > 1) {
          <div class="btn-group btn-group-sm">
            <button class="btn btn-outline-secondary" [disabled]="p.page <= 1" (click)="pageChange.emit(p.page - 1)" aria-label="Previous page">
              <i class="bi bi-chevron-left"></i>
            </button>
            <span class="btn btn-outline-secondary disabled">{{ p.page }} / {{ p.last_page }}</span>
            <button class="btn btn-outline-secondary" [disabled]="p.page >= p.last_page" (click)="pageChange.emit(p.page + 1)" aria-label="Next page">
              <i class="bi bi-chevron-right"></i>
            </button>
          </div>
        }
      </div>
    }
  `,
})
export class PaginationComponent {
  readonly pagination = input<Pagination | null>(null);
  readonly pageChange = output<number>();

  protected readonly from = computed(() => {
    const p = this.pagination();
    return p && p.total ? (p.page - 1) * p.per_page + 1 : 0;
  });
  protected readonly to = computed(() => {
    const p = this.pagination();
    return p ? Math.min(p.page * p.per_page, p.total) : 0;
  });
}
