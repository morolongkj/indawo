import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { Meta, Title } from '@angular/platform-browser';
import { ActivatedRoute, ParamMap, Params, Router } from '@angular/router';
import { MarketplaceSearchResult, MarketplaceService, PublicEventSummary, PublicResourceSummary, SearchScope } from './marketplace.service';
import { EventCardComponent } from './event-card.component';
import { PublicFooterComponent } from './public-footer.component';
import { PublicHeaderComponent } from './public-header.component';
import { MarketResourceCardComponent } from './resource-card.component';
import { AdvertSlotComponent } from './advert-slot.component';
import { MapPin, ResultsMapComponent } from './results-map.component';

type Sort = 'recommended' | 'price_asc' | 'price_desc' | 'rating' | 'distance' | 'date';
const SCOPES: SearchScope[] = ['all', 'stays', 'venues', 'events'];

/** Filters kept in the URL; every change asks the server for the matching page. */
interface Filters {
  types: string[]; amenities: string[]; event_types: string[]; price_min: string; price_max: string; min_rating: string;
  free_cancellation: boolean; breakfast: boolean; instant: boolean; free: boolean;
  sort: Sort; per_page: number; page: number; near_lat: string; near_lng: string; radius_km: string; view: 'list' | 'map';
}

const EMPTY: Filters = {
  types: [], amenities: [], event_types: [], price_min: '', price_max: '', min_rating: '', free_cancellation: false, breakfast: false, instant: false, free: false,
  sort: 'recommended', per_page: 24, page: 1, near_lat: '', near_lng: '', radius_km: '25', view: 'list',
};

@Component({
  selector: 'app-marketplace-search',
  imports: [EventCardComponent, ReactiveFormsModule, PublicHeaderComponent, PublicFooterComponent, MarketResourceCardComponent, AdvertSlotComponent, ResultsMapComponent],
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
  protected readonly filters = signal<Filters>(EMPTY);
  protected readonly filtersOpen = signal(false);
  protected readonly showAllAmenities = signal(false);
  protected readonly locating = signal(false);
  protected readonly locationError = signal('');
  protected readonly scopes: { value: SearchScope; label: string; icon: string }[] = [
    { value: 'all', label: 'Everything', icon: 'bi-grid' }, { value: 'stays', label: 'Stays', icon: 'bi-moon-stars' },
    { value: 'venues', label: 'Venues', icon: 'bi-buildings' }, { value: 'events', label: 'Events', icon: 'bi-calendar-event' },
  ];
  /** Sort choices that make sense for the current scope. */
  protected readonly sortOptions = computed<{ value: Sort; label: string }[]>(() => {
    const scope = this.intent();
    if (scope === 'events') return [{ value: 'recommended', label: 'Soonest first' }, { value: 'price_asc', label: 'Ticket price (lowest first)' }, { value: 'price_desc', label: 'Ticket price (highest first)' }];
    return [
      { value: 'recommended', label: 'Our top picks' }, { value: 'price_asc', label: 'Price (lowest first)' }, { value: 'price_desc', label: 'Price (highest first)' },
      { value: 'rating', label: 'Guest rating' },
      ...(scope === 'all' ? [{ value: 'date' as Sort, label: 'Upcoming events first' }] : []),
      ...(this.near() ? [{ value: 'distance' as Sort, label: 'Distance from you' }] : []),
    ];
  });
  protected readonly perPageOptions = [12, 24, 48];

  /** Top search bar (destination, dates, guests). */
  protected readonly form = this.fb.nonNullable.group({
    intent: ['all' as SearchScope], location: [''], start: [''], end: [''], guests: [1], adults: [1], children: [0], rooms: [1],
    category: [''], event_type: [''],
  });
  protected readonly budget = this.fb.nonNullable.group({ min: [''], max: [''] });

  protected readonly intent = signal<SearchScope>('all');
  /** Category counts, known when searching everything. */
  protected readonly categoryCount = computed(() => Object.fromEntries((this.facets()?.categories ?? []).map((c) => [c.value, c.count])) as Record<string, number>);
  protected readonly facets = computed(() => this.result()?.facets ?? null);
  protected readonly near = computed(() => { const f = this.filters(); return f.near_lat && f.near_lng ? { lat: +f.near_lat, lng: +f.near_lng } : null; });
  protected readonly visibleAmenities = computed(() => { const all = this.facets()?.amenities ?? []; return this.showAllAmenities() ? all : all.slice(0, 8); });
  protected readonly pins = computed<MapPin[]>(() => (this.result()?.intent === 'events' ? [] : (this.result()?.items ?? []) as PublicResourceSummary[])
    .filter((r) => !!r.coordinates)
    .map((r) => ({ id: r.id, title: r.name, subtitle: `${r.tenant.name}${r.location ? ' · ' + r.location : ''}`, url: `/${r.tenant.slug}`, coordinates: r.coordinates!, rating: (r.rating ?? r.tenant.rating)?.average ?? null })));
  protected readonly unmapped = computed(() => (this.result()?.items.length ?? 0) - this.pins().length);
  /** Numbered pages with gaps: 1 … 4 5 [6] 7 8 … 20 */
  protected readonly pages = computed<(number | null)[]>(() => {
    const r = this.result();
    if (!r || r.last_page <= 1) return [];
    const wanted = new Set([1, r.last_page, r.page - 2, r.page - 1, r.page, r.page + 1, r.page + 2].filter((p) => p >= 1 && p <= r.last_page));
    const sorted = [...wanted].sort((a, b) => a - b);
    return sorted.flatMap((p, i) => (i > 0 && p - sorted[i - 1] > 1 ? [null, p] : [p]));
  });
  protected readonly range = computed(() => {
    const r = this.result();
    return r && r.total ? { from: (r.page - 1) * r.per_page + 1, to: Math.min(r.total, r.page * r.per_page) } : null;
  });
  protected readonly noun = computed(() => {
    const n = this.result()?.total ?? 0;
    const words: Record<SearchScope, [string, string]> = { all: ['result', 'results'], stays: ['stay', 'stays'], venues: ['venue', 'venues'], events: ['event', 'events'] };
    return words[this.intent()][n === 1 ? 0 : 1];
  });
  /** Chips for every active filter, each with its own remove action. */
  protected readonly chips = computed(() => {
    const f = this.filters();
    const chips: { label: string; patch: Partial<Filters> }[] = [];
    f.types.forEach((t) => chips.push({ label: t, patch: { types: f.types.filter((x) => x !== t) } }));
    f.amenities.forEach((a) => chips.push({ label: a, patch: { amenities: f.amenities.filter((x) => x !== a) } }));
    f.event_types.forEach((t) => chips.push({ label: this.label(t), patch: { event_types: f.event_types.filter((x) => x !== t) } }));
    if (f.free) chips.push({ label: 'Free entry', patch: { free: false } });
    if (f.price_min || f.price_max) chips.push({ label: `${f.price_min || '0'} – ${f.price_max || 'any'}`, patch: { price_min: '', price_max: '' } });
    if (f.min_rating) chips.push({ label: `${f.min_rating}★ and up`, patch: { min_rating: '' } });
    if (f.free_cancellation) chips.push({ label: 'Free cancellation', patch: { free_cancellation: false } });
    if (f.breakfast) chips.push({ label: 'Breakfast included', patch: { breakfast: false } });
    if (f.instant) chips.push({ label: 'Instant confirmation', patch: { instant: false } });
    if (f.near_lat) chips.push({ label: `Within ${f.radius_km} km of you`, patch: { near_lat: '', near_lng: '', sort: f.sort === 'distance' ? 'recommended' : f.sort } });
    return chips;
  });

  protected isEvent(item: { kind?: string }): boolean { return this.intent() === 'events' || item.kind === 'event'; }
  protected label(value: string): string { return value.charAt(0).toUpperCase() + value.slice(1).replaceAll('_', ' '); }
  protected asEvent(item: PublicResourceSummary | PublicEventSummary): PublicEventSummary { return item as PublicEventSummary; }
  protected asResource(item: PublicResourceSummary | PublicEventSummary): PublicResourceSummary { return item as PublicResourceSummary; }

  constructor() {
    inject(Title).setTitle('Search places · Indawo');
    const meta = inject(Meta);
    meta.updateTag({ name: 'description', content: 'Search bookable stays, venues and events on Indawo.' });
    meta.updateTag({ name: 'robots', content: 'noindex,follow' });
    this.route.queryParamMap.subscribe((params) => {
      const intent = (SCOPES.includes(params.get('intent') as SearchScope) ? params.get('intent') : 'all') as SearchScope;
      this.intent.set(intent);
      this.form.reset({
        intent, location: params.get('location') ?? '', start: params.get('start') ?? '', end: params.get('end') ?? '',
        guests: +(params.get('guests') ?? 1), adults: +(params.get('adults') ?? params.get('guests') ?? 1), children: +(params.get('children') ?? 0),
        rooms: +(params.get('rooms') ?? 1), category: params.get('category') ?? '', event_type: params.get('event_type') ?? '',
      });
      const filters = this.readFilters(params, intent);
      this.filters.set(filters);
      this.budget.reset({ min: filters.price_min, max: filters.price_max });
      this.load(filters);
    });
  }

  // ---- actions (each updates the URL; the URL drives the search) --------

  protected submit(): void { this.navigate({ page: 1 }, true); }
  /** Category tabs: keep destination and dates, reset filters that belong to the old category. */
  protected setScope(scope: SearchScope): void {
    if (scope === this.intent()) return;
    this.form.controls.intent.setValue(scope);
    this.navigate({ page: 1 }, true);
  }
  protected update(patch: Partial<Filters>): void { this.navigate({ page: 1, ...patch }); }
  protected goTo(page: number): void { this.navigate({ page }); globalThis.scrollTo?.({ top: 0, behavior: 'smooth' }); }
  protected toggle(key: 'types' | 'amenities' | 'event_types', value: string): void {
    const list = this.filters()[key];
    this.update({ [key]: list.includes(value) ? list.filter((v) => v !== value) : [...list, value] });
  }
  protected applyBudget(): void { const b = this.budget.getRawValue(); this.update({ price_min: b.min ? String(b.min) : '', price_max: b.max ? String(b.max) : '' }); }
  protected clearAll(): void { this.update({ ...EMPTY, view: this.filters().view, per_page: this.filters().per_page }); }
  protected setView(view: 'list' | 'map'): void { this.navigate({ view }); }

  protected nearMe(): void {
    this.locationError.set('');
    if (!('geolocation' in navigator)) { this.locationError.set('Your browser cannot share its location.'); return; }
    this.locating.set(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => { this.locating.set(false); this.update({ near_lat: pos.coords.latitude.toFixed(5), near_lng: pos.coords.longitude.toFixed(5), sort: 'distance' }); },
      () => { this.locating.set(false); this.locationError.set('Location permission was not granted.'); },
      { timeout: 10000, maximumAge: 300000 },
    );
  }

  protected openPin(id: string): void {
    const item = (this.result()?.items as PublicResourceSummary[] | undefined)?.find((r) => r.id === id);
    if (item) void this.router.navigate(['/', item.tenant.slug], { queryParams: item.tenant.marketplace_ref ? { ref: item.tenant.marketplace_ref } : {} });
  }

  // ---- URL <-> state ----------------------------------------------------

  private readFilters(params: ParamMap, intent: SearchScope): Filters {
    const list = (key: string) => (params.get(key) ?? '').split(',').map((v) => v.trim()).filter(Boolean);
    const sort = params.get('sort') as Sort | null;
    const perPage = +(params.get('per_page') ?? 24);
    return {
      types: list('types'), amenities: list('amenities'), event_types: list('event_types'), free: params.get('free') === '1', price_min: params.get('price_min') ?? '', price_max: params.get('price_max') ?? '',
      min_rating: params.get('min_rating') ?? '', free_cancellation: params.get('free_cancellation') === '1', breakfast: params.get('breakfast') === '1',
      instant: params.get('instant') === '1', sort: sort && ['recommended', 'price_asc', 'price_desc', 'rating', 'distance', 'date'].includes(sort) ? sort : 'recommended',
      per_page: this.perPageOptions.includes(perPage) ? perPage : 24, page: Math.max(1, +(params.get('page') ?? 1) || 1),
      near_lat: params.get('near_lat') ?? '', near_lng: params.get('near_lng') ?? '', radius_km: params.get('radius_km') ?? '25',
      view: params.get('view') === 'map' && intent !== 'events' ? 'map' : 'list',
    };
  }

  /** Writes search bar + filters to the URL. Empty and default values are left out to keep links short. */
  private navigate(patch: Partial<Filters>, fromSearchBar = false): void {
    const f = { ...this.filters(), ...patch };
    const bar = this.form.getRawValue();
    const intentChanged = fromSearchBar && bar.intent !== this.intent();
    const filters = intentChanged ? { ...EMPTY, per_page: f.per_page } : f;
    const params: Params = {
      ...bar,
      types: filters.types.join(',') || null, amenities: filters.amenities.join(',') || null, event_types: filters.event_types.join(',') || null, free: filters.free ? 1 : null,
      price_min: filters.price_min || null, price_max: filters.price_max || null, min_rating: filters.min_rating || null,
      free_cancellation: filters.free_cancellation ? 1 : null, breakfast: filters.breakfast ? 1 : null, instant: filters.instant ? 1 : null,
      sort: filters.sort === 'recommended' ? null : filters.sort, per_page: filters.per_page === 24 ? null : filters.per_page,
      page: filters.page > 1 ? filters.page : null, near_lat: filters.near_lat || null, near_lng: filters.near_lng || null,
      radius_km: filters.near_lat ? filters.radius_km : null, view: filters.view === 'map' ? 'map' : null,
    };
    for (const key of Object.keys(params)) if (params[key] === '' || params[key] === undefined) params[key] = null;
    void this.router.navigate([], { relativeTo: this.route, queryParams: params });
  }

  private load(f: Filters): void {
    this.loading.set(true);
    this.failed.set(false);
    const bar = this.form.getRawValue();
    this.service.search({
      ...bar,
      intent: this.intent(),
      // Events and "everything" use the dates as a range; stays use them as check-in/out.
      date: this.intent() === 'events' ? bar.start : undefined,
      date_to: this.intent() === 'events' ? bar.end : undefined,
      event_types: f.event_types.join(','), free: f.free ? '1' : '',
      types: f.types.join(','), amenities: f.amenities.join(','), price_min: f.price_min, price_max: f.price_max, min_rating: f.min_rating,
      free_cancellation: f.free_cancellation ? '1' : '', breakfast: f.breakfast ? '1' : '', instant: f.instant ? '1' : '',
      sort: f.sort === 'distance' && !f.near_lat ? 'recommended' : f.sort, per_page: f.per_page, page: f.page,
      near_lat: f.near_lat, near_lng: f.near_lng, radius_km: f.near_lat ? f.radius_km : '',
    }).subscribe({
      next: (result) => { this.result.set(result); this.loading.set(false); },
      error: () => { this.failed.set(true); this.loading.set(false); },
    });
  }
}
