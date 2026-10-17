import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const BOOKINGS_ROUTES: Routes = [{
  path: '', canMatch: [moduleGuard('bookings'), permissionGuard('booking.view')], title: 'Bookings · Indawo',
  loadComponent: () => import('./bookings.page').then((m) => m.BookingsPage),
}];
