import { DatePipe } from '@angular/common';
import { HttpClient } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, effect, inject, input, signal } from '@angular/core';
import { ApiEnvelope, Pagination } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { MapPin, ResultsMapComponent } from '../marketplace/results-map.component';
import { StarRatingComponent } from '../marketplace/star-rating.component';
import { PublicOrganisation } from './public-booking.service';

interface PublicReview { id: string; rating: number; title: string | null; body: string | null; reviewer_name: string; response: string | null; published_at: string; }
interface Summary { average: number | null; count: number; distribution: Record<string, number>; }

/** Verified guest reviews and a location map on an organisation's public page. */
@Component({
  selector: 'app-storefront-reviews',
  imports: [DatePipe, StarRatingComponent, ResultsMapComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (summary()?.count || pins().length) {
      <section class="public-container storefront-extras py-5" aria-label="Reviews and location">
        <div class="row g-4">
          @if (summary(); as s) {
            @if (s.count) {
              <div [class.col-lg-7]="pins().length" [class.col-12]="!pins().length">
                <h2 class="h4 mb-1">What guests say</h2>
                <div class="mb-3"><app-star-rating [value]="s.average!" [count]="s.count" /> <small class="text-muted-2 ms-1">Verified reviews from completed bookings</small></div>
                <div class="d-grid gap-3">
                  @for (r of reviews(); track r.id) {
                    <article class="border rounded p-3 bg-white">
                      <div class="d-flex flex-wrap align-items-center gap-2"><app-star-rating [value]="r.rating" [showValue]="false" /><strong>{{ r.title }}</strong><small class="text-muted-2 ms-auto">{{ r.reviewer_name }} · {{ r.published_at | date: 'MMM y' }}</small></div>
                      @if (r.body) { <p class="mb-0 mt-2">{{ r.body }}</p> }
                      @if (r.response) { <div class="border-start ps-2 mt-2 small text-muted-2"><strong>Response from {{ organisation().name }}:</strong> {{ r.response }}</div> }
                    </article>
                  }
                </div>
                @if (hasMore()) { <button class="btn btn-outline-secondary btn-sm mt-3" type="button" [disabled]="loading()" (click)="more()">Show more reviews</button> }
              </div>
            }
          }
          @if (pins().length) {
            <div [class.col-lg-5]="summary()?.count" [class.col-12]="!summary()?.count">
              <h2 class="h4 mb-3">Where to find us</h2>
              <app-results-map [pins]="pins()" />
              <ul class="list-unstyled small mt-2 mb-0">@for (l of organisation().locations ?? []; track $index) { <li><i class="bi bi-geo-alt me-1"></i><strong>{{ l.name }}</strong>@if (l.address || l.city) { · {{ place(l) }} } · <a [href]="'https://www.openstreetmap.org/?mlat=' + l.lat + '&mlon=' + l.lng + '#map=16/' + l.lat + '/' + l.lng" target="_blank" rel="noopener">Directions</a></li> }</ul>
            </div>
          }
        </div>
      </section>
    }
  `,
})
export class StorefrontReviewsComponent {
  readonly slug = input.required<string>();
  readonly organisation = input.required<PublicOrganisation>();
  private readonly http = inject(HttpClient); private readonly api = inject(ApiService);
  protected readonly reviews = signal<PublicReview[]>([]); protected readonly summary = signal<Summary | null>(null);
  protected readonly pagination = signal<Pagination | null>(null); protected readonly loading = signal(false);
  protected readonly hasMore = computed(() => { const p = this.pagination(); return !!p && p.page < p.last_page; });
  protected readonly pins = computed<MapPin[]>(() => (this.organisation().locations ?? []).map((l, i) => ({
    id: String(i), title: l.name, subtitle: [l.address, l.city].filter(Boolean).join(', '), url: `https://www.openstreetmap.org/?mlat=${l.lat}&mlon=${l.lng}`, coordinates: { lat: l.lat, lng: l.lng },
  })));

  constructor() { effect(() => { this.reviews.set([]); this.load(this.slug(), 1); }); }

  protected place(l: { address: string | null; city: string | null }): string { return [l.address, l.city].filter(Boolean).join(', '); }

  protected more(): void { this.load(this.slug(), (this.pagination()?.page ?? 1) + 1); }

  private load(slug: string, page: number): void {
    this.loading.set(true);
    this.http.get<ApiEnvelope<PublicReview[]> & { meta: { pagination: Pagination; summary: Summary } }>(this.api.url(`public/${slug}/reviews`), { params: { page, per_page: 5 } }).subscribe({
      next: (res) => { this.reviews.update((rows) => [...rows, ...res.data]); this.pagination.set(res.meta.pagination); this.summary.set(res.meta.summary); this.loading.set(false); },
      // Reviews are optional (e.g. the Marketplace module is off): hide the section quietly.
      error: () => { this.loading.set(false); this.summary.set(null); },
    });
  }
}
