import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';

export type RoomStatus = 'available' | 'occupied' | 'reserved' | 'out_of_service' | 'maintenance';
export interface RoomType {
  id: string;
  branch_id: string;
  inventory_resource_id: string;
  name: string;
  code: string;
  description: string | null;
  maximum_adults: number;
  maximum_children: number;
  maximum_occupancy: number;
  base_rate: number;
  currency: string;
  bed_configuration: { type: string; quantity: number }[];
  default_check_in_time: string;
  default_check_out_time: string;
  minimum_stay_nights: number;
  maximum_stay_nights: number | null;
  status: string;
  publicly_bookable: boolean;
  inventory: number;
}
export interface Room {
  id: string;
  branch_id: string;
  resource_id: string;
  room_type_id: string;
  room_number: string;
  floor: string | null;
  status: RoomStatus;
  notes: string | null;
  room_type: RoomType;
}
export interface RatePlan {
  id: string;
  branch_id: string | null;
  name: string;
  code: string;
  description: string | null;
  meal_plan: string;
  cancellation_policy_text: string | null;
  refundable: boolean;
  minimum_stay_nights: number | null;
  maximum_stay_nights: number | null;
  active: boolean;
}
export interface AccommodationRate {
  id: string;
  room_type_id: string;
  rate_plan_id: string;
  name: string;
  start_date: string | null;
  end_date: string | null;
  days_of_week: number[];
  amount: number;
  rate_kind: string;
  active: boolean;
  priority: number;
}
export interface StayRoom {
  id: string;
  room_type_id: string;
  rate_plan_id: string;
  quantity: number;
  adults: number;
  children: number;
  room_total: number;
  room_type: RoomType;
}
export interface AccommodationGuest {
  id: string;
  stay_room_id: string | null;
  room_allocation_id: string | null;
  first_name: string;
  last_name: string;
  email: string | null;
  phone: string | null;
  guest_type: 'adult' | 'child';
  is_primary_guest: boolean;
}
export interface Stay {
  id: string;
  booking_id: string;
  branch_id: string;
  customer_id: string;
  check_in_date: string;
  check_out_date: string;
  number_of_nights: number;
  adults: number;
  children: number;
  status: string;
  group_name: string | null;
  special_requests: string | null;
  booking: {
    id: string;
    booking_number: string;
    title: string;
    status: string;
    currency: string;
    total: number;
  };
  customer: {
    id: string;
    name: string;
    organisation_name: string | null;
    email: string | null;
    phone: string | null;
  };
  rooms: StayRoom[];
  allocations?: {
    id: string;
    stay_room_id: string;
    room_id: string;
    released_at: string | null;
    room: Room;
  }[];
  guests?: AccommodationGuest[];
  extras?: unknown[];
}
export interface StaySearch {
  check_in: string;
  check_out: string;
  nights: number;
  adults: number;
  children: number;
  rooms: number;
  items: {
    room_type: RoomType;
    rate_plan: RatePlan;
    available_quantity: number;
    nights: number;
    quote: {
      total: number;
      currency: string;
      nightly_breakdown: { date: string; unit_price: number; amount: number }[];
    };
  }[];
}
export interface AccommodationDashboard {
  check_ins: number;
  check_outs: number;
  occupied: number;
  available: number;
  reserved: number;
  out_of_service: number;
}

@Injectable({ providedIn: 'root' })
export class AccommodationService {
  private readonly api = inject(ApiService);
  dashboard(): Observable<AccommodationDashboard> {
    return this.api.get('accommodation/dashboard');
  }
  roomTypes(): Observable<RoomType[]> {
    return this.api.get('accommodation/room-types');
  }
  createRoomType(v: Record<string, unknown>): Observable<RoomType> {
    return this.api.post('accommodation/room-types', v);
  }
  updateRoomType(id: string, v: Record<string, unknown>): Observable<RoomType> {
    return this.api.put(`accommodation/room-types/${id}`, v);
  }
  rooms(): Observable<Room[]> {
    return this.api.get('accommodation/rooms');
  }
  createRoom(v: Record<string, unknown>): Observable<Room> {
    return this.api.post('accommodation/rooms', v);
  }
  updateRoom(id: string, v: Record<string, unknown>): Observable<Room> {
    return this.api.put(`accommodation/rooms/${id}`, v);
  }
  ratePlans(): Observable<RatePlan[]> {
    return this.api.get('accommodation/rate-plans');
  }
  createRatePlan(v: Record<string, unknown>): Observable<RatePlan> {
    return this.api.post('accommodation/rate-plans', v);
  }
  updateRatePlan(id: string, v: Record<string, unknown>): Observable<RatePlan> {
    return this.api.put(`accommodation/rate-plans/${id}`, v);
  }
  rates(): Observable<AccommodationRate[]> {
    return this.api.get('accommodation/rates');
  }
  createRate(v: Record<string, unknown>): Observable<AccommodationRate> {
    return this.api.post('accommodation/rates', v);
  }
  search(q: Record<string, string | number>): Observable<StaySearch> {
    return this.api.get('accommodation/search', q);
  }
  stays(q: ListQuery = {}): Observable<Page<Stay>> {
    return this.api.page('accommodation/stays', q);
  }
  stay(id: string): Observable<Stay> {
    return this.api.get(`accommodation/stays/${id}`);
  }
  createStay(v: Record<string, unknown>): Observable<Stay> {
    return this.api.post('accommodation/stays', v);
  }
  allocate(id: string, stayRoomId: string, roomId: string): Observable<Stay> {
    return this.api.post(`accommodation/stays/${id}/allocate`, {
      stay_room_id: stayRoomId,
      room_id: roomId,
    });
  }
  assignGuest(
    id: string,
    guestId: string,
    stayRoomId: string | null,
    roomAllocationId: string | null,
  ): Observable<Stay> {
    return this.api.put(`accommodation/stays/${id}/guests/${guestId}`, {
      stay_room_id: stayRoomId,
      room_allocation_id: roomAllocationId,
    });
  }
  checkIn(id: string): Observable<Stay> {
    return this.api.post(`accommodation/stays/${id}/check-in`);
  }
  checkOut(id: string): Observable<Stay> {
    return this.api.post(`accommodation/stays/${id}/check-out`);
  }
  cancel(id: string, reason: string): Observable<Stay> {
    return this.api.post(`accommodation/stays/${id}/cancel`, { reason });
  }
  noShow(id: string): Observable<Stay> {
    return this.api.post(`accommodation/stays/${id}/no-show`);
  }
  settings(): Observable<Record<string, unknown>> {
    return this.api.get('accommodation/settings');
  }
  saveSettings(v: Record<string, unknown>): Observable<Record<string, unknown>> {
    return this.api.put('accommodation/settings', v);
  }
}
