import { Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';

export const EVENTS_ROUTES: Routes = [{
  path: '', canMatch: [moduleGuard('events'), permissionGuard('event.view')], title: 'Events · Indawo',
  loadComponent: () => import('./events.page').then((m) => m.EventsPage),
}];

export const TICKETS_ROUTES: Routes = [
  {
    path: 'scan', canMatch: [moduleGuard('ticketing'), permissionGuard('ticket.scan')], title: 'Ticket scanner · Indawo',
    loadComponent: () => import('./scanner.page').then((m) => m.ScannerPage),
  },
  {
    path: '', canMatch: [moduleGuard('ticketing'), permissionGuard('ticket.view')], title: 'Tickets · Indawo',
    loadComponent: () => import('./tickets.page').then((m) => m.TicketsPage),
  },
];
