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
  protected readonly canCreate = this.permission.can('housekeeping.tasks.create');
  protected readonly canAssign = this.permission.can('housekeeping.tasks.assign');
  protected readonly canInspect = this.permission.can('housekeeping.inspect');
  protected readonly canDashboard = this.permission.can('housekeeping.dashboard.view');
  protected readonly canTasks = this.permission.can('housekeeping.tasks.view');
  protected readonly canStaff = this.permission.can('housekeeping.staff.view');
  protected readonly canStart = this.permission.can('housekeeping.tasks.start');
  protected readonly canComplete = this.permission.can('housekeeping.tasks.complete');
  protected readonly canUpdateRoom = this.permission.can('housekeeping.room_status.update');
  protected readonly filteredRooms = computed(() =>
    this.roomFilter()
      ? this.rooms().filter((r) => r.housekeeping.status === this.roomFilter())
      : this.rooms(),
  );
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
    this.api.updateRoom(room.id, status).subscribe({
      next: () => {
        this.toast.success('Room status updated.');
        this.load();
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
  protected roomName(id: string): string {
    return this.rooms().find((r) => r.id === id)?.room_number ?? 'Room';
  }
  protected selectIssuePhoto(event: Event): void {
    this.issuePhoto.set((event.target as HTMLInputElement).files?.[0] ?? null);
  }
}
