import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

/** Read-only star rating: ★★★★☆ 4.2 (18). */
@Component({
  selector: 'app-star-rating',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <span class="d-inline-flex align-items-center gap-1 text-nowrap" [attr.aria-label]="label()" role="img">
      <span class="text-warning" aria-hidden="true">@for (s of stars(); track $index) { <i class="bi" [class]="s"></i> }</span>
      @if (showValue()) { <strong class="small">{{ value().toFixed(1) }}</strong> }
      @if (count() !== null) { <small class="text-muted-2">({{ count() }})</small> }
    </span>
  `,
})
export class StarRatingComponent {
  readonly value = input.required<number>();
  readonly count = input<number | null>(null);
  readonly showValue = input(true);
  protected readonly stars = computed(() => [1, 2, 3, 4, 5].map((n) => (this.value() >= n - 0.25 ? 'bi-star-fill' : this.value() >= n - 0.75 ? 'bi-star-half' : 'bi-star')));
  protected readonly label = computed(() => `Rated ${this.value().toFixed(1)} out of 5` + (this.count() !== null ? ` from ${this.count()} review${this.count() === 1 ? '' : 's'}` : ''));
}
