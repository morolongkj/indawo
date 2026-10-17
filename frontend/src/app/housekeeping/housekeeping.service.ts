import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';
import { Room, RoomType } from '../accommodation/accommodation.service';

export type HousekeepingStatus =
  'clean' | 'dirty' | 'cleaning' | 'needs_inspection' | 'inspected' | 'out_of_service';
export type TaskStatus =
  'pending' | 'assigned' | 'in_progress' | 'completed' | 'inspected' | 'cancelled' | 'blocked';
export interface HousekeepingRoom extends Room {
  housekeeping: {
    id: string;
    status: HousekeepingStatus;
    notes: string | null;
    last_cleaned_at: string | null;
    last_inspected_at: string | null;
  };
  ready: boolean;
  room_type: RoomType;
}
export interface Staff {
  id: string;
  name: string;
  email: string;
  job_title: string | null;
}
export interface ChecklistItem {
  id: string;
  label: string;
  is_required: boolean | number;
  is_completed: boolean | number;
}
export interface ChecklistTemplate {
  id: string;
  name: string;
  description: string | null;
  branch_id: string | null;
  room_type_id: string | null;
  task_type: string | null;
  active: boolean | number;
  items: ChecklistItem[];
}
export interface HousekeepingTask {
  id: string;
  branch_id: string;
  room_id: string;
  stay_id: string | null;
  task_type: string;
  priority: string;
  status: TaskStatus;
  assigned_to: string | null;
  scheduled_for: string | null;
  started_at: string | null;
  completed_at: string | null;
  notes: string | null;
  room: Room;
  room_type: RoomType;
  assignee: Staff | null;
  checklist: ChecklistItem[];
}
export interface HousekeepingDashboard {
  rooms: Record<HousekeepingStatus, number>;
  today: { check_outs: number; arrivals: number };
  tasks: { unassigned: number; in_progress: number; awaiting_inspection: number };
  urgent_turnarounds: {
    room: HousekeepingRoom;
    next_arrival_at: string;
    turnaround_priority: string;
  }[];
  workload: { user: Staff; assigned: number; completed: number; in_progress: number }[];
}
export interface Issue {
  id: string;
  room_id: string;
  task_id: string | null;
  category: string;
  description: string;
  severity: string;
  status: string;
  has_photo: boolean;
  created_at: string;
}
export interface LostFound {
  id: string;
  room_id: string;
  item_description: string;
  found_at: string;
  status: string;
  notes: string | null;
}
export interface HousekeepingSettings {
  require_housekeeping_inspection: boolean;
  require_complete_checklist: boolean;
  stayover_cleaning_policy: 'daily' | 'on_request' | 'none';
  default_checkout_clean_priority: string;
  auto_create_checkout_tasks: boolean;
  cleaning_target_minutes: number;
}

@Injectable({ providedIn: 'root' })
export class HousekeepingService {
  private readonly api = inject(ApiService);
  dashboard(): Observable<HousekeepingDashboard> {
    return this.api.get('housekeeping/dashboard');
  }
  rooms(q: ListQuery = {}): Observable<HousekeepingRoom[]> {
    return this.api.get('housekeeping/rooms', q);
  }
  updateRoom(id: string, status: HousekeepingStatus, notes = ''): Observable<unknown> {
    return this.api.put(`housekeeping/rooms/${id}/status`, { status, notes });
  }
  tasks(q: ListQuery = {}): Observable<Page<HousekeepingTask>> {
    return this.api.page('housekeeping/tasks', q);
  }
  task(id: string): Observable<HousekeepingTask> {
    return this.api.get(`housekeeping/tasks/${id}`);
  }
  createTask(v: Record<string, unknown>): Observable<HousekeepingTask> {
    return this.api.post('housekeeping/tasks', v);
  }
  assign(id: string, assigned_to: string): Observable<HousekeepingTask> {
    return this.api.post(`housekeeping/tasks/${id}/assign`, { assigned_to });
  }
  action(
    id: string,
    action: 'start' | 'complete' | 'inspect' | 'reject' | 'cancel',
    body: Record<string, unknown> = {},
  ): Observable<HousekeepingTask> {
    return this.api.post(`housekeeping/tasks/${id}/${action}`, body);
  }
  checklist(id: string, itemId: string, completed: boolean): Observable<ChecklistItem[]> {
    return this.api.put(`housekeeping/tasks/${id}/checklist/${itemId}`, { completed });
  }
  checklists(): Observable<ChecklistTemplate[]> {
    return this.api.get('housekeeping/checklists');
  }
  createChecklist(v: Record<string, unknown>): Observable<ChecklistTemplate> {
    return this.api.post('housekeeping/checklists', v);
  }
  updateChecklist(id: string, v: Record<string, unknown>): Observable<ChecklistTemplate> {
    return this.api.put(`housekeeping/checklists/${id}`, v);
  }
  staff(): Observable<Staff[]> {
    return this.api.get('housekeeping/staff');
  }
  issues(): Observable<Issue[]> {
    return this.api.get('housekeeping/issues');
  }
  createIssue(v: Record<string, unknown>): Observable<Issue> {
    return this.api.post('housekeeping/issues', v);
  }
  uploadIssuePhoto(id: string, photo: File): Observable<Issue> {
    const form = new FormData();
    form.append('photo', photo);
    return this.api.upload(`housekeeping/issues/${id}/photo`, form);
  }
  lostFound(): Observable<LostFound[]> {
    return this.api.get('housekeeping/lost-found');
  }
  createLostFound(v: Record<string, unknown>): Observable<LostFound> {
    return this.api.post('housekeeping/lost-found', v);
  }
  settings(): Observable<HousekeepingSettings> {
    return this.api.get('housekeeping/settings');
  }
  updateSettings(v: HousekeepingSettings): Observable<HousekeepingSettings> {
    return this.api.put('housekeeping/settings', v);
  }
}
