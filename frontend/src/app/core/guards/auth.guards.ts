import { inject } from '@angular/core';
import { CanActivateFn, CanMatchFn, Router } from '@angular/router';
import { SessionService } from '../auth/session.service';
import { ModuleService } from '../services/module.service';
import { PermissionService } from '../services/permission.service';

/** Tenant area: requires a signed-in tenant user. */
export const tenantAuthGuard: CanActivateFn = (_route, state) => {
  const session = inject(SessionService);
  return session.isTenantUser() ? true : inject(Router).createUrlTree(['/login'], { queryParams: { returnUrl: state.url } });
};

/** Super-admin area. */
export const platformAuthGuard: CanActivateFn = () => {
  const session = inject(SessionService);
  return session.isPlatformAdmin() ? true : inject(Router).createUrlTree(['/platform/login']);
};

/** Login/register pages: bounce signed-in users to their home. */
export const guestGuard: CanActivateFn = () => {
  const session = inject(SessionService);
  const router = inject(Router);
  if (session.isTenantUser()) {
    return router.createUrlTree(['/dashboard']);
  }
  if (session.isPlatformAdmin()) {
    return router.createUrlTree(['/platform']);
  }
  return true;
};

/** Route only matches when the module is enabled for the tenant. */
export function moduleGuard(moduleKey: string): CanMatchFn {
  return () => inject(ModuleService).isEnabled(moduleKey) || inject(Router).createUrlTree(['/unavailable']);
}

/** Route only matches when the user holds at least one of the permissions. */
export function permissionGuard(...permissions: string[]): CanMatchFn {
  return () => inject(PermissionService).canAny(permissions) || inject(Router).createUrlTree(['/forbidden']);
}
