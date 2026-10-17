import { Routes } from '@angular/router';
import { guestGuard, platformAuthGuard } from '../core/guards/auth.guards';

export const PLATFORM_ROUTES: Routes = [
  {
    path: 'login',
    canActivate: [guestGuard],
    title: 'Platform sign in · Indawo',
    loadComponent: () => import('./platform-login.page').then((m) => m.PlatformLoginPage),
  },
  {
    path: '',
    canActivate: [platformAuthGuard],
    loadComponent: () => import('./platform-shell.component').then((m) => m.PlatformShellComponent),
    children: [
      { path: '', title: 'Platform · Indawo', loadComponent: () => import('./platform-dashboard.page').then((m) => m.PlatformDashboardPage) },
      { path: 'tenants', title: 'Organisations · Platform', loadComponent: () => import('./tenants.page').then((m) => m.PlatformTenantsPage) },
      { path: 'tenants/:id', title: 'Organisation · Platform', loadComponent: () => import('./tenant-detail.page').then((m) => m.PlatformTenantDetailPage) },
      { path: 'plans', title: 'Plans · Platform', loadComponent: () => import('./plans.page').then((m) => m.PlatformPlansPage) },
      { path: 'modules', title: 'Modules · Platform', loadComponent: () => import('./modules.page').then((m) => m.PlatformModulesPage) },
      { path: 'audit-log', title: 'Audit log · Platform', loadComponent: () => import('./audit.page').then((m) => m.PlatformAuditPage) },
      { path: 'adverts', title: 'Adverts · Platform', loadComponent: () => import('./adverts.page').then((m) => m.PlatformAdvertsPage) },
      { path: 'monetisation', title: 'Monetisation · Platform', loadComponent: () => import('./monetisation.page').then((m) => m.PlatformMonetisationPage) },
      { path: 'settings', title: 'Settings · Platform', loadComponent: () => import('./settings.page').then((m) => m.PlatformSettingsPage) },
    ],
  },
];
