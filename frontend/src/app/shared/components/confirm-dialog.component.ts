import { ChangeDetectionStrategy, Component, Injectable, inject, signal } from '@angular/core';

interface ConfirmRequest {
  title: string;
  message: string;
  confirmLabel: string;
  danger: boolean;
  resolve: (ok: boolean) => void;
}

/** await confirm.ask({...}) → true/false */
@Injectable({ providedIn: 'root' })
export class ConfirmService {
  readonly current = signal<ConfirmRequest | null>(null);

  ask(options: { title: string; message: string; confirmLabel?: string; danger?: boolean }): Promise<boolean> {
    return new Promise((resolve) => {
      this.current.set({ confirmLabel: 'Confirm', danger: false, ...options, resolve });
    });
  }

  answer(ok: boolean): void {
    this.current()?.resolve(ok);
    this.current.set(null);
  }
}

@Component({
  selector: 'app-confirm-dialog',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (confirm.current(); as req) {
      <div class="in-backdrop" (click)="confirm.answer(false)"></div>
      <div class="modal d-block" role="alertdialog" aria-modal="true" style="z-index: 1050" (keydown.escape)="confirm.answer(false)">
        <div class="modal-dialog modal-dialog-centered modal-sm">
          <div class="modal-content border-0 shadow">
            <div class="modal-body p-4">
              <h2 class="h5 mb-2">{{ req.title }}</h2>
              <p class="text-muted-2 mb-0">{{ req.message }}</p>
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4">
              <button class="btn btn-light" (click)="confirm.answer(false)">Cancel</button>
              <button class="btn" [class.btn-danger]="req.danger" [class.btn-primary]="!req.danger" (click)="confirm.answer(true)">
                {{ req.confirmLabel }}
              </button>
            </div>
          </div>
        </div>
      </div>
    }
  `,
})
export class ConfirmDialogComponent {
  protected readonly confirm = inject(ConfirmService);
}
