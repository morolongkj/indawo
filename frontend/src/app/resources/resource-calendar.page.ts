import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { SessionService } from '../core/auth/session.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { errorMessage } from '../shared/utils/form-errors';
import { CalendarEvent, CalendarFeed, Resource, ResourceType, ResourcesService } from './resources.service';
import { CalendarView, Placement, parseLocal, place, rangeTitle, shiftAnchor, viewRange, ymd } from './calendar/calendar-layout';

@Component({
  selector: 'app-resource-calendar-page',
  imports: [PageHeaderComponent, EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './resource-calendar.page.html',
  styleUrl: './resource-calendar.page.scss',
})
export class ResourceCalendarPage {
  private readonly service = inject(ResourcesService);
  private readonly toast = inject(ToastService);
  private readonly session = inject(SessionService);
  private readonly endpoint = inject(ActivatedRoute).snapshot.data['endpoint'] as string | undefined;

  protected readonly view = signal<CalendarView>('week');
  protected readonly anchor = signal(new Date());
  protected readonly feed = signal<CalendarFeed | null>(null);
  protected readonly types = signal<ResourceType[]>([]);
  protected readonly loading = signal(true);
  protected readonly branchId = signal('');
  protected readonly typeId = signal('');
  protected readonly branches = () => this.session.tenant()?.branches ?? [];
  protected readonly range = computed(() => viewRange(this.view(), this.anchor()));
  protected readonly title = computed(() => rangeTitle(this.view(), this.range()));

  constructor() {
    this.service.types().subscribe({ next: (types) => this.types.set(types), error: (err) => this.toast.error(errorMessage(err)) });
    this.load();
  }

  protected setView(view: CalendarView): void { this.view.set(view); this.load(); }
  protected move(direction: -1 | 1): void { this.anchor.set(shiftAnchor(this.view(), this.anchor(), direction)); this.load(); }
  protected today(): void { this.anchor.set(new Date()); this.load(); }
  protected filter(branchId: string, typeId: string): void { this.branchId.set(branchId); this.typeId.set(typeId); this.load(); }

  protected events(resourceId: string): CalendarEvent[] { return this.feed()?.events.filter((event) => event.resource_id === resourceId) ?? []; }
  protected placement(event: CalendarEvent): Placement | null {
    const p = place(parseLocal(event.start), parseLocal(event.end), this.range());
    return p ? { ...p, lane: 0 } : null;
  }
  protected eventTitle(event: CalendarEvent): string { return `${event.label} · ${event.start.replace('T', ' ')} – ${event.end.replace('T', ' ')}`; }
  protected rowHeight(resource: Pick<Resource, 'id'>): number { return Math.max(42, 8 + this.events(resource.id).length * 24); }

  private load(): void {
    this.loading.set(true);
    const range = this.range();
    this.service.calendar({ from: ymd(range.start), to: ymd(range.end), branch_id: this.branchId(), resource_type_id: this.typeId() }, this.endpoint).subscribe({
      next: (feed) => { this.feed.set(feed); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }
}
