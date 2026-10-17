import { ChangeDetectionStrategy, Component, effect, inject, input } from '@angular/core';
import { MarketplaceService, PublicAdvert } from './marketplace.service';

/** Sponsored placement. Records one impression per shown advert and links through the tracked click URL. */
@Component({
  selector: 'app-advert-slot',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `@if (adverts()[0]; as advert) { <aside class="advert-slot"><img loading="lazy" [src]="advert.image_url" [alt]="advert.title" /><div><span>Sponsored</span><h2>{{ advert.title }}</h2><p>{{ advert.description }}</p><a [href]="market.clickUrl(advert.id)" rel="sponsored noopener">View offer <i class="bi bi-arrow-up-right"></i></a></div></aside> }`,
})
export class AdvertSlotComponent {
  protected readonly market = inject(MarketplaceService);
  readonly adverts = input<PublicAdvert[]>([]);
  private readonly seen = new Set<string>();

  constructor() {
    effect(() => {
      const advert = this.adverts()[0];
      if (advert && !this.seen.has(advert.id)) {
        this.seen.add(advert.id);
        this.market.impressions([advert.id]);
      }
    });
  }
}
