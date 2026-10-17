import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const USERS_ROUTES: Routes = [
  {
    path: '',
    canMatch: [moduleGuard('users'), permissionGuard('user.view')],
    title: 'Users · Indawo',
    loadComponent: () => import('./users.page').then((m) => m.UsersPage),
  },
];

export const ROLES_ROUTES: Routes = [
  {
    path: '',
    canMatch: [moduleGuard('users'), permissionGuard('role.view')],
    title: 'Roles · Indawo',
    loadComponent: () => import('./roles.page').then((m) => m.RolesPage),
  },
];
