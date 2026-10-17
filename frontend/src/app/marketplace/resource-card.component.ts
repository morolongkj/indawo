import { CurrencyPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { PublicResourceSummary } from './marketplace.service';
@Component({
  selector: 'app-market-resource-card',
  imports: [CurrencyPipe, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <article class="listing-card">
      <a [routerLink]="['/', resource().tenant.slug]" [queryParams]="resource().tenant.marketplace_ref ? { ref: resource().tenant.marketplace_ref } : {}" class="listing-image"
        ><img
          loading="lazy"
          [src]="resource().image_urls[0] || '/assets/marketplace/indawo-hero.jpg'"
          [alt]="resource().name"
        /><span class="intent-label">{{
          resource().intent === 'stays' ? 'Stay' : 'Venue'
        }}</span></a
      >
      <div class="listing-body">
        <div class="listing-location">
          <i class="bi bi-geo-alt"></i>{{ resource().location || resource().branch?.name }}
        </div>
        <h3>
          <a [routerLink]="['/', resource().tenant.slug]" [queryParams]="resource().tenant.marketplace_ref ? { ref: resource().tenant.marketplace_ref } : {}">{{ resource().name }}</a>
        </h3>
        <div class="listing-owner">{{ resource().tenant.name }}</div>
        <div class="listing-meta">
          @if (resource().capacity) {
            <span><i class="bi bi-people"></i> Up to {{ resource().capacity }}</span>
          }
          @for (amenity of resource().amenities.slice(0, 2); track amenity.id) {
            <span><i class="bi {{ amenity.icon || 'bi-check2' }}"></i> {{ amenity.name }}</span>
          }
        </div>
        <div class="listing-price">
          @if (resource().stay_pricing; as stay) {
            <span
              >{{ stay.nights }} nights · {{ stay.rooms }} room{{
                stay.rooms === 1 ? '' : 's'
              }}</span
            ><strong>{{ stay.total | currency: stay.currency : 'symbol-narrow' : '1.0-0' }}</strong
            ><small
              >total ·
              {{
                stay.nightly_rate | currency: stay.currency : 'symbol-narrow' : '1.0-0'
              }}/night</small
            >
          } @else {
            <span>From</span
            ><strong>{{
              resource().price | currency: resource().currency || 'LSL' : 'symbol-narrow' : '1.0-0'
            }}</strong
            ><small
              >/
              {{
                resource().booking_mode === 'nightly'
                  ? 'night'
                  : resource().booking_mode === 'hourly'
                    ? 'hour'
                    : 'booking'
              }}</small
            >
          }
        </div>
      </div>
    </article>
  `,
})
export class MarketResourceCardComponent {
  readonly resource = input.required<PublicResourceSummary>();
}
