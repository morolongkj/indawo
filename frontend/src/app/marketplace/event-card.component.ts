import { CurrencyPipe, DatePipe, UpperCasePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { PublicEventSummary } from './marketplace.service';

@Component({
  selector: 'app-event-card',
  imports: [CurrencyPipe, DatePipe, UpperCasePipe, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <article class="listing-card">
      <a class="listing-image d-grid" style="place-items: center; background: #173c2c; color: #fff" [routerLink]="['/', event().tenant.slug, 'events', event().slug]" [queryParams]="event().tenant.marketplace_ref ? { ref: event().tenant.marketplace_ref } : {}">
        <div class="text-center"><div style="letter-spacing: .12em; font-size: .75rem">{{ event().starts_at | date: 'MMM' | uppercase }}</div><div style="font: 700 2.8rem Georgia, serif">{{ event().starts_at | date: 'd' }}</div></div>
        <span class="intent-label">{{ event().event_type }}</span>@if ((event().promotion_priority ?? 0) > 0) { <span class="promoted" style="left: auto; right: .75rem">Featured</span> }
      </a>
      <div class="listing-body">
        <div class="listing-location"><i class="bi bi-geo-alt"></i>{{ event().city || event().venue_name || event().tenant.name }}</div>
        <h3><a [routerLink]="['/', event().tenant.slug, 'events', event().slug]" [queryParams]="event().tenant.marketplace_ref ? { ref: event().tenant.marketplace_ref } : {}">{{ event().name }}</a></h3>
        <div class="listing-owner">by {{ event().tenant.name }}</div>
        <div class="listing-meta"><span><i class="bi bi-clock"></i> {{ event().starts_at | date: 'EEE d MMM, HH:mm' }}</span>@if (event().status === 'sold_out') { <span class="text-danger">Sold out</span> }</div>
        @if (event().summary) { <p class="small text-muted mb-0">{{ event().summary }}</p> }
        @if (event().from_price !== null && event().from_price !== undefined) {
          <div class="listing-price">@if (event().from_price === 0) { <strong>Free entry</strong> } @else { <span>Tickets from</span><strong>{{ event().from_price | currency: event().currency || 'LSL' : 'symbol-narrow' : '1.0-0' }}</strong> }</div>
        }
      </div>
    </article>
  `,
})
export class EventCardComponent {
  readonly event = input.required<PublicEventSummary>();
}
