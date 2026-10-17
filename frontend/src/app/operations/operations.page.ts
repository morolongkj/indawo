import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { Pagination } from '../core/models/api.models';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { StaffUser, UsersService } from '../users/users.service';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';
import { OperationsService, OpsTask, TaskTemplate, Team, TemplateTask } from './operations.service';

type Tab = 'mine' | 'open' | 'all' | 'teams' | 'templates';

/** Operational tasks, teams and booking/event task templates. Card layout works on phones. */
@Component({
  selector: 'app-operations-page',
  imports: [DatePipe, FormsModule, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Tasks" subtitle="Set-up, AV, rooms, kitchen and cleaning work for bookings and events.">
      @if (canManage && !['teams', 'templates'].includes(tab())) { <button class="btn btn-primary btn-icon" (click)="newTask()"><i class="bi bi-plus-lg"></i>New task</button> }
      @if (canTeams && tab() === 'teams') { <button class="btn btn-primary btn-icon" (click)="editTeam()"><i class="bi bi-plus-lg"></i>New team</button> }
      @if (canTeams && tab() === 'templates') { <button class="btn btn-primary btn-icon" (click)="editTemplate()"><i class="bi bi-plus-lg"></i>New template</button> }
    </app-page-header>
    <nav class="in-tabs">
      <button [class.active]="tab() === 'mine'" (click)="setTab('mine')"><i class="bi bi-person-check"></i>My tasks</button>
      @if (canManage) { <button [class.active]="tab() === 'open'" (click)="setTab('open')"><i class="bi bi-list-task"></i>Open</button><button [class.active]="tab() === 'all'" (click)="setTab('all')"><i class="bi bi-list"></i>All</button> }
      @if (canTeams) { <button [class.active]="tab() === 'teams'" (click)="setTab('teams')"><i class="bi bi-people"></i>Teams</button><button [class.active]="tab() === 'templates'" (click)="setTab('templates')"><i class="bi bi-diagram-3"></i>Templates</button> }
    </nav>

    @if (tab() === 'teams') {
      <div class="row g-3">@for (t of teams(); track t.id) { <div class="col-md-4"><div class="card h-100" role="button" tabindex="0" (click)="editTeam(t)" (keydown.enter)="editTeam(t)"><div class="card-body"><h3 class="h6"><i class="bi bi-circle-fill me-1" [style.color]="t.color ?? '#1f3a5f'"></i>{{ t.name }}</h3><p class="small text-muted-2 mb-1">{{ t.description }}</p><small>{{ memberNames(t) || 'No members' }}</small></div></div></div> }
        @empty { <div class="col-12"><div class="card"><app-empty-state icon="bi-people" title="No teams" message="Create teams such as Facilities, Technical and Kitchen." /></div></div> }</div>
    } @else if (tab() === 'templates') {
      <div class="d-grid gap-2">@for (t of templates(); track t.id) { <div class="card" role="button" tabindex="0" (click)="editTemplate(t)" (keydown.enter)="editTemplate(t)"><div class="card-body d-flex justify-content-between"><div><strong>{{ t.name }}</strong><div class="small text-muted-2">{{ t.tasks.length }} task(s) · {{ triggerLabel(t.trigger) }}@if (t.event_type) { · {{ t.event_type }} }</div></div>@if (!t.active) { <span class="badge badge-soft bg-secondary">Inactive</span> }</div></div> }
        @empty { <div class="card"><app-empty-state icon="bi-diagram-3" title="No templates" message="E.g. “Wedding setup”: arrange chairs, clean hall, set up PA, prepare dinners — generated when a booking confirms." /></div> }</div>
    } @else {
      @if (loading()) { <div class="py-5 text-center"><span class="spinner-border text-primary"></span></div> }
      @else {
        <div class="in-card-list">
          @for (t of tasks(); track t.id) {
            <article class="in-item" (click)="open(t)" (keydown.enter)="open(t)" tabindex="0">
              <i class="bi fs-4" [class]="t.status === 'completed' ? 'bi-check-circle-fill text-success' : t.status === 'blocked' ? 'bi-exclamation-octagon-fill text-danger' : 'bi-circle text-muted-2'"></i>
              <div class="flex-grow-1">
                <div class="d-flex flex-wrap gap-2 align-items-center"><strong>{{ t.title }}</strong><app-status-badge [status]="t.status" />@if (t.priority !== 'normal') { <app-status-badge [status]="t.priority" /> }</div>
                <div class="small text-muted-2">@if (t.due_at) { <span [class.text-danger]="t.is_overdue">Due {{ t.due_at | date: 'EEE d MMM, HH:mm' }}</span> }@if (t.team) { · {{ t.team.name }} }@if (t.assignee_name) { · {{ t.assignee_name }} }@if (t.checklist_progress.total) { · {{ t.checklist_progress.done }}/{{ t.checklist_progress.total }} steps }</div>
              </div>
            </article>
          } @empty { <div class="card"><app-empty-state icon="bi-list-check" title="Nothing here" message="Tasks assigned to you or your team appear here." /></div> }
        </div>
        <app-pagination [pagination]="pagination()" (pageChange)="page.set($event); load()" />
      }
    }

    <app-drawer [open]="taskOpen()" [title]="task()?.title ?? 'New task'" width="560px" (closed)="taskOpen.set(false)">
      @if (task(); as t) {
        <div class="d-flex flex-wrap gap-2 mb-2"><app-status-badge [status]="t.status" /><app-status-badge [status]="t.priority" />@if (t.team) { <span class="badge badge-soft bg-primary">{{ t.team.name }}</span> }</div>
        @if (t.description) { <p>{{ t.description }}</p> }
        @if (t.blocked_reason) { <div class="alert alert-danger small py-2">Blocked: {{ t.blocked_reason }}</div> }
        <p class="small text-muted-2">@if (t.due_at) { Due {{ t.due_at | date: 'medium' }} · } Assigned to {{ t.assignee_name ?? 'nobody yet' }}</p>
        @if (t.checklist?.length) {
          <div class="in-section-title">Checklist</div>
          <div class="list-group mb-3">@for (item of t.checklist!; track item.id) {
            <label class="list-group-item d-flex gap-2 align-items-center py-3"><input class="form-check-input mt-0" type="checkbox" [checked]="!!item.is_completed" [disabled]="t.status !== 'in_progress' || busy()" (change)="tick(t, item.id, $any($event.target).checked)" /><span>{{ item.label }}@if (item.is_required) { <span class="text-danger">*</span> }</span></label>
          }</div>
        }
        @if (canManage && !['completed', 'cancelled'].includes(t.status)) {
          <label class="form-label" for="ta">Assign to</label>
          <select id="ta" class="form-select mb-3" [ngModel]="t.assigned_to ?? ''" (ngModelChange)="assign(t, $event)"><option value="">Unassigned</option>@for (u of staff(); track u.id) { <option [value]="u.id">{{ u.name }}</option> }</select>
        }
        @if (t.status === 'in_progress') { <input class="form-control" [(ngModel)]="blockReason" placeholder="What is blocking this task? (to mark blocked)" aria-label="Blocked reason" /> }
      } @else {
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="nt">Title</label><input id="nt" class="form-control" [(ngModel)]="draft.title" placeholder="Arrange 300 chairs" /></div>
          <div class="col-12"><label class="form-label" for="nd">Description</label><textarea id="nd" class="form-control" rows="2" [(ngModel)]="draft.description"></textarea></div>
          <div class="col-6"><label class="form-label" for="np">Priority</label><select id="np" class="form-select" [(ngModel)]="draft.priority">@for (p of ['low', 'normal', 'high', 'urgent']; track p) { <option [value]="p">{{ p }}</option> }</select></div>
          <div class="col-6"><label class="form-label" for="ndue">Due</label><input id="ndue" type="datetime-local" class="form-control" [(ngModel)]="draft.due_at" /></div>
          <div class="col-6"><label class="form-label" for="nteam">Team</label><select id="nteam" class="form-select" [(ngModel)]="draft.team_id"><option value="">No team</option>@for (tm of teams(); track tm.id) { <option [value]="tm.id">{{ tm.name }}</option> }</select></div>
          <div class="col-6"><label class="form-label" for="nas">Assign to</label><select id="nas" class="form-select" [(ngModel)]="draft.assigned_to"><option value="">Unassigned</option>@for (u of staff(); track u.id) { <option [value]="u.id">{{ u.name }}</option> }</select></div>
          <div class="col-12"><label class="form-label" for="ncl">Checklist (one step per line)</label><textarea id="ncl" class="form-control" rows="3" [(ngModel)]="draft.checklist"></textarea></div>
        </div>
      }
      <div drawer-footer class="d-flex flex-wrap gap-2">
        @if (task(); as t) {
          @if (['pending', 'assigned'].includes(t.status)) { <button class="btn btn-primary btn-lg" [disabled]="busy()" (click)="act(t, 'start')">Start</button> }
          @if (t.status === 'in_progress') { <button class="btn btn-outline-danger" [disabled]="busy() || blockReason.length < 2" (click)="act(t, 'block')">Blocked</button><button class="btn btn-success btn-lg" [disabled]="busy()" (click)="act(t, 'complete')">Complete</button> }
          @if (t.status === 'blocked') { <button class="btn btn-primary" [disabled]="busy()" (click)="act(t, 'resume')">Resume</button> }
          @if (canManage && !['completed', 'cancelled'].includes(t.status)) { <button class="btn btn-outline-secondary" [disabled]="busy()" (click)="act(t, 'cancel')">Cancel task</button> }
        } @else { <button class="btn btn-primary" [disabled]="busy() || !draft.title" (click)="create()">Create task</button> }
      </div>
    </app-drawer>

    <app-drawer [open]="teamOpen()" [title]="teamDraft.id ? 'Edit team' : 'New team'" width="480px" (closed)="teamOpen.set(false)">
      <label class="form-label" for="tn">Name</label><input id="tn" class="form-control mb-2" [(ngModel)]="teamDraft.name" placeholder="Facilities" />
      <label class="form-label" for="td">Description</label><input id="td" class="form-control mb-2" [(ngModel)]="teamDraft.description" />
      <label class="form-label" for="tc">Colour</label><input id="tc" type="color" class="form-control form-control-color mb-2" [(ngModel)]="teamDraft.color" />
      <label class="form-label" for="tm">Members</label><select id="tm" class="form-select" multiple size="6" [(ngModel)]="teamDraft.member_ids">@for (u of staff(); track u.id) { <option [value]="u.id">{{ u.name }}</option> }</select>
      <div drawer-footer><button class="btn btn-primary" [disabled]="busy() || !teamDraft.name" (click)="saveTeam()">Save team</button></div>
    </app-drawer>

    <app-drawer [open]="templateOpen()" [title]="tplDraft.id ? 'Edit template' : 'New template'" width="760px" (closed)="templateOpen.set(false)">
      <div class="row g-2 mb-3">
        <div class="col-md-6"><label class="form-label" for="tpn">Name</label><input id="tpn" class="form-control" [(ngModel)]="tplDraft.name" placeholder="Wedding setup" /></div>
        <div class="col-md-4"><label class="form-label" for="tpt">Generate automatically</label><select id="tpt" class="form-select" [(ngModel)]="tplDraft.trigger"><option value="manual">Manually</option><option value="booking_confirmed">When a booking is confirmed</option><option value="event_published">When an event is published</option></select></div>
        <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="tpa" [(ngModel)]="tplDraft.active" /><label class="form-check-label" for="tpa">Active</label></div></div>
      </div>
      @for (line of tplDraft.tasks; track $index; let i = $index) {
        <div class="border rounded p-2 mb-2">
          <div class="row g-2">
            <div class="col-md-5"><input class="form-control form-control-sm" placeholder="Task" [(ngModel)]="line.title" aria-label="Task title" /></div>
            <div class="col-md-3"><select class="form-select form-select-sm" [(ngModel)]="line.team_id" aria-label="Team"><option [ngValue]="null">No team</option>@for (tm of teams(); track tm.id) { <option [ngValue]="tm.id">{{ tm.name }}</option> }</select></div>
            <div class="col-md-2"><input type="number" class="form-control form-control-sm" [(ngModel)]="line.offset_hours" title="Hours relative to the start (negative = before)" aria-label="Offset hours" /></div>
            <div class="col-md-2 text-end"><button class="btn btn-sm btn-link text-danger" (click)="tplDraft.tasks.splice(i, 1)" aria-label="Remove">Remove</button></div>
            <div class="col-12"><input class="form-control form-control-sm" placeholder="Checklist steps, comma separated" [ngModel]="line.steps.join(', ')" (ngModelChange)="line.steps = splitSteps($event)" aria-label="Checklist steps" /></div>
          </div>
        </div>
      }
      <button class="btn btn-sm btn-outline-primary" (click)="tplDraft.tasks.push({ title: '', priority: 'normal', offset_hours: -24, steps: [], team_id: null })">Add task</button>
      <p class="small text-muted-2 mt-2">Offset is in hours relative to the booking/event start: −24 means the day before.</p>
      <div drawer-footer><button class="btn btn-primary" [disabled]="busy() || !tplDraft.name" (click)="saveTemplate()">Save template</button></div>
    </app-drawer>
  `,
})
export class OperationsPage {
  private readonly service = inject(OperationsService);
  private readonly usersService = inject(UsersService);
  private readonly toast = inject(ToastService);
  private readonly permissions = inject(PermissionService);
  protected readonly canManage = this.permissions.can('operations.task.manage');
  protected readonly canTeams = this.permissions.can('operations.team.manage');
  protected readonly tab = signal<Tab>('mine');
  protected readonly tasks = signal<OpsTask[]>([]);
  protected readonly teams = signal<Team[]>([]);
  protected readonly templates = signal<TaskTemplate[]>([]);
  protected readonly staff = signal<StaffUser[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly page = signal(1);
  protected readonly task = signal<OpsTask | null>(null);
  protected readonly taskOpen = signal(false);
  protected readonly teamOpen = signal(false);
  protected readonly templateOpen = signal(false);
  protected blockReason = '';
  protected draft = this.blankTask();
  protected teamDraft = { id: '', name: '', description: '', color: '#1f3a5f', member_ids: [] as string[] };
  protected tplDraft = { id: '', name: '', trigger: 'manual' as TaskTemplate['trigger'], active: true, tasks: [] as TemplateTask[] };

  constructor() {
    if (this.canManage || this.canTeams) {
      this.usersService.list({ per_page: 100, status: 'active' }).subscribe({ next: (r) => this.staff.set(r.items), error: () => undefined });
      this.service.teams().subscribe({ next: (t) => this.teams.set(t) });
    }
    this.load();
  }

  protected setTab(tab: Tab): void {
    this.tab.set(tab);
    this.page.set(1);
    if (tab === 'templates') this.service.templates().subscribe({ next: (t) => this.templates.set(t) });
    else if (tab === 'teams') this.service.teams().subscribe({ next: (t) => this.teams.set(t) });
    else this.load();
  }

  protected load(): void {
    this.loading.set(true);
    const filter = this.tab() === 'mine' ? { mine: 1, open: 1 } : this.tab() === 'open' ? { open: 1 } : {};
    this.service.tasks({ page: this.page(), per_page: 50, ...filter }).subscribe({
      next: (r) => { this.tasks.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected open(t: OpsTask): void { this.blockReason = ''; this.taskOpen.set(true); this.service.task(t.id).subscribe({ next: (full) => this.task.set(full), error: (err) => this.toast.error(errorMessage(err)) }); }
  protected newTask(): void { this.task.set(null); this.draft = this.blankTask(); this.taskOpen.set(true); }

  protected create(): void {
    const d = this.draft;
    const input = { title: d.title, description: d.description, priority: d.priority, due_at: d.due_at ? d.due_at.replace('T', ' ') : null, team_id: d.team_id || null, assigned_to: d.assigned_to || null, checklist: d.checklist.split('\n').map((s) => s.trim()).filter(Boolean) };
    this.run(this.service.create(input), 'Task created.', (t) => this.task.set(t as OpsTask));
  }

  protected act(t: OpsTask, action: 'start' | 'complete' | 'block' | 'resume' | 'cancel'): void {
    this.run(this.service.transition(t.id, action, action === 'block' ? this.blockReason : undefined), 'Task updated.', (r) => { this.task.set(r as OpsTask); this.blockReason = ''; });
  }

  protected tick(t: OpsTask, itemId: string, done: boolean): void { this.run(this.service.tick(t.id, itemId, done), done ? 'Step done.' : 'Step reopened.', (r) => this.task.set(r as OpsTask)); }
  protected assign(t: OpsTask, userId: string): void { this.run(this.service.assign(t.id, userId || null), 'Task assigned.', (r) => this.task.set(r as OpsTask)); }
  protected memberNames(t: Team): string { return t.members.map((m) => m.name).join(', '); }
  protected triggerLabel(trigger: string): string { return trigger === 'booking_confirmed' ? 'on booking confirmation' : trigger === 'event_published' ? 'on event publication' : 'manual'; }
  protected splitSteps(value: string): string[] { return value.split(',').map((s) => s.trim()).filter(Boolean); }

  protected editTeam(t?: Team): void {
    this.teamDraft = t ? { id: t.id, name: t.name, description: t.description ?? '', color: t.color ?? '#1f3a5f', member_ids: t.members.map((m) => m.id) } : { id: '', name: '', description: '', color: '#1f3a5f', member_ids: [] };
    this.teamOpen.set(true);
  }
  protected saveTeam(): void {
    const { id, ...input } = this.teamDraft;
    this.run(this.service.saveTeam(input, id || undefined), 'Team saved.', () => { this.teamOpen.set(false); this.service.teams().subscribe({ next: (t) => this.teams.set(t) }); });
  }

  protected editTemplate(t?: TaskTemplate): void {
    this.tplDraft = t ? { id: t.id, name: t.name, trigger: t.trigger, active: !!t.active, tasks: t.tasks.map((x) => ({ ...x, steps: [...(x.steps ?? [])] })) } : { id: '', name: '', trigger: 'booking_confirmed', active: true, tasks: [{ title: '', priority: 'normal', offset_hours: -24, steps: [], team_id: null }] };
    this.templateOpen.set(true);
  }
  protected saveTemplate(): void {
    const { id, ...input } = this.tplDraft;
    this.run(this.service.saveTemplate({ ...input, tasks: input.tasks.filter((x) => x.title.trim()) }, id || undefined), 'Template saved.', () => { this.templateOpen.set(false); this.service.templates().subscribe({ next: (t) => this.templates.set(t) }); });
  }

  private run<T>(request: Observable<T>, message: string, after: (r: T) => void): void {
    this.busy.set(true);
    request.subscribe({ next: (r) => { this.busy.set(false); this.toast.success(message); after(r); if (!['teams', 'templates'].includes(this.tab())) this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }

  private blankTask() { return { title: '', description: '', priority: 'normal', due_at: '', team_id: '', assigned_to: '', checklist: '' }; }
}
