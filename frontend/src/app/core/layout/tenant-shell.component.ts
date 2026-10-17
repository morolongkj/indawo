import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { DatePipe } from '@angular/common';
import { filter } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { SessionService } from '../auth/session.service';
import { AuthService } from '../auth/auth.service';
import { NavItem } from '../models/session.models';
import { ModuleService } from '../services/module.service';
import { NotificationBellComponent } from './notification-bell.component';

interface NavSection {
  name: string;
  items: NavItem[];
}

/**
 * Tenant application layout. Navigation is entirely driven by the session's
 * module-aware navigation list — disabled modules never appear.
 */
@Component({
  selector: 'app-tenant-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, DatePipe, NotificationBellComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './tenant-shell.component.html',
  styleUrl: './shell.scss',
})
export class TenantShellComponent {
  protected readonly session = inject(SessionService);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  private readonly modules = inject(ModuleService);
  protected readonly notificationsEnabled = computed(() => this.modules.isEnabled('notifications'));
  protected readonly sidebarOpen = signal(false);
  protected readonly userMenuOpen = signal(false);

  protected readonly organisation = this.session.organisation;
  protected readonly user = this.session.user;

  protected readonly sections = computed<NavSection[]>(() => {
    const groups = new Map<string, NavItem[]>();
    for (const item of this.session.navigation()) {
      const name = item.section ?? 'General';
      groups.set(name, [...(groups.get(name) ?? []), item]);
    }
    return [...groups.entries()].map(([name, items]) => ({ name, items }));
  });

  protected readonly hasSettings = computed(() => this.session.settingsNavigation().length > 0);

  protected readonly initials = computed(() =>
    (this.user()?.name ?? '?')
      .split(/\s+/)
      .slice(0, 2)
      .map((p) => p[0]?.toUpperCase() ?? '')
      .join(''),
  );

  protected readonly trialDaysLeft = computed(() => {
    const org = this.organisation();
    if (org?.status !== 'trial' || !org.trial_ends_at) {
      return null;
    }
    const ms = new Date(org.trial_ends_at.replace(' ', 'T')).getTime() - Date.now();
    return Math.max(0, Math.ceil(ms / 86_400_000));
  });

  constructor() {
    // Close mobile menus after navigation.
    this.router.events.pipe(filter((e) => e instanceof NavigationEnd), takeUntilDestroyed()).subscribe(() => {
      this.sidebarOpen.set(false);
      this.userMenuOpen.set(false);
    });
  }

  protected logout(): void {
    this.auth.logout();
  }
}
