import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { Amenity, BookingMode } from '../resources/resources.service';

export type SearchIntent = 'stays' | 'venues' | 'events';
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
  tenant: { id: string; name: string; slug: string; logo_url: string | null; marketplace_ref?: string };
  location: string;
  promotion_priority?: number;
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
  intent: SearchIntent;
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
}
export interface MarketplaceSearchResult {
  items: (PublicResourceSummary | PublicEventSummary)[];
  total: number;
  page: number;
  per_page: number;
  intent: SearchIntent;
  adverts: Record<string, PublicAdvert[]>;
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
