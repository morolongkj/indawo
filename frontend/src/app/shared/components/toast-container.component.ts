import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { ToastService } from '../../core/services/toast.service';

@Component({
  selector: 'app-toasts',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="toast-stack" aria-live="polite">
      @for (toast of toasts.toasts(); track toast.id) {
        <div class="toast show align-items-center border-0 text-bg-{{ toast.type }}" role="status">
          <div class="d-flex">
            <div class="toast-body">{{ toast.message }}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Dismiss" (click)="toasts.dismiss(toast.id)"></button>
          </div>
        </div>
      }
    </div>
  `,
  styles: `
    .toast-stack { position: fixed; bottom: 1rem; right: 1rem; z-index: 1090; display: grid; gap: 0.5rem; }
    @media (max-width: 575px) { .toast-stack { left: 1rem; } .toast { width: auto; } }
  `,
})
export class ToastContainerComponent {
  protected readonly toasts = inject(ToastService);
}
