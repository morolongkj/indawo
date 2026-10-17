import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const RESOURCES_ROUTES: Routes = [
  {
    path: '',
    canMatch: [moduleGuard('resources'), permissionGuard('resource.view')],
    title: 'Resources · Indawo',
    loadComponent: () => import('./resources.page').then((m) => m.ResourcesPage),
  },
  {
    path: 'calendar',
    canMatch: [moduleGuard('resources'), permissionGuard('resource.view')],
    title: 'Resource calendar · Indawo',
    loadComponent: () => import('./resource-calendar.page').then((m) => m.ResourceCalendarPage),
  },
  {
    path: ':id/manage',
    canMatch: [moduleGuard('resources'), permissionGuard('resource.view')],
    title: 'Manage resource · Indawo',
    loadComponent: () => import('./resource-management.page').then((m) => m.ResourceManagementPage),
  },
];
