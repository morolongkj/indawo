import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';

export type TaskStatus = 'pending' | 'assigned' | 'in_progress' | 'completed' | 'blocked' | 'cancelled';
export interface ChecklistItem { id: string; label: string; is_required: number | boolean; is_completed: number | boolean; }
export interface OpsTask {
  id: string; title: string; description: string | null; branch_id: string; team_id: string | null; assigned_to: string | null; assignee_name: string | null;
  booking_id: string | null; event_id: string | null; priority: 'low' | 'normal' | 'high' | 'urgent'; status: TaskStatus; due_at: string | null;
  blocked_reason: string | null; is_overdue: boolean; team: { id: string; name: string; color: string | null } | null;
  checklist_progress: { done: number; total: number }; checklist?: ChecklistItem[];
}
export interface Team { id: string; name: string; description: string | null; color: string | null; active: number | boolean; members: { id: string; name: string }[]; }
export interface TemplateTask { id?: string; title: string; description?: string | null; team_id?: string | null; priority: string; offset_hours: number; steps: string[]; }
export interface TaskTemplate { id: string; name: string; description: string | null; trigger: 'manual' | 'booking_confirmed' | 'event_published'; event_type: string | null; active: number | boolean; tasks: TemplateTask[]; }

@Injectable({ providedIn: 'root' })
export class OperationsService {
  private readonly api = inject(ApiService);
  tasks(query: ListQuery = {}): Observable<Page<OpsTask>> { return this.api.page('operations/tasks', query); }
  task(id: string): Observable<OpsTask> { return this.api.get(`operations/tasks/${id}`); }
  create(input: object): Observable<OpsTask> { return this.api.post('operations/tasks', input); }
  assign(id: string, userId: string | null): Observable<OpsTask> { return this.api.post(`operations/tasks/${id}/assign`, { assigned_to: userId }); }
  transition(id: string, action: 'start' | 'complete' | 'block' | 'resume' | 'cancel', reason?: string): Observable<OpsTask> { return this.api.post(`operations/tasks/${id}/${action}`, reason ? { reason } : {}); }
  tick(id: string, itemId: string, completed: boolean): Observable<OpsTask> { return this.api.put(`operations/tasks/${id}/checklist/${itemId}`, { completed }); }
  teams(): Observable<Team[]> { return this.api.get('operations/teams'); }
  saveTeam(input: object, id?: string): Observable<Team> { return id ? this.api.put(`operations/teams/${id}`, input) : this.api.post('operations/teams', input); }
  templates(): Observable<TaskTemplate[]> { return this.api.get('operations/templates'); }
  saveTemplate(input: object, id?: string): Observable<TaskTemplate> { return id ? this.api.put(`operations/templates/${id}`, input) : this.api.post('operations/templates', input); }
  generate(templateId: string, ref: { booking_id?: string; event_id?: string }): Observable<OpsTask[]> { return this.api.post(`operations/templates/${templateId}/generate`, ref); }
}
