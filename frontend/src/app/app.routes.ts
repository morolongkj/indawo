import { Routes, UrlMatcher } from '@angular/router';
import {
  guestGuard,
  moduleGuard,
  permissionGuard,
  tenantAuthGuard,
} from './core/guards/auth.guards';
import { TenantShellComponent } from './core/layout/tenant-shell.component';
import { ForbiddenPage, ModuleUnavailablePage, NotFoundPage } from './core/layout/status-pages';
import { customDomainHomeGuard } from './core/domains/custom-domain.service';

const reservedPaths = new Set([
  'search',
  'dashboard',
  'branches',
  'users',
  'roles',
  'customers',
  'bookings',
  'accommodation',
  'housekeeping',
  'finance',
  'events',
  'tickets',
  'catering',
  'operations',
  'documents',
  'reports',
  'reviews',
  'help',
  'how-it-works',
  'notifications',
  'platform',
  'login',
  'register',
  'resources',
  'calendar',
  'settings',
  'account',
  'forbidden',
  'unavailable',
]);
/** /:slug/portal and /:slug/events/:eventSlug — public pages of one organisation. */
export const portalMatcher: UrlMatcher = (segments) =>
  segments.length === 2 && segments[1].path === 'portal' && !reservedPaths.has(segments[0].path)
    ? { consumed: segments, posParams: { organisationSlug: segments[0] } }
    : null;
export const publicEventMatcher: UrlMatcher = (segments) =>
  segments.length === 3 && segments[1].path === 'events' && !reservedPaths.has(segments[0].path)
    ? { consumed: segments, posParams: { organisationSlug: segments[0], eventSlug: segments[2] } }
    : null;

export const publicOrganisationMatcher: UrlMatcher = (segments) =>
  segments.length === 1 && !reservedPaths.has(segments[0].path)
    ? { consumed: segments, posParams: { organisationSlug: segments[0] } }
    : null;

/**
 * Each feature owns its route file (lazy). Module and permission guards are
 * UI conveniences — the API enforces the same rules independently.
 */
export const routes: Routes = [
  {
    path: 'login',
    canActivate: [guestGuard],
    title: 'Sign in · Indawo',
    loadComponent: () => import('./auth/login.page').then((m) => m.LoginPage),
  },
  {
    path: 'register',
    canActivate: [guestGuard],
    title: 'Start free trial · Indawo',
    loadComponent: () => import('./auth/register.page').then((m) => m.RegisterPage),
  },

  {
    path: 'platform',
    loadChildren: () => import('./platform/platform.routes').then((m) => m.PLATFORM_ROUTES),
  },

  {
    path: '',
    pathMatch: 'full',
    canActivate: [customDomainHomeGuard],
    title: 'Indawo · Find places to stay, meet and celebrate',
    loadComponent: () => import('./marketplace/home.page').then((m) => m.MarketplaceHomePage),
  },
  {
    path: 'how-it-works',
    title: 'How it works · Indawo',
    loadComponent: () => import('./marketplace/how-it-works.page').then((m) => m.HowItWorksPage),
  },
  {
    path: 'search',
    canActivate: [customDomainHomeGuard],
    title: 'Search places · Indawo',
    loadComponent: () => import('./marketplace/search.page').then((m) => m.MarketplaceSearchPage),
  },

  {
    matcher: portalMatcher,
    title: 'Customer portal · Indawo',
    loadComponent: () => import('./portal/portal.page').then((m) => m.PortalPage),
  },
  {
    matcher: publicEventMatcher,
    title: 'Event · Indawo',
    loadComponent: () => import('./public-booking/public-event.page').then((m) => m.PublicEventPage),
  },
  {
    matcher: publicOrganisationMatcher,
    title: 'Book online · Indawo',
    loadComponent: () =>
      import('./public-booking/public-booking.page').then((m) => m.PublicBookingPage),
  },

  {
    path: '',
    component: TenantShellComponent,
    canActivate: [tenantAuthGuard],
    children: [
      {
        path: 'dashboard',
        canMatch: [permissionGuard('dashboard.view')],
        title: 'Dashboard · Indawo',
        loadComponent: () => import('./dashboard/dashboard.page').then((m) => m.DashboardPage),
      },
      {
        path: 'branches',
        loadChildren: () => import('./branches/branches.routes').then((m) => m.BRANCHES_ROUTES),
      },
      {
        path: 'users',
        loadChildren: () => import('./users/users.routes').then((m) => m.USERS_ROUTES),
      },
      {
        path: 'roles',
        loadChildren: () => import('./users/users.routes').then((m) => m.ROLES_ROUTES),
      },
      {
        path: 'customers',
        loadChildren: () => import('./customers/customers.routes').then((m) => m.CUSTOMERS_ROUTES),
      },
      {
        path: 'bookings',
        loadChildren: () => import('./bookings/bookings.routes').then((m) => m.BOOKINGS_ROUTES),
      },
      {
        path: 'accommodation',
        loadChildren: () =>
          import('./accommodation/accommodation.routes').then((m) => m.ACCOMMODATION_ROUTES),
      },
      {
        path: 'housekeeping',
        loadChildren: () =>
          import('./housekeeping/housekeeping.routes').then((m) => m.HOUSEKEEPING_ROUTES),
      },
      {
        path: 'resources',
        loadChildren: () => import('./resources/resources.routes').then((m) => m.RESOURCES_ROUTES),
      },
      {
        path: 'events',
        loadChildren: () => import('./events/events.routes').then((m) => m.EVENTS_ROUTES),
      },
      {
        path: 'tickets',
        loadChildren: () => import('./events/events.routes').then((m) => m.TICKETS_ROUTES),
      },
      {
        path: 'catering',
        loadChildren: () => import('./catering/catering.routes').then((m) => m.CATERING_ROUTES),
      },
      {
        path: 'operations',
        loadChildren: () => import('./operations/operations.routes').then((m) => m.OPERATIONS_ROUTES),
      },
      {
        path: 'documents',
        canMatch: [moduleGuard('documents'), permissionGuard('document.view')],
        title: 'Documents · Indawo',
        loadComponent: () => import('./documents/documents.page').then((m) => m.DocumentsPage),
      },
      {
        path: 'reviews',
        canMatch: [moduleGuard('marketplace'), permissionGuard('marketplace.reviews.manage')],
        title: 'Reviews · Indawo',
        loadComponent: () => import('./marketplace/reviews.page').then((m) => m.ReviewsPage),
      },
      {
        path: 'reports',
        canMatch: [moduleGuard('reporting'), permissionGuard('report.view')],
        title: 'Reports · Indawo',
        loadComponent: () => import('./reports/reports.page').then((m) => m.ReportsPage),
      },
      {
        path: 'finance',
        loadChildren: () => import('./finance/finance.routes').then((m) => m.FINANCE_ROUTES),
      },
      {
        path: 'calendar',
        canMatch: [moduleGuard('bookings'), permissionGuard('calendar.view')],
        title: 'Booking calendar · Indawo',
        data: { endpoint: 'booking-calendar' },
        loadComponent: () =>
          import('./resources/resource-calendar.page').then((m) => m.ResourceCalendarPage),
      },
      {
        path: 'settings',
        canMatch: [moduleGuard('core')],
        loadChildren: () => import('./settings/settings.routes').then((m) => m.SETTINGS_ROUTES),
      },
      {
        path: 'help',
        title: 'User manual · Indawo',
        loadComponent: () => import('./help/help.page').then((m) => m.HelpPage),
      },
      {
        path: 'account',
        title: 'My account · Indawo',
        loadComponent: () => import('./auth/account.page').then((m) => m.AccountPage),
      },
      { path: 'forbidden', component: ForbiddenPage, title: 'No access · Indawo' },
      {
        path: 'unavailable',
        component: ModuleUnavailablePage,
        title: 'Module unavailable · Indawo',
      },
    ],
  },

  { path: '**', component: NotFoundPage, title: 'Not found · Indawo' },
];
