import { inject } from '@angular/core';
import { Router, Routes } from '@angular/router';
import { moduleGuard, permissionGuard } from '../core/guards/auth.guards';
import { SessionService } from '../core/auth/session.service';

/** /settings → first section the user can see. */
const firstSection = () => {
  const first = inject(SessionService).settingsNavigation()[0];
  return inject(Router).createUrlTree([first?.route ?? '/forbidden']);
};

export const SETTINGS_ROUTES: Routes = [
  {
    path: '',
    loadComponent: () =>
      import('./settings-layout.component').then((m) => m.SettingsLayoutComponent),
    children: [
      { path: '', pathMatch: 'full', canActivate: [firstSection], children: [] },
      {
        path: 'general',
        canMatch: [moduleGuard('organisations'), permissionGuard('organisation.view')],
        title: 'General · Settings',
        loadComponent: () => import('./general.page').then((m) => m.GeneralSettingsPage),
      },
      {
        path: 'branding',
        canMatch: [moduleGuard('organisations'), permissionGuard('organisation.branding')],
        title: 'Branding · Settings',
        loadComponent: () => import('./branding.page').then((m) => m.BrandingSettingsPage),
      },
      {
        path: 'domains',
        canMatch: [moduleGuard('organisations'), permissionGuard('organisation.domains')],
        title: 'Custom domains · Settings',
        loadComponent: () => import('./domains.page').then((m) => m.DomainsSettingsPage),
      },
      {
        path: 'modules',
        canMatch: [permissionGuard('module.view')],
        title: 'Modules · Settings',
        loadComponent: () => import('./modules.page').then((m) => m.ModulesSettingsPage),
      },
      {
        path: 'features',
        canMatch: [permissionGuard('feature.manage')],
        title: 'Features · Settings',
        loadComponent: () => import('./features.page').then((m) => m.FeaturesSettingsPage),
      },
      {
        path: 'subscription',
        canMatch: [permissionGuard('subscription.view')],
        title: 'Subscription · Settings',
        loadComponent: () => import('./subscription.page').then((m) => m.SubscriptionSettingsPage),
      },
      {
        path: 'audit-log',
        canMatch: [permissionGuard('audit.view')],
        title: 'Audit log · Settings',
        loadComponent: () => import('./audit-log.page').then((m) => m.AuditLogPage),
      },
      {
        path: 'resource-types',
        canMatch: [moduleGuard('resources'), permissionGuard('resource.manage')],
        title: 'Resource types · Settings',
        loadComponent: () =>
          import('../resources/resource-types.page').then((m) => m.ResourceTypesPage),
      },
      {
        path: 'amenities',
        canMatch: [moduleGuard('resources'), permissionGuard('resource.manage')],
        title: 'Amenities · Settings',
        loadComponent: () => import('../resources/amenities.page').then((m) => m.AmenitiesPage),
      },
      {
        path: 'booking-policies',
        canMatch: [moduleGuard('bookings'), permissionGuard('booking.approve')],
        title: 'Booking policies · Settings',
        loadComponent: () => import('./booking-settings.page').then((m) => m.BookingSettingsPage),
      },
      {
        path: 'marketplace',
        canMatch: [moduleGuard('marketplace'), permissionGuard('marketplace.manage')],
        title: 'Marketplace listing · Settings',
        loadComponent: () =>
          import('./marketplace-settings.page').then((m) => m.MarketplaceSettingsPage),
      },
      {
        path: 'accommodation',
        canMatch: [moduleGuard('accommodation'), permissionGuard('accommodation.manage')],
        title: 'Accommodation · Settings',
        loadComponent: () =>
          import('../accommodation/accommodation-settings.page').then(
            (m) => m.AccommodationSettingsPage,
          ),
      },
      {
        path: 'housekeeping',
        canMatch: [moduleGuard('housekeeping'), permissionGuard('housekeeping.manage')],
        title: 'Housekeeping · Settings',
        loadComponent: () =>
          import('../housekeeping/housekeeping-settings.page').then(
            (m) => m.HousekeepingSettingsPage,
          ),
      },
      {
        path: 'finance',
        canMatch: [moduleGuard('finance'), permissionGuard('finance.settings.manage')],
        title: 'Finance · Settings',
        loadComponent: () => import('../finance/finance-settings.page').then((m) => m.FinanceSettingsPage),
      },
      {
        path: 'payments',
        canMatch: [moduleGuard('payments'), permissionGuard('payment.providers.manage')],
        title: 'Payment methods · Settings',
        loadComponent: () => import('../finance/payment-settings.page').then((m) => m.PaymentSettingsPage),
      },
      {
        path: 'notifications',
        canMatch: [moduleGuard('notifications'), permissionGuard('notification.settings')],
        title: 'Notifications · Settings',
        loadComponent: () => import('./notification-settings.page').then((m) => m.NotificationSettingsPage),
      },
      {
        path: 'booking-packages',
        canMatch: [moduleGuard('bookings'), permissionGuard('booking.packages.manage')],
        title: 'Booking packages · Settings',
        loadComponent: () => import('./booking-packages.page').then((m) => m.BookingPackagesPage),
      },
    ],
  },
];
