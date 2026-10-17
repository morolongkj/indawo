import { TestBed } from '@angular/core/testing';
import { Route, Router, UrlTree, provideRouter } from '@angular/router';
import { SessionService } from '../auth/session.service';
import { guestGuard, moduleGuard, permissionGuard, tenantAuthGuard } from './auth.guards';
import { tenantSession } from '../testing';

describe('Route guards', () => {
  let session: SessionService;
  let router: Router;
  const route = {} as Route;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideRouter([])] });
    session = TestBed.inject(SessionService);
    router = TestBed.inject(Router);
  });

  const run = <T>(fn: () => T): T => TestBed.runInInjectionContext(fn);

  it('moduleGuard allows enabled modules and redirects otherwise', () => {
    session.setTenant(tenantSession());
    expect(run(() => moduleGuard('branches')(route, [], {} as never))).toBe(true);

    const result = run(() => moduleGuard('ticketing')(route, [], {} as never));
    expect(result instanceof UrlTree).toBe(true);
    expect(router.serializeUrl(result as UrlTree)).toBe('/unavailable');
  });

  it('permissionGuard requires at least one permission', () => {
    session.setTenant(tenantSession());
    expect(run(() => permissionGuard('branch.create', 'branch.view')(route, [], {} as never))).toBe(true);
    const denied = run(() => permissionGuard('user.delete')(route, [], {} as never));
    expect(router.serializeUrl(denied as UrlTree)).toBe('/forbidden');
  });

  it('tenantAuthGuard sends anonymous users to login with a return URL', () => {
    const result = run(() => tenantAuthGuard({} as never, { url: '/branches' } as never));
    expect(router.serializeUrl(result as UrlTree)).toBe('/login?returnUrl=%2Fbranches');
  });

  it('guestGuard bounces signed-in users to their home', () => {
    session.setTenant(tenantSession());
    const result = run(() => guestGuard({} as never, {} as never));
    expect(router.serializeUrl(result as UrlTree)).toBe('/dashboard');

    session.setPlatform({ type: 'platform', user: { id: 'p', name: 'Admin', email: 'a@x' } });
    const platform = run(() => guestGuard({} as never, {} as never));
    expect(router.serializeUrl(platform as UrlTree)).toBe('/platform');
  });
});
