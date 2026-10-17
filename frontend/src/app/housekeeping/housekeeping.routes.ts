import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';
export const HOUSEKEEPING_ROUTES: Routes = [
  {
    path: '',
    canMatch: [moduleGuard('housekeeping'), permissionGuard('housekeeping.view')],
    title: 'Housekeeping · Indawo',
    loadComponent: () => import('./housekeeping.page').then((m) => m.HousekeepingPage),
  },
];
