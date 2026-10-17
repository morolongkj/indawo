import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink } from '@angular/router';
@Component({ selector: 'app-public-footer', imports: [RouterLink], changeDetection: ChangeDetectionStrategy.OnPush, template: `
  <footer class="market-footer"><div class="market-container footer-grid"><div><a routerLink="/" class="footer-brand">indawo</a><p>Places to stay, meet, work, celebrate and gather.</p></div><div><h2>Explore</h2><a routerLink="/search" [queryParams]="{intent:'stays'}">Stays</a><a routerLink="/search" [queryParams]="{intent:'venues'}">Venues</a><a routerLink="/search" [queryParams]="{intent:'events'}">Events</a></div><div><h2>For organisations</h2><a routerLink="/register">List your business</a><a routerLink="/login">Log in</a></div><div><h2>Support</h2><a href="mailto:hello@indawo.test">Contact</a><span>Privacy</span><span>Terms</span></div></div><div class="market-container footer-bottom">© {{ year }} Indawo <span>Made for places that bring people together.</span></div></footer>
` })
export class PublicFooterComponent { protected readonly year = new Date().getFullYear(); }
