import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';

export interface Crumb {
  label: string;
  link?: string;
}

@Component({
  selector: 'app-page-header',
  imports: [RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (breadcrumbs().length) {
      <nav aria-label="breadcrumb" class="mb-1">
        <ol class="breadcrumb small mb-0">
          @for (crumb of breadcrumbs(); track crumb.label) {
            @if (crumb.link) {
              <li class="breadcrumb-item"><a [routerLink]="crumb.link">{{ crumb.label }}</a></li>
            } @else {
              <li class="breadcrumb-item active" aria-current="page">{{ crumb.label }}</li>
            }
          }
        </ol>
      </nav>
    }
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
      <div>
        <h1 class="h3 mb-0">{{ title() }}</h1>
        @if (subtitle()) {
          <p class="text-muted-2 mb-0 mt-1">{{ subtitle() }}</p>
        }
      </div>
      <div class="d-flex gap-2"><ng-content /></div>
    </div>
  `,
})
export class PageHeaderComponent {
  readonly title = input.required<string>();
  readonly subtitle = input<string>('');
  readonly breadcrumbs = input<Crumb[]>([]);
}
