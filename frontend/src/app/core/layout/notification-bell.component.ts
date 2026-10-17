import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { ApiEnvelope } from '../models/api.models';
import { ApiService } from '../services/api.service';
import { HttpClient } from '@angular/common/http';

interface InboxItem { id: string; title: string; body: string | null; link: string | null; read_at: string | null; created_at: string; }

/** In-app notification inbox in the top bar. Rendered only when the Notifications module is enabled. */
@Component({
  selector: 'app-notification-bell',
  imports: [DatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styles: `
    .panel { position: absolute; right: 0; top: calc(100% + .4rem); width: min(360px, 92vw); max-height: 70vh; overflow-y: auto; z-index: 1050; }
    .dot { position: absolute; top: 2px; right: 2px; min-width: 16px; height: 16px; border-radius: 8px; background: #b42318; color: #fff; font-size: .62rem; display: grid; place-items: center; padding: 0 3px; }
    .item.unread { background: #f4f7fb; }
  `,
  template: `
    <div class="position-relative">
      <button class="btn btn-link text-body px-2 position-relative" aria-label="Notifications" [attr.aria-expanded]="open()" (click)="toggle()">
        <i class="bi bi-bell fs-5"></i>@if (unread() > 0) { <span class="dot">{{ unread() > 9 ? '9+' : unread() }}</span> }
      </button>
      @if (open()) {
        <div class="panel card shadow">
          <div class="card-header d-flex justify-content-between align-items-center py-2"><span>Notifications</span>@if (unread() > 0) { <button class="btn btn-sm btn-link p-0" (click)="markAll()">Mark all read</button> }</div>
          @for (n of items(); track n.id) {
            <button class="item list-group-item list-group-item-action border-0 border-bottom text-start px-3 py-2 w-100" [class.unread]="!n.read_at" (click)="go(n)">
              <div class="fw-medium small">{{ n.title }}</div>@if (n.body) { <div class="small text-muted-2">{{ n.body }}</div> }<div class="text-muted-2" style="font-size: .7rem">{{ n.created_at | date: 'short' }}</div>
            </button>
          } @empty { <div class="p-4 text-center small text-muted-2">You're all caught up.</div> }
        </div>
      }
    </div>
  `,
})
export class NotificationBellComponent {
  private readonly api = inject(ApiService);
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);
  protected readonly open = signal(false);
  protected readonly unread = signal(0);
  protected readonly items = signal<InboxItem[]>([]);

  constructor() {
    this.refresh();
    const timer = setInterval(() => this.refresh(), 60000);
    inject(DestroyRef).onDestroy(() => clearInterval(timer));
  }

  protected toggle(): void { this.open.update((v) => !v); if (this.open()) this.refresh(); }

  protected go(n: InboxItem): void {
    this.api.post(`notifications/${n.id}/read`).subscribe({ next: () => this.refresh() });
    this.open.set(false);
    if (n.link?.startsWith('/')) this.router.navigateByUrl(n.link);
  }

  protected markAll(): void { this.api.post('notifications/read').subscribe({ next: () => this.refresh() }); }

  private refresh(): void {
    this.http.get<ApiEnvelope<InboxItem[]> & { meta?: { unread?: number } }>(this.api.url('notifications'), { params: { per_page: 15 } }).subscribe({
      next: (res) => { this.items.set(res.data); this.unread.set(res.meta?.unread ?? 0); },
      error: () => undefined,
    });
  }
}
