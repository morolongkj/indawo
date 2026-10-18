import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { Amenity, BookingMode } from '../resources/resources.service';

export type SearchIntent = 'stays' | 'venues' | 'events';
/** 'all' searches stays, venues and events together. */
export type SearchScope = SearchIntent | 'all';
export interface RatingSummary { average: number; count: number; }
export interface Coordinates { lat: number; lng: number; }
export interface PublicTenantSummary {
  id: string;
  slug: string;
  name: string;
  headline: string | null;
  description: string | null;
  business_types: string[];
  logo_url: string | null;
  cover_image_url: string | null;
  location: string;
  starting_price: number | null;
  currency: string;
  is_featured: boolean;
  is_promoted: boolean;
  promotion_priority: number;
  marketplace_ref?: string;
  rating?: RatingSummary | null;
  coordinates?: Coordinates | null;
}
export interface PublicResourceSummary {
  id: string;
  name: string;
  description: string | null;
  capacity: number | null;
  booking_mode: BookingMode;
  price: number;
  currency: string | null;
  deposit: number;
  image_urls: string[];
  requires_approval: boolean;
  type: { id: string; name: string; icon: string | null; category: string } | null;
  branch: { id: string; name: string } | null;
  amenities: Amenity[];
  intent: Exclude<SearchIntent, 'events'>;
  tenant: { id: string; name: string; slug: string; logo_url: string | null; marketplace_ref?: string; rating?: RatingSummary | null };
  location: string;
  promotion_priority?: number;
  rating?: RatingSummary | null;
  coordinates?: Coordinates | null;
  distance_km?: number;
  instant_booking?: boolean;
  offers?: { free_cancellation: boolean; breakfast: boolean };
  display_price?: number;
  stay_pricing?: {
    total: number;
    nightly_rate: number;
    nights: number;
    rooms: number;
    adults: number;
    children: number;
    rate_plan_id: string;
    rate_plan: string;
    currency: string;
    refundable?: boolean;
    meal_plan?: string | null;
  };
}
export interface PublicAdvert {
  id: string;
  title: string;
  description: string | null;
  type: string;
  image_url: string;
  mobile_image_url: string | null;
  target_url: string;
  advertiser_name: string;
}
export interface PublicEventSummary {
  id: string;
  slug: string;
  name: string;
  summary: string | null;
  event_type: string;
  status: string;
  starts_at: string;
  ends_at: string;
  venue_name: string | null;
  city: string | null;
  capacity: number | null;
  promotion_priority?: number;
  tenant: { id: string; name: string; slug: string; logo_url: string | null; marketplace_ref?: string };
  /** Cheapest on-sale ticket; 0 = free entry, null/absent = no tickets on sale. */
  from_price?: number | null;
  currency?: string;
}
export interface MarketplaceHome {
  featuredTenants: PublicTenantSummary[];
  featuredResources: PublicResourceSummary[];
  popularStays: PublicResourceSummary[];
  upcomingEvents: PublicEventSummary[];
  promotedListings: PublicResourceSummary[];
  categories: { key: string; name: string; count: number; intent: SearchIntent }[];
  locations: { name: string; count: number }[];
  adverts: Record<string, PublicAdvert[]>;
}
export interface MarketplaceSearchRequest {
  [key: string]: string | number | boolean | undefined;
  intent: SearchScope;
  location?: string;
  start?: string;
  end?: string;
  guests?: number;
  adults?: number;
  children?: number;
  rooms?: number;
  category?: string;
  date?: string;
  event_type?: string;
  venue_type?: string;
  page?: number;
  sort?: 'recommended' | 'rating' | 'distance' | 'price' | 'price_asc' | 'price_desc' | 'date' | '';
  event_types?: string;
  date_to?: string;
  free?: string;
  per_page?: number;
  types?: string;
  amenities?: string;
  price_min?: string;
  price_max?: string;
  free_cancellation?: string;
  breakfast?: string;
  instant?: string;
  min_rating?: string;
  near_lat?: string;
  near_lng?: string;
  radius_km?: string;
}
export interface MarketplaceSearchResult {
  /** In 'all' searches every item carries kind: 'stay' | 'venue' | 'event'. */
  items: ((PublicResourceSummary | PublicEventSummary) & { kind?: 'stay' | 'venue' | 'event' })[];
  total: number;
  page: number;
  per_page: number;
  last_page: number;
  intent: SearchScope;
  adverts: Record<string, PublicAdvert[]>;
  /** Option counts for the filter sidebar (stays and venues). */
  facets?: SearchFacets;
}
export interface FacetOption<T = string> { value: T; count: number; }
/** Every key is optional: each search mode returns the facets that apply to it. */
export interface SearchFacets {
  categories?: FacetOption<'stays' | 'venues' | 'events'>[];
  types?: FacetOption[];
  amenities?: FacetOption[];
  event_types?: FacetOption[];
  ratings?: FacetOption<number>[];
  popular?: { free_cancellation?: number; breakfast?: number; instant?: number; free?: number };
  price?: { min: number | null; max: number | null };
}

@Injectable({ providedIn: 'root' })
export class MarketplaceService {
  private readonly api = inject(ApiService);
  home(): Observable<MarketplaceHome> {
    return this.api.get('public/home');
  }
  search(query: MarketplaceSearchRequest): Observable<MarketplaceSearchResult> {
    return this.api.get('public/search', query);
  }
  /** Counts advert impressions; failures are ignored (analytics only). */
  impressions(ids: string[]): void {
    if (ids.length) this.api.post('public/adverts/impressions', { ids }).subscribe({ error: () => undefined });
  }
  /** Tracked click-through URL (the API redirects to the stored target). */
  clickUrl(advertId: string): string {
    return this.api.url(`public/adverts/${advertId}/click`);
  }
}
