import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const CATERING_ROUTES: Routes = [
  {
    path: 'kitchen', canMatch: [moduleGuard('catering'), permissionGuard('catering.kitchen')], title: 'Kitchen schedule · Indawo',
    loadComponent: () => import('./kitchen.page').then((m) => m.KitchenPage),
  },
  {
    path: '', canMatch: [moduleGuard('catering'), permissionGuard('catering.view')], title: 'Catering · Indawo',
    loadComponent: () => import('./catering.page').then((m) => m.CateringPage),
  },
];
