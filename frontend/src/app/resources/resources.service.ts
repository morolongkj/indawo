import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';

export type BookingMode = 'hourly' | 'daily' | 'nightly' | 'multi_day' | 'quantity' | 'flexible';
export type ResourceStatus = 'active' | 'inactive' | 'maintenance';
export type CustomFieldType = 'text' | 'textarea' | 'number' | 'boolean' | 'select' | 'date';

export const BOOKING_MODES: { value: BookingMode; label: string; hint: string }[] = [
  { value: 'hourly', label: 'Hourly', hint: 'Booked by time (halls, rooms, grounds)' },
  { value: 'daily', label: 'Daily', hint: 'Whole days' },
  { value: 'multi_day', label: 'Multi-day', hint: 'Consecutive whole days' },
  { value: 'nightly', label: 'Nightly', hint: 'Check-in / check-out stays' },
  { value: 'quantity', label: 'Quantity', hint: 'Several identical units (chairs, projectors)' },
  { value: 'flexible', label: 'Flexible', hint: 'Any start and end time' },
];

export const DURATION_UNIT: Record<BookingMode, string> = {
  hourly: 'minutes',
  flexible: 'minutes',
  quantity: 'minutes',
  daily: 'days',
  multi_day: 'days',
  nightly: 'nights',
};

export interface CustomField {
  key: string;
  label: string;
  type: CustomFieldType;
  required: boolean;
  options: string[];
}

export interface ResourceType {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  icon: string | null;
  category: string;
  default_booking_mode: BookingMode;
  custom_fields: CustomField[];
  is_active: boolean;
  sort_order: number;
  resources_count: number;
}

export interface Amenity {
  id: string;
  name: string;
  icon: string | null;
  resources_count?: number;
}

export type OperatingHours = Partial<
  Record<
    'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat' | 'sun',
    { open: string; close: string } | null
  >
>;

export interface Resource {
  id: string;
  branch_id: string;
  resource_type_id: string;
  name: string;
  code: string;
  description: string | null;
  capacity: number | null;
  quantity: number;
  booking_mode: BookingMode;
  status: ResourceStatus;
  price: number;
  currency: string | null;
  deposit: number;
  minimum_duration: number | null;
  maximum_duration: number | null;
  buffer_before: number;
  buffer_after: number;
  check_in_time: string | null;
  check_out_time: string | null;
  operating_hours: OperatingHours | null;
  publicly_bookable: boolean;
  requires_approval: boolean;
  images: string[];
  image_urls: string[];
  attributes: Record<string, unknown>;
  sort_order: number;
  type: {
    id: string;
    name: string;
    icon: string | null;
    category: string;
    custom_fields: CustomField[];
  } | null;
  branch: { id: string; name: string } | null;
  amenity_ids: string[];
  amenities: Amenity[];
  accommodation_inventory?: boolean;
}

export type ResourceInput = Partial<
  Omit<Resource, 'id' | 'type' | 'branch' | 'amenities' | 'image_urls' | 'images'>
> & { amenity_ids?: string[] };

export interface PriceRule {
  id: string;
  resource_id: string;
  name: string;
  rule_type: 'override' | 'percentage';
  value: number;
  days_of_week: number[];
  starts_on: string | null;
  ends_on: string | null;
  priority: number;
  is_active: boolean;
}

export interface Closure {
  id: string;
  resource_id: string | null;
  branch_id: string | null;
  type: 'blackout' | 'maintenance' | 'closure';
  title: string;
  starts_at: string;
  ends_at: string;
  quantity: number | null;
  notes: string | null;
}

export interface AvailabilityResult {
  available: boolean;
  resource_id: string;
  window: { start: string; end: string; units: number; unit: 'minute' | 'day' | 'night' };
  quantity: number;
  capacity: number;
  remaining: number;
  reasons: { code: string; message: string }[];
  conflicts: CalendarEvent[];
}

export interface Quote {
  currency: string | null;
  unit: string;
  window: AvailabilityResult['window'];
  quantity: number;
  base_price: number;
  lines: { date: string; units: number; unit_price: number; amount: number; rule: string | null }[];
  subtotal: number;
  deposit: number;
  total: number;
}

export interface CalendarEvent {
  resource_id: string;
  start: string;
  end: string;
  quantity: number;
  source: 'closure' | 'booking' | string;
  reference: string | null;
  label: string;
  status: string | null;
}

export interface CalendarFeed {
  from: string;
  to: string;
  resources: Pick<
    Resource,
    | 'id'
    | 'name'
    | 'code'
    | 'branch_id'
    | 'resource_type_id'
    | 'booking_mode'
    | 'status'
    | 'quantity'
    | 'operating_hours'
  >[];
  events: CalendarEvent[];
}

@Injectable({ providedIn: 'root' })
export class ResourcesService {
  private readonly api = inject(ApiService);

  // types & amenities
  types(): Observable<ResourceType[]> {
    return this.api.get('resource-types');
  }
  createType(input: Partial<ResourceType>): Observable<ResourceType> {
    return this.api.post('resource-types', input);
  }
  updateType(id: string, input: Partial<ResourceType>): Observable<ResourceType> {
    return this.api.put(`resource-types/${id}`, input);
  }
  deleteType(id: string): Observable<null> {
    return this.api.delete(`resource-types/${id}`);
  }
  amenities(): Observable<Amenity[]> {
    return this.api.get('amenities');
  }
  createAmenity(input: Partial<Amenity>): Observable<Amenity> {
    return this.api.post('amenities', input);
  }
  updateAmenity(id: string, input: Partial<Amenity>): Observable<Amenity> {
    return this.api.put(`amenities/${id}`, input);
  }
  deleteAmenity(id: string): Observable<null> {
    return this.api.delete(`amenities/${id}`);
  }

  // resources
  list(query: ListQuery = {}): Observable<Page<Resource>> {
    return this.api.page('resources', query);
  }
  get(id: string): Observable<Resource> {
    return this.api.get(`resources/${id}`);
  }
  create(input: ResourceInput): Observable<Resource> {
    return this.api.post('resources', input);
  }
  update(id: string, input: ResourceInput): Observable<Resource> {
    return this.api.put(`resources/${id}`, input);
  }
  delete(id: string): Observable<null> {
    return this.api.delete(`resources/${id}`);
  }
  uploadImage(id: string, file: File): Observable<Resource> {
    const form = new FormData();
    form.append('image', file);
    return this.api.upload(`resources/${id}/images`, form);
  }
  removeImage(id: string, index: number): Observable<Resource> {
    return this.api.delete(`resources/${id}/images/${index}`);
  }
  /** `order` lists the current image indexes in their new order; the first becomes the cover. */
  reorderImages(id: string, order: number[]): Observable<Resource> {
    return this.api.put(`resources/${id}/images/order`, { order });
  }

  // pricing
  priceRules(resourceId: string): Observable<PriceRule[]> {
    return this.api.get(`resources/${resourceId}/price-rules`);
  }
  createPriceRule(resourceId: string, input: Partial<PriceRule>): Observable<PriceRule> {
    return this.api.post(`resources/${resourceId}/price-rules`, input);
  }
  updatePriceRule(id: string, input: Partial<PriceRule>): Observable<PriceRule> {
    return this.api.put(`resource-price-rules/${id}`, input);
  }
  deletePriceRule(id: string): Observable<null> {
    return this.api.delete(`resource-price-rules/${id}`);
  }
  quote(resourceId: string, start: string, end: string, quantity = 1): Observable<Quote> {
    return this.api.post('pricing/quote', { resource_id: resourceId, start, end, quantity });
  }

  // closures & availability
  closures(filters: ListQuery = {}): Observable<Closure[]> {
    return this.api.get('resource-closures', filters);
  }
  createClosure(input: Partial<Closure>): Observable<Closure> {
    return this.api.post('resource-closures', input);
  }
  updateClosure(id: string, input: Partial<Closure>): Observable<Closure> {
    return this.api.put(`resource-closures/${id}`, input);
  }
  deleteClosure(id: string): Observable<null> {
    return this.api.delete(`resource-closures/${id}`);
  }
  check(
    resourceId: string,
    start: string,
    end: string,
    quantity = 1,
  ): Observable<AvailabilityResult> {
    return this.api.post('availability/check', { resource_id: resourceId, start, end, quantity });
  }
  calendar(query: ListQuery, endpoint = 'resource-calendar'): Observable<CalendarFeed> {
    return this.api.get(endpoint, query);
  }
}
