import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { AvailabilityResult, Quote, Resource } from '../resources/resources.service';

export interface PublicOrganisation {
  name: string;
  slug: string;
  email: string | null;
  phone: string | null;
  website: string | null;
  country: string;
  currency: string;
  address: Record<string, string>;
  logo_url: string | null;
  hero_image_url?: string | null;
  branding: Record<string, string>;
  locations?: { name: string; city: string | null; address: string | null; lat: number; lng: number }[];
}

export interface PublicBookingOptions {
  policy:
    | 'instant_confirmation'
    | 'manual_approval'
    | 'quotation_required'
    | 'deposit_required'
    | 'full_payment_required';
  guest_checkout: boolean;
  currency: string;
}

export interface PublicBookingResult {
  booking_number: string;
  status: string;
  policy?: PublicBookingOptions['policy'];
  currency: string;
  subtotal?: number;
  total: number;
  deposit_required?: number;
  hold_expires_at?: string | null;
  /** Record-scoped customer portal link (view booking, pay, upload proof). */
  portal_url?: string | null;
}

export interface PublicMealPackage {
  id: string; name: string; description: string | null; meal_type: string;
  pricing_type: 'per_person' | 'fixed' | 'per_serving' | 'per_day'; price: number; currency: string; minimum_quantity: number;
}
export interface PackageStay {
  branch_id: string; check_in: string; check_out: string; adults: number; children: number;
  rooms: { room_type_id: string; rate_plan_id: string; quantity: number; adults: number; children: number }[];
  extras: { extra_id: string; quantity: number; persons: number }[];
}
export interface PackageMeal { meal_package_id: string; quantity: number; days?: number; service_date: string; service_time?: string; }
export interface PackageRequest { items: PublicSelection[]; stay?: PackageStay | null; catering: PackageMeal[]; }
export interface PackageQuote {
  currency: string; total: number; deposit: number;
  lines: { type: 'space' | 'stay' | 'catering'; description: string; detail: string; quantity: number; total: number }[];
}
export interface PublicSelection {
  resource_id: string;
  start: string;
  end: string;
  quantity: number;
}
export interface PublicStayExtra {
  id: string;
  name: string;
  description: string | null;
  pricing_type: 'per_stay' | 'per_night' | 'per_person' | 'per_person_per_night' | 'per_unit';
  price: number;
}
export interface PublicStayQuote {
  room_type_id: string;
  rate_plan_id: string;
  room_type: string;
  rate_plan: string;
  currency: string;
  check_in: string;
  check_out: string;
  nights: number;
  quantity: number;
  adults: number;
  children: number;
  nightly_breakdown: { date: string; unit_price: number; amount: number; rate: string }[];
  room_total: number;
  extras: { extra_id: string; name: string; total: number }[];
  extras_total: number;
  total: number;
}
export interface PublicStaySearch {
  items: {
    room_type: { id: string; branch_id: string; inventory_resource_id: string; name: string };
    rate_plan: { id: string; name: string };
    available_quantity: number;
    quote: PublicStayQuote;
  }[];
}
export interface PublicStayRequest {
  branch_id: string;
  check_in: string;
  check_out: string;
  adults: number;
  children: number;
  rooms: {
    room_type_id: string;
    rate_plan_id: string;
    quantity: number;
    adults: number;
    children: number;
  }[];
  extras: { extra_id: string; quantity: number; persons: number }[];
  special_requests: string;
  customer: Record<string, string>;
  marketplace_ref?: string;
}

@Injectable({ providedIn: 'root' })
export class PublicBookingService {
  private readonly api = inject(ApiService);

  profile(slug: string): Observable<PublicOrganisation> {
    return this.api.get(`public/${slug}/profile`);
  }
  resources(slug: string): Observable<Resource[]> {
    return this.api.get(`public/${slug}/resources`);
  }
  options(slug: string): Observable<PublicBookingOptions> {
    return this.api.get(`public/${slug}/booking-options`);
  }
  availability(slug: string, selection: PublicSelection): Observable<AvailabilityResult> {
    return this.api.post(`public/${slug}/availability`, selection);
  }
  quote(slug: string, selection: PublicSelection): Observable<Quote> {
    return this.api.post(`public/${slug}/pricing/quote`, selection);
  }
  request(slug: string, input: unknown): Observable<PublicBookingResult> {
    return this.api.post(`public/${slug}/bookings`, input);
  }
  staySearch(slug: string, query: Record<string, string | number>): Observable<PublicStaySearch> {
    return this.api.get(`public/${slug}/stays/search`, query);
  }
  stayExtras(slug: string): Observable<PublicStayExtra[]> {
    return this.api.get(`public/${slug}/stays/extras`);
  }
  stayQuote(slug: string, input: Record<string, unknown>): Observable<PublicStayQuote> {
    return this.api.post(`public/${slug}/stays/quote`, input);
  }
  stayBook(slug: string, input: PublicStayRequest): Observable<PublicBookingResult> {
    return this.api.post(`public/${slug}/stays/book`, input);
  }
  /** Fixed-price meal packages that can be added to a package booking (empty when catering is off). */
  mealPackages(slug: string): Observable<PublicMealPackage[]> {
    return this.api.get(`public/${slug}/catering/packages`);
  }
  packageQuote(slug: string, input: PackageRequest): Observable<PackageQuote> {
    return this.api.post(`public/${slug}/package-bookings/quote`, input);
  }
  packageRequest(slug: string, input: PackageRequest & Record<string, unknown>): Observable<PublicBookingResult> {
    return this.api.post(`public/${slug}/package-bookings`, input);
  }
}
