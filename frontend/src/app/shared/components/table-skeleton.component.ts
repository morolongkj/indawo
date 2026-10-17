import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

/** Loading placeholder for tables and lists. */
@Component({
  selector: 'app-table-skeleton',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="p-3" aria-busy="true" aria-label="Loading">
      @for (row of rowList(); track row) {
        <div class="d-flex gap-3 py-2">
          @for (col of colList(); track col) {
            <span class="skeleton flex-fill" [style.max-width.%]="col === 0 ? 30 : 100"></span>
          }
        </div>
      }
    </div>
  `,
})
export class TableSkeletonComponent {
  readonly rows = input(5);
  readonly cols = input(4);
  protected readonly rowList = computed(() => Array.from({ length: this.rows() }, (_, i) => i));
  protected readonly colList = computed(() => Array.from({ length: this.cols() }, (_, i) => i));
}
