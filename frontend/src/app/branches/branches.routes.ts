import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const BRANCHES_ROUTES: Routes = [
  {
    path: '',
    canMatch: [moduleGuard('branches'), permissionGuard('branch.view')],
    title: 'Branches · Indawo',
    loadComponent: () => import('./branches.page').then((m) => m.BranchesPage),
  },
];
