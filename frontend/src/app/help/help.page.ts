import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { ApiService } from '../core/services/api.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { errorMessage } from '../shared/utils/form-errors';

interface RoleManual { key: string; title: string; audience: string; yours: boolean; }

/** Downloadable PDF user manuals: a personal guide plus role manuals. */
@Component({
  selector: 'app-help-page',
  imports: [PageHeaderComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="User manual" subtitle="Step-by-step guides as PDF files you can read, print or share." />

    <div class="card border-0 mb-4">
      <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <i class="bi bi-person-badge fs-2 text-primary"></i>
        <div class="flex-grow-1">
          <h2 class="h6 mb-1">Your guide</h2>
          <p class="small text-muted-2 mb-0">Covers exactly the screens you can use, based on your role, your permissions and the modules your organisation has switched on.</p>
        </div>
        <button class="btn btn-primary" type="button" [disabled]="busy() === 'mine'" (click)="download('mine', 'indawo-user-manual-my-guide.pdf')">
          @if (busy() === 'mine') { <span class="spinner-border spinner-border-sm me-1"></span> } @else { <i class="bi bi-download me-1"></i> }Download my guide
        </button>
      </div>
    </div>

    @if (roles().length) {
      <div class="card border-0">
        <div class="card-header">Manuals by role</div>
        <div class="list-group list-group-flush">
          @for (role of roles(); track role.key) {
            <div class="list-group-item d-flex flex-wrap align-items-center gap-3 py-3">
              <div class="flex-grow-1">
                <strong>{{ role.title }}</strong>@if (role.yours) { <span class="badge badge-soft bg-primary ms-2">Your role</span> }
                <div class="small text-muted-2">{{ role.audience }}</div>
              </div>
              <button class="btn btn-sm btn-outline-primary" type="button" [disabled]="busy() === role.key" (click)="download(role.key, fileName(role.key))">
                @if (busy() === role.key) { <span class="spinner-border spinner-border-sm me-1"></span> } @else { <i class="bi bi-file-earmark-pdf me-1"></i> }PDF
              </button>
            </div>
          }
        </div>
      </div>
    }
  `,
})
export class HelpPage {
  private readonly api = inject(ApiService);
  private readonly toast = inject(ToastService);
  protected readonly roles = signal<RoleManual[]>([]);
  protected readonly busy = signal<string | null>(null);

  constructor() {
    this.api.get<{ roles: RoleManual[] }>('help/manuals').subscribe({ next: (r) => this.roles.set(r.roles), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected fileName(key: string): string { return `indawo-user-manual-${key.replaceAll('_', '-')}.pdf`; }

  protected download(key: string, name: string): void {
    this.busy.set(key);
    this.api.download(`help/manuals/${key}`, name).subscribe({
      next: () => this.busy.set(null),
      error: (err) => { this.busy.set(null); this.toast.error(errorMessage(err)); },
    });
  }
}
