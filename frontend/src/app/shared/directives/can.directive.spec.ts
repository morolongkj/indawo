import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { CanDirective } from './can.directive';
import { IfModuleDirective } from './if-module.directive';
import { SessionService } from '../../core/auth/session.service';
import { tenantSession } from '../../core/testing';

@Component({
  imports: [CanDirective, IfModuleDirective],
  template: `
    <button *appCan="'branch.view'" id="view">View</button>
    <button *appCan="'branch.delete'" id="delete">Delete</button>
    <section *appIfModule="'ticketing'" id="tickets">Tickets</section>
  `,
})
class HostComponent {}

describe('CanDirective / IfModuleDirective', () => {
  it('renders only permitted actions and enabled modules, and reacts to session changes', async () => {
    const session = TestBed.inject(SessionService);
    session.setTenant(tenantSession());

    const fixture = TestBed.createComponent(HostComponent);
    await fixture.whenStable();
    const el: HTMLElement = fixture.nativeElement;

    expect(el.querySelector('#view')).not.toBeNull();
    expect(el.querySelector('#delete')).toBeNull();
    expect(el.querySelector('#tickets')).toBeNull();

    session.setTenant(tenantSession({ permissions: ['branch.delete'], modules: ['core', 'ticketing'] }));
    await fixture.whenStable();

    expect(el.querySelector('#view')).toBeNull();
    expect(el.querySelector('#delete')).not.toBeNull();
    expect(el.querySelector('#tickets')).not.toBeNull();
  });
});
