import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const CUSTOMERS_ROUTES: Routes = [{
  path: 'duplicates', canMatch: [moduleGuard('customers'), permissionGuard('customer.merge')], title: 'Duplicate customers · Indawo',
  loadComponent: () => import('./customer-duplicates.page').then((m) => m.CustomerDuplicatesPage),
}, {
  path: '', canMatch: [moduleGuard('customers'), permissionGuard('customer.view')], title: 'Customers · Indawo',
  loadComponent: () => import('./customers.page').then((m) => m.CustomersPage),
}];
