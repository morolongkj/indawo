import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { Meta, Title } from '@angular/platform-browser';
import { ActivatedRoute, Router } from '@angular/router';
import { MarketplaceSearchResult, MarketplaceService, PublicEventSummary, PublicResourceSummary, SearchIntent } from './marketplace.service';
import { EventCardComponent } from './event-card.component';
import { PublicFooterComponent } from './public-footer.component';
import { PublicHeaderComponent } from './public-header.component';
import { MarketResourceCardComponent } from './resource-card.component';
import { AdvertSlotComponent } from './advert-slot.component';

@Component({
  selector: 'app-marketplace-search',
  imports: [
    EventCardComponent,
    ReactiveFormsModule,
    PublicHeaderComponent,
    PublicFooterComponent,
    MarketResourceCardComponent,
    AdvertSlotComponent,
  ],
  templateUrl: './search.page.html',
  styleUrl: './search.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class MarketplaceSearchPage {
  private readonly service = inject(MarketplaceService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly fb = inject(FormBuilder);
  protected readonly result = signal<MarketplaceSearchResult | null>(null);
  protected readonly loading = signal(true);
  protected readonly failed = signal(false);
  protected readonly form = this.fb.nonNullable.group({
    intent: ['venues' as SearchIntent],
    location: [''],
    start: [''],
    end: [''],
    guests: [1],
    adults: [1],
    children: [0],
    rooms: [1],
    category: [''],
    event_type: [''],
  });
  protected readonly eventTypes = ['conference', 'workshop', 'seminar', 'wedding', 'concert', 'festival', 'exhibition', 'sports', 'party', 'other'];
  protected asEvent(item: PublicResourceSummary | PublicEventSummary): PublicEventSummary { return item as PublicEventSummary; }
  protected asResource(item: PublicResourceSummary | PublicEventSummary): PublicResourceSummary { return item as PublicResourceSummary; }
  constructor() {
    inject(Title).setTitle('Search places · Indawo');
    const meta = inject(Meta);
    meta.updateTag({ name: 'description', content: 'Search bookable stays and venues on Indawo.' });
    meta.updateTag({ name: 'robots', content: 'noindex,follow' });
    this.route.queryParamMap.subscribe((params) => {
      const intent = (
        ['stays', 'venues', 'events'].includes(params.get('intent') ?? '')
          ? params.get('intent')
          : 'venues'
      ) as SearchIntent;
      this.form.reset({
        intent,
        location: params.get('location') ?? '',
        start: params.get('start') ?? '',
        end: params.get('end') ?? '',
        guests: +(params.get('guests') ?? 1),
        adults: +(params.get('adults') ?? params.get('guests') ?? 1),
        children: +(params.get('children') ?? 0),
        rooms: +(params.get('rooms') ?? 1),
        category: params.get('category') ?? '',
        event_type: params.get('event_type') ?? '',
      });
      this.load();
    });
  }
  protected submit(): void {
    void this.router.navigate([], { relativeTo: this.route, queryParams: this.form.getRawValue() });
  }
  protected page(page: number): void {
    void this.router.navigate([], {
      relativeTo: this.route,
      queryParams: { ...this.form.getRawValue(), page },
    });
  }
  private load(): void {
    this.loading.set(true);
    this.failed.set(false);
    this.service
      .search({
        ...this.form.getRawValue(),
        date: this.form.controls.intent.value === 'events' ? this.form.controls.start.value : undefined,
        page: +(this.route.snapshot.queryParamMap.get('page') ?? 1),
      })
      .subscribe({
        next: (result) => {
          this.result.set(result);
          this.loading.set(false);
        },
        error: () => {
          this.failed.set(true);
          this.loading.set(false);
        },
      });
  }
}
