import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { filter } from 'rxjs';
import { SessionService } from '../core/auth/session.service';
import { AuthService } from '../core/auth/auth.service';
import { ApiService } from '../core/services/api.service';

@Component({
  selector: 'app-platform-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: '../core/layout/shell.scss',
  template: `
    <div class="shell" [class.sidebar-open]="sidebarOpen()">
      <aside class="sidebar" aria-label="Platform navigation">
        <a class="brand" routerLink="/platform">
          <span class="brand-mark">I</span>
          <span class="brand-name">Indawo <span class="badge bg-warning text-dark ms-1" style="font-size: 0.625rem">ADMIN</span></span>
        </a>
        <nav class="nav-scroll">
          <div class="nav-section">Platform</div>
          @for (item of items; track item.route) {
            <a class="nav-link" [routerLink]="item.route" routerLinkActive="active" [routerLinkActiveOptions]="{ exact: item.exact ?? false }">
              <i class="bi {{ item.icon }}"></i><span>{{ item.label }}</span>
            </a>
          }
        </nav>
      </aside>
      <div class="sidebar-backdrop" (click)="sidebarOpen.set(false)"></div>
      <div class="main">
        <header class="topbar">
          <button class="btn btn-link text-body d-lg-none px-2" aria-label="Open menu" (click)="sidebarOpen.set(true)"><i class="bi bi-list fs-4"></i></button>
          <div class="ms-auto d-flex align-items-center gap-3">
            <span class="small text-muted-2 d-none d-sm-inline">{{ session.user()?.email }}</span>
            <button class="btn btn-sm btn-link text-decoration-none" (click)="downloadManual()"><i class="bi bi-book me-1"></i>User manual</button>
            <button class="btn btn-sm btn-outline-secondary" (click)="logout()"><i class="bi bi-box-arrow-right me-1"></i>Sign out</button>
          </div>
        </header>
        <main class="content"><router-outlet /></main>
      </div>
    </div>
  `,
})
export class PlatformShellComponent {
  protected readonly session = inject(SessionService);
  private readonly auth = inject(AuthService);
  private readonly api = inject(ApiService);
  protected readonly sidebarOpen = signal(false);

  protected readonly items = [
    { label: 'Overview', icon: 'bi-speedometer2', route: '/platform', exact: true },
    { label: 'Organisations', icon: 'bi-buildings', route: '/platform/tenants' },
    { label: 'Plans', icon: 'bi-layers', route: '/platform/plans' },
    { label: 'Modules & features', icon: 'bi-puzzle', route: '/platform/modules' },
    { label: 'Adverts', icon: 'bi-megaphone', route: '/platform/adverts' },
    { label: 'Commissions & promotions', icon: 'bi-cash-stack', route: '/platform/monetisation' },
    { label: 'Audit log', icon: 'bi-journal-text', route: '/platform/audit-log' },
    { label: 'Settings', icon: 'bi-gear', route: '/platform/settings' },
  ];

  constructor() {
    inject(Router).events.pipe(filter((e) => e instanceof NavigationEnd), takeUntilDestroyed()).subscribe(() => this.sidebarOpen.set(false));
  }

  protected downloadManual(): void {
    this.api.download('platform/help/manual', 'indawo-user-manual-super-admin.pdf').subscribe();
  }

  protected logout(): void {
    this.auth.logout();
  }
}
