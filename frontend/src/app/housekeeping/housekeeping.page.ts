import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Observable, forkJoin, of, switchMap } from 'rxjs';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { DrawerComponent } from '../shared/components/drawer.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { errorMessage } from '../shared/utils/form-errors';
import {
  HousekeepingDashboard,
  HousekeepingRoom,
  HousekeepingService,
  HousekeepingStatus,
  HousekeepingTask,
  Issue,
  LostFound,
  Staff,
} from './housekeeping.service';

type Tab = 'today' | 'rooms' | 'tasks' | 'mine' | 'inspections' | 'records';

/** How each housekeeping status is shown everywhere on this page. */
export const ROOM_STATUS: Record<HousekeepingStatus, { label: string; icon: string; tone: string }> = {
  dirty: { label: 'Dirty', icon: 'bi-exclamation-circle', tone: 'danger' },
  cleaning: { label: 'Cleaning', icon: 'bi-stars', tone: 'info' },
  needs_inspection: { label: 'Needs inspection', icon: 'bi-clipboard-check', tone: 'warning' },
  clean: { label: 'Clean', icon: 'bi-check-circle', tone: 'success' },
  inspected: { label: 'Inspected', icon: 'bi-patch-check', tone: 'success' },
  out_of_service: { label: 'Out of service', icon: 'bi-tools', tone: 'muted' },
};
/** Status changes the API allows (mirrors RoomStatusService::TRANSITIONS). */
const ROOM_TRANSITIONS: Record<HousekeepingStatus, HousekeepingStatus[]> = {
  clean: ['inspected', 'dirty', 'cleaning', 'out_of_service'],
  dirty: ['cleaning', 'out_of_service'],
  cleaning: ['clean', 'needs_inspection', 'out_of_service'],
  needs_inspection: ['inspected', 'cleaning', 'out_of_service'],
  inspected: ['dirty', 'cleaning', 'out_of_service'],
  out_of_service: ['dirty', 'inspected'],
};
/** The obvious next step for a room, offered as a one-tap button. */
const NEXT_STEP: Partial<Record<HousekeepingStatus, { to: HousekeepingStatus; label: string; icon: string }>> = {
  dirty: { to: 'cleaning', label: 'Start cleaning', icon: 'bi-play-fill' },
  cleaning: { to: 'clean', label: 'Mark clean', icon: 'bi-check2' },
  needs_inspection: { to: 'inspected', label: 'Pass inspection', icon: 'bi-patch-check' },
  clean: { to: 'inspected', label: 'Mark inspected', icon: 'bi-patch-check' },
  out_of_service: { to: 'dirty', label: 'Back in service', icon: 'bi-arrow-counterclockwise' },
};
const STATUS_ORDER: HousekeepingStatus[] = ['dirty', 'cleaning', 'needs_inspection', 'clean', 'inspected', 'out_of_service'];
@Component({
  selector: 'app-housekeeping',
  imports: [
    DatePipe,
    ReactiveFormsModule,
    PageHeaderComponent,
    StatusBadgeComponent,
    DrawerComponent,
  ],
  templateUrl: './housekeeping.page.html',
  styleUrl: './housekeeping.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class HousekeepingPage {
  private readonly api = inject(HousekeepingService);
  private readonly toast = inject(ToastService);
  private readonly fb = inject(FormBuilder);
  private readonly permission = inject(PermissionService);
  protected readonly tab = signal<Tab>('today');
  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
  protected readonly dashboard = signal<HousekeepingDashboard | null>(null);
  protected readonly rooms = signal<HousekeepingRoom[]>([]);
  protected readonly tasks = signal<HousekeepingTask[]>([]);
  protected readonly myTasks = signal<HousekeepingTask[]>([]);
  protected readonly staff = signal<Staff[]>([]);
  protected readonly issues = signal<Issue[]>([]);
  protected readonly lostFound = signal<LostFound[]>([]);
  protected readonly issuePhoto = signal<File | null>(null);
  protected readonly selectedTask = signal<HousekeepingTask | null>(null);
  protected readonly drawer = signal(false);
  protected readonly editor = signal<'task' | 'issue' | 'lost' | null>(null);
  protected readonly roomFilter = signal('');
  protected readonly roomSearch = signal('');
  protected readonly floorFilter = signal('');
  protected readonly statusMeta = ROOM_STATUS;
  protected readonly statusOrder = STATUS_ORDER;
  protected readonly attentionStatuses: HousekeepingStatus[] = ['dirty', 'cleaning', 'needs_inspection', 'out_of_service'];
  protected readonly nextStep = NEXT_STEP;
  protected readonly updatingRoom = signal<string | null>(null);
  protected readonly canCreate = this.permission.can('housekeeping.tasks.create');
  protected readonly canAssign = this.permission.can('housekeeping.tasks.assign');
  protected readonly canInspect = this.permission.can('housekeeping.inspect');
  protected readonly canDashboard = this.permission.can('housekeeping.dashboard.view');
  protected readonly canTasks = this.permission.can('housekeeping.tasks.view');
  protected readonly canStaff = this.permission.can('housekeeping.staff.view');
  protected readonly canStart = this.permission.can('housekeeping.tasks.start');
  protected readonly canComplete = this.permission.can('housekeeping.tasks.complete');
  protected readonly canUpdateRoom = this.permission.can('housekeeping.room_status.update');
  /** Rooms matching the search and floor (before the status filter), for the status counts. */
  private readonly searchedRooms = computed(() => {
    const term = this.roomSearch().trim().toLowerCase();
    const floor = this.floorFilter();
    return this.rooms().filter((r) => (!floor || (r.floor || '') === floor)
      && (!term || `${r.room_number} ${r.room_type?.name ?? ''}`.toLowerCase().includes(term)));
  });
  protected readonly searchedCount = computed(() => this.searchedRooms().length);
  protected readonly filteredRooms = computed(() =>
    this.roomFilter() ? this.searchedRooms().filter((r) => r.housekeeping.status === this.roomFilter()) : this.searchedRooms(),
  );
  protected readonly statusCounts = computed(() => {
    const counts = Object.fromEntries(STATUS_ORDER.map((s) => [s, 0])) as Record<HousekeepingStatus, number>;
    for (const r of this.searchedRooms()) counts[r.housekeeping.status]++;
    return counts;
  });
  protected readonly floors = computed(() => [...new Set(this.rooms().map((r) => r.floor || ''))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true })));
  /** Board grouped by floor, so housekeepers can work a corridor at a time. */
  protected readonly roomsByFloor = computed(() => {
    const groups = new Map<string, HousekeepingRoom[]>();
    for (const r of this.filteredRooms()) groups.set(r.floor || '', [...(groups.get(r.floor || '') ?? []), r]);
    return [...groups.entries()].sort(([a], [b]) => a.localeCompare(b, undefined, { numeric: true })).map(([floor, rooms]) => ({ floor, rooms }));
  });
  /** Rooms with a guest arriving today that are not ready yet. */
  protected readonly arrivingRoomIds = computed(() => new Set((this.dashboard()?.urgent_turnarounds ?? []).map((u) => u.room.id)));
  protected readonly readiness = computed(() => {
    const d = this.dashboard();
    if (!d) return null;
    const total = STATUS_ORDER.reduce((n, s) => n + (d.rooms[s] ?? 0), 0);
    const ready = (d.rooms.clean ?? 0) + (d.rooms.inspected ?? 0);
    return {
      total, ready, percent: total ? Math.round((ready / total) * 100) : 0,
      segments: STATUS_ORDER.map((s) => ({ status: s, count: d.rooms[s] ?? 0, percent: total ? ((d.rooms[s] ?? 0) / total) * 100 : 0 })).filter((x) => x.count > 0),
    };
  });
  protected readonly inspectionTasks = computed(() =>
    this.tasks().filter((t) => t.status === 'completed'),
  );
  protected readonly taskForm = this.fb.nonNullable.group({
    room_id: ['', Validators.required],
    task_type: ['checkout_clean', Validators.required],
    priority: ['normal'],
    assigned_to: [''],
    notes: [''],
  });
  protected readonly issueForm = this.fb.nonNullable.group({
    room_id: ['', Validators.required],
    task_id: [''],
    category: ['maintenance'],
    severity: ['normal'],
    description: ['', Validators.required],
  });
  protected readonly lostForm = this.fb.nonNullable.group({
    room_id: ['', Validators.required],
    item_description: ['', Validators.required],
    notes: [''],
  });
  constructor() {
    this.tab.set(this.canDashboard ? 'today' : this.canTasks ? 'mine' : 'rooms');
    this.load();
  }
  protected load(): void {
    this.loading.set(true);
    forkJoin({
      dashboard: this.canDashboard ? this.api.dashboard() : of(null),
      rooms: this.api.rooms(),
      tasks: this.canTasks ? this.api.tasks({ per_page: 100 }) : of(null),
      mine: this.canTasks ? this.api.tasks({ per_page: 100, mine: true }) : of(null),
      staff: this.canStaff ? this.api.staff() : of([]),
      issues: this.api.issues(),
      lost: this.api.lostFound(),
    }).subscribe({
      next: (r) => {
        this.dashboard.set(r.dashboard);
        this.rooms.set(r.rooms);
        this.tasks.set(r.tasks?.items ?? []);
        this.myTasks.set(r.mine?.items ?? []);
        this.staff.set(r.staff);
        this.issues.set(r.issues);
        this.lostFound.set(r.lost);
        this.loading.set(false);
      },
      error: (e) => {
        this.loading.set(false);
        this.toast.error(errorMessage(e));
      },
    });
  }
  protected setTab(tab: Tab): void {
    this.tab.set(tab);
  }
  protected openTask(task: HousekeepingTask): void {
    this.api.task(task.id).subscribe({
      next: (t) => {
        this.selectedTask.set(t);
        this.editor.set(null);
        this.drawer.set(true);
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
  protected openCreate(kind: 'task' | 'issue' | 'lost'): void {
    this.selectedTask.set(null);
    this.editor.set(kind);
    const room = this.rooms()[0]?.id ?? '';
    this.taskForm.reset({
      room_id: room,
      task_type: 'checkout_clean',
      priority: 'normal',
      assigned_to: '',
      notes: '',
    });
    this.issueForm.reset({
      room_id: room,
      task_id: '',
      category: 'maintenance',
      severity: 'normal',
      description: '',
    });
    this.lostForm.reset({ room_id: room, item_description: '', notes: '' });
    this.issuePhoto.set(null);
    this.drawer.set(true);
  }
  protected save(): void {
    this.saving.set(true);
    const kind = this.editor();
    const request: Observable<unknown> =
      kind === 'task'
        ? this.api.createTask({
            ...this.taskForm.getRawValue(),
            assigned_to: this.taskForm.controls.assigned_to.value || undefined,
          })
        : kind === 'issue'
          ? this.api
              .createIssue({
                ...this.issueForm.getRawValue(),
                task_id: this.issueForm.controls.task_id.value || undefined,
              })
              .pipe(
                switchMap((issue) => {
                  const photo = this.issuePhoto();
                  return photo ? this.api.uploadIssuePhoto(issue.id, photo) : of(issue);
                }),
              )
          : this.api.createLostFound(this.lostForm.getRawValue());
    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.drawer.set(false);
        this.toast.success(
          kind === 'task'
            ? 'Task created.'
            : kind === 'issue'
              ? 'Issue reported.'
              : 'Lost item recorded.',
        );
        this.load();
      },
      error: (e) => {
        this.saving.set(false);
        this.toast.error(errorMessage(e));
      },
    });
  }
  protected assign(task: HousekeepingTask, userId: string): void {
    if (!userId) return;
    this.api.assign(task.id, userId).subscribe({
      next: (t) => {
        this.selectedTask.set(t);
        this.toast.success('Task assigned.');
        this.load();
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
  protected action(task: HousekeepingTask, action: 'start' | 'complete' | 'inspect'): void {
    this.saving.set(true);
    this.api.action(task.id, action).subscribe({
      next: (t) => {
        this.saving.set(false);
        this.selectedTask.set(t);
        this.toast.success(
          action === 'start'
            ? 'Cleaning started.'
            : action === 'complete'
              ? 'Cleaning completed.'
              : 'Room is ready.',
        );
        this.load();
      },
      error: (e) => {
        this.saving.set(false);
        this.toast.error(errorMessage(e));
      },
    });
  }
  protected reject(task: HousekeepingTask): void {
    const reason = globalThis.prompt?.('Why was the cleaning rejected?')?.trim();
    if (!reason) return;
    this.api.action(task.id, 'reject', { reason }).subscribe({
      next: (t) => {
        this.selectedTask.set(t);
        this.toast.success('Task returned for correction.');
        this.load();
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
  protected toggleItem(task: HousekeepingTask, itemId: string, completed: boolean): void {
    this.api.checklist(task.id, itemId, completed).subscribe({
      next: (items) => this.selectedTask.update((t) => (t ? { ...t, checklist: items } : t)),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
  protected updateRoom(room: HousekeepingRoom, status: HousekeepingStatus): void {
    if (!status || status === room.housekeeping.status) return;
    this.updatingRoom.set(room.id);
    this.api.updateRoom(room.id, status).subscribe({
      next: () => {
        this.updatingRoom.set(null);
        this.toast.success(`Room ${room.room_number} is now ${ROOM_STATUS[status].label.toLowerCase()}.`);
        this.load();
      },
      error: (e) => { this.updatingRoom.set(null); this.toast.error(errorMessage(e)); },
    });
  }
  /** Other status changes the API allows for this room (the next step is offered as a button). */
  protected otherMoves(room: HousekeepingRoom): HousekeepingStatus[] {
    const next = NEXT_STEP[room.housekeeping.status]?.to;
    return ROOM_TRANSITIONS[room.housekeeping.status].filter((s) => s !== next);
  }
  /** Today cards jump to the board, filtered. */
  protected openBoard(status: HousekeepingStatus | ''): void {
    this.roomFilter.set(status);
    this.setTab('rooms');
  }
  protected workloadPercent(row: { assigned: number; completed: number }): number {
    return row.assigned ? Math.round((row.completed / row.assigned) * 100) : 0;
  }
  /** "12 min ago", "3 h ago", "2 days ago". */
  protected ago(value: string | null): string {
    if (!value) return '';
    const minutes = Math.max(0, Math.round((Date.now() - new Date(value.replace(' ', 'T')).getTime()) / 60000));
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 1440) return `${Math.round(minutes / 60)} h ago`;
    const days = Math.round(minutes / 1440);
    return `${days} day${days === 1 ? '' : 's'} ago`;
  }
  protected roomName(id: string): string {
    return this.rooms().find((r) => r.id === id)?.room_number ?? 'Room';
  }
  protected selectIssuePhoto(event: Event): void {
    this.issuePhoto.set((event.target as HTMLInputElement).files?.[0] ?? null);
  }
}
