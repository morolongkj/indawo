import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { SessionService } from '../core/auth/session.service';

@Component({
  selector: 'app-public-header', imports: [RouterLink], changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="market-header"><div class="market-container nav-wrap">
      <a routerLink="/" class="wordmark" aria-label="Indawo home"><span class="mark"><i class="bi bi-geo-alt-fill"></i></span>indawo</a>
      <nav class="desktop-nav" aria-label="Main navigation"><a routerLink="/search" [queryParams]="{intent:'stays'}">Stays</a><a routerLink="/search" [queryParams]="{intent:'venues'}">Venues</a><a routerLink="/search" [queryParams]="{intent:'events'}">Events</a><a routerLink="/how-it-works">How it works</a></nav>
      <div class="desktop-actions">
        @if (session.isTenantUser()) { <a class="nav-login" routerLink="/dashboard">Organisation dashboard</a> }
        @else if (session.isPlatformAdmin()) { <a class="nav-login" routerLink="/platform">Platform dashboard</a> }
        @else { <a class="nav-login" routerLink="/login">Log in</a> }
        <a class="join-button" routerLink="/register">List your business</a>
      </div>
      <button class="menu-button" type="button" aria-label="Toggle navigation" [attr.aria-expanded]="open()" (click)="open.set(!open())"><i class="bi" [class.bi-list]="!open()" [class.bi-x-lg]="open()"></i></button>
    </div>
    @if (open()) { <nav class="mobile-nav market-container" aria-label="Mobile navigation"><a routerLink="/search" [queryParams]="{intent:'stays'}" (click)="open.set(false)">Stays</a><a routerLink="/search" [queryParams]="{intent:'venues'}" (click)="open.set(false)">Venues</a><a routerLink="/search" [queryParams]="{intent:'events'}" (click)="open.set(false)">Events</a><a routerLink="/how-it-works" (click)="open.set(false)">How it works</a><a routerLink="/register" (click)="open.set(false)">List your business</a><a [routerLink]="session.isTenantUser() ? '/dashboard' : '/login'" (click)="open.set(false)">{{ session.isTenantUser() ? 'Organisation dashboard' : 'Log in' }}</a></nav> }
    </header>
  `,
})
export class PublicHeaderComponent { protected readonly session = inject(SessionService); protected readonly open = signal(false); }
