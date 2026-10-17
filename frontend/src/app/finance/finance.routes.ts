import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const FINANCE_ROUTES: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'quotations' },
  {
    path: 'quotations', data: { tab: 'quotations' }, canMatch: [moduleGuard('finance'), permissionGuard('finance.view')], title: 'Quotations · Indawo',
    loadComponent: () => import('./finance.page').then((m) => m.FinancePage),
  },
  {
    path: 'invoices', data: { tab: 'invoices' }, canMatch: [moduleGuard('finance'), permissionGuard('finance.view')], title: 'Invoices · Indawo',
    loadComponent: () => import('./finance.page').then((m) => m.FinancePage),
  },
  {
    path: 'payments', canMatch: [moduleGuard('payments'), permissionGuard('payment.view')], title: 'Payments · Indawo',
    loadComponent: () => import('./payments.page').then((m) => m.PaymentsPage),
  },
];
