import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const OPERATIONS_ROUTES: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'tasks' },
  {
    path: 'tasks', canMatch: [moduleGuard('operations'), permissionGuard('operations.task.view')], title: 'Tasks · Indawo',
    loadComponent: () => import('./operations.page').then((m) => m.OperationsPage),
  },
];
