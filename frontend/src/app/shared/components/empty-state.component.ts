import { ChangeDetectionStrategy, Component, input } from '@angular/core';

@Component({
  selector: 'app-empty-state',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="text-center py-5 px-3">
      <div class="empty-icon mx-auto mb-3"><i class="bi {{ icon() }}"></i></div>
      <h2 class="h5 mb-1">{{ title() }}</h2>
      @if (message()) {
        <p class="text-muted-2 mb-3 mx-auto" style="max-width: 26rem">{{ message() }}</p>
      }
      <ng-content />
    </div>
  `,
  styles: `
    .empty-icon {
      width: 3rem; height: 3rem; border-radius: 50%;
      display: grid; place-items: center;
      background: #eef2f7; color: var(--bs-primary); font-size: 1.25rem;
    }
  `,
})
export class EmptyStateComponent {
  readonly icon = input('bi-inbox');
  readonly title = input.required<string>();
  readonly message = input('');
}
