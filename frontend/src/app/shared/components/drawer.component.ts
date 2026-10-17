import { ChangeDetectionStrategy, Component, HostListener, input, output } from '@angular/core';

/**
 * Right-hand side panel for create/edit forms. Pure Angular (no Bootstrap JS).
 * Full-width on phones.
 */
@Component({
  selector: 'app-drawer',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (open()) {
      <div class="in-backdrop" (click)="closed.emit()"></div>
      <aside class="drawer" role="dialog" aria-modal="true" [attr.aria-label]="title()" [style.--drawer-width]="width()">
        <header class="d-flex align-items-center justify-content-between px-4 py-3 border-bottom">
          <h2 class="h5 mb-0">{{ title() }}</h2>
          <button type="button" class="btn-close" aria-label="Close" (click)="closed.emit()"></button>
        </header>
        <div class="drawer-body px-4 py-3"><ng-content /></div>
        <footer class="px-4 py-3 border-top bg-white d-flex justify-content-end gap-2">
          <ng-content select="[drawer-footer]" />
        </footer>
      </aside>
    }
  `,
  styles: `
    .drawer {
      position: fixed; top: 0; right: 0; bottom: 0; z-index: 1045;
      width: min(100vw, var(--drawer-width, 480px));
      background: #fff; display: flex; flex-direction: column;
      box-shadow: -8px 0 24px rgba(16, 24, 40, 0.12);
      animation: slide 0.18s ease-out;
    }
    .drawer-body { flex: 1; overflow-y: auto; }
    @keyframes slide { from { transform: translateX(24px); opacity: 0.6; } to { transform: none; opacity: 1; } }
  `,
})
export class DrawerComponent {
  readonly open = input(false);
  readonly title = input('');
  readonly width = input('480px');
  readonly closed = output<void>();

  @HostListener('document:keydown.escape')
  onEscape(): void {
    if (this.open()) {
      this.closed.emit();
    }
  }
}
