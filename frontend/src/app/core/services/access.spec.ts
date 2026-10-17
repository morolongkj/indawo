import { TestBed } from '@angular/core/testing';
import { SessionService } from '../auth/session.service';
import { ModuleService } from './module.service';
import { PermissionService } from './permission.service';
import { FeatureService } from './feature.service';
import { tenantSession } from '../testing';

describe('Module / permission / feature services', () => {
  let session: SessionService;

  beforeEach(() => {
    TestBed.configureTestingModule({});
    session = TestBed.inject(SessionService);
    session.setTenant(tenantSession());
  });

  it('reports enabled modules from the session', () => {
    const modules = TestBed.inject(ModuleService);
    expect(modules.isEnabled('branches')).toBe(true);
    expect(modules.isEnabled('ticketing')).toBe(false);
    expect(modules.allEnabled(['core', 'users'])).toBe(true);
  });

  it('checks permissions by key, never by role name', () => {
    const permissions = TestBed.inject(PermissionService);
    expect(permissions.can('branch.view')).toBe(true);
    expect(permissions.can('branch.delete')).toBe(false);
    expect(permissions.canAny(['branch.delete', 'dashboard.view'])).toBe(true);
  });

  it('keeps feature flags separate from modules', () => {
    const features = TestBed.inject(FeatureService);
    expect(features.isEnabled('custom_branding')).toBe(true);
    expect(features.isEnabled('branches')).toBe(false);
  });

  it('forgets everything on sign out', () => {
    session.clear();
    expect(TestBed.inject(ModuleService).isEnabled('core')).toBe(false);
    expect(TestBed.inject(PermissionService).can('branch.view')).toBe(false);
    expect(session.isTenantUser()).toBe(false);
  });

  it('updates reactively when the session changes', () => {
    const modules = TestBed.inject(ModuleService);
    session.setTenant(tenantSession({ modules: ['core', 'events'] }));
    expect(modules.isEnabled('events')).toBe(true);
    expect(modules.isEnabled('branches')).toBe(false);
  });
});
