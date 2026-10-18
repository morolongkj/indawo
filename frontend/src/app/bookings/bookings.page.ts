import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Subject, debounceTime, distinctUntilChanged, forkJoin } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { SessionService } from '../core/auth/session.service';
import { Pagination } from '../core/models/api.models';
import { FeatureService } from '../core/services/feature.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { Customer, CustomersService } from '../customers/customers.service';
import { Resource, ResourcesService } from '../resources/resources.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { RecordDocumentsComponent } from '../documents/record-documents.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';
import { Booking, BookingInput, BookingItemInput, BookingsService, RecurrenceInput, SeriesInput, SeriesPreview } from './bookings.service';

@Component({
  selector: 'app-bookings-page',
  imports: [DecimalPipe, ReactiveFormsModule, PageHeaderComponent, PaginationComponent, StatusBadgeComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent, FieldErrorComponent, RecordDocumentsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './bookings.page.html',
})
export class BookingsPage {
  private readonly service = inject(BookingsService); private readonly customersService = inject(CustomersService); private readonly resourcesService = inject(ResourcesService); private readonly session = inject(SessionService); private readonly toast = inject(ToastService); private readonly confirmDialog = inject(ConfirmService); private readonly permission = inject(PermissionService); private readonly features = inject(FeatureService); private readonly fb = inject(FormBuilder);
  protected readonly canCreate = this.permission.can('booking.create'); protected readonly canUpdate = this.permission.can('booking.update'); protected readonly canApprove = this.permission.can('booking.approve'); protected readonly canCancel = this.permission.can('booking.cancel'); protected readonly canCheckin = this.permission.can('booking.checkin');
  protected readonly bookings = signal<Booking[]>([]); protected readonly customers = signal<Customer[]>([]); protected readonly resources = signal<Resource[]>([]); protected readonly pagination = signal<Pagination | null>(null); protected readonly loading = signal(true); protected readonly detailLoading = signal(false); protected readonly saving = signal(false); protected readonly busy = signal(false); protected readonly page = signal(1); protected readonly search = signal(''); protected readonly statusFilter = signal(''); protected readonly drawerOpen = signal(false); protected readonly editing = signal<Booking | null>(null); protected readonly items = signal<BookingItemInput[]>([]);
  protected readonly branches = () => this.session.tenant()?.branches ?? [];
  protected readonly canRepeat = this.features.isEnabled('recurring_bookings');
  protected readonly weekdays = [{ value: 1, label: 'Mon' }, { value: 2, label: 'Tue' }, { value: 3, label: 'Wed' }, { value: 4, label: 'Thu' }, { value: 5, label: 'Fri' }, { value: 6, label: 'Sat' }, { value: 7, label: 'Sun' }];
  protected readonly repeat = signal(false); protected readonly preview = signal<SeriesPreview | null>(null); protected readonly previewing = signal(false); protected readonly byWeekday = signal<number[]>([]);
  protected readonly repeatForm = this.fb.nonNullable.group({ frequency: ['weekly' as RecurrenceInput['frequency']], interval: [1, [Validators.required, Validators.min(1)]], ends: ['count' as 'count' | 'until'], count: [6, [Validators.min(1), Validators.max(104)]], until: [''], skip_unavailable: [false], submit: [true] });
  private readonly searchInput = new Subject<string>();
  protected readonly form = this.fb.nonNullable.group({ branch_id: ['', Validators.required], customer_id: ['', Validators.required], title: ['', [Validators.required, Validators.minLength(2)]], source: ['internal'], attendee_count: [null as number | null], notes: [''], internal_notes: [''] });
  protected readonly itemForm = this.fb.nonNullable.group({ resource_id: ['', Validators.required], start: ['', Validators.required], end: ['', Validators.required], quantity: [1, [Validators.required, Validators.min(1)]], description: [''], notes: [''] });
  protected readonly selectedResource = computed(() => this.resources().find((resource) => resource.id === this.itemForm.controls.resource_id.value) ?? null);
  protected readonly editable = computed(() => !this.editing() || ['draft', 'pending'].includes(this.editing()!.status));

  constructor() {
    this.searchInput.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed()).subscribe((term) => { this.search.set(term); this.page.set(1); this.load(); });
    forkJoin({ customers: this.customersService.list({ per_page: 100, status: 'active' }), resources: this.resourcesService.list({ per_page: 100, status: 'active' }) }).subscribe({ next: ({ customers, resources }) => { this.customers.set(customers.items); this.resources.set(resources.items); }, error: (err) => this.toast.error(errorMessage(err)) });
    this.load();
  }

  protected onSearch(value: string): void { this.searchInput.next(value); }
  protected filter(status: string): void { this.statusFilter.set(status); this.page.set(1); this.load(); }
  protected goToPage(page: number): void { this.page.set(page); this.load(); }
  private load(): void { this.loading.set(true); this.service.list({ page: this.page(), per_page: 25, search: this.search(), status: this.statusFilter() }).subscribe({ next: (result) => { this.bookings.set(result.items); this.pagination.set(result.pagination); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } }); }

  protected openCreate(): void { this.editing.set(null); this.items.set([]); this.form.reset({ branch_id: this.branches()[0]?.id ?? '', customer_id: '', title: '', source: 'internal', attendee_count: null, notes: '', internal_notes: '' }); this.resetItem(); this.resetRepeat(); this.form.enable(); this.drawerOpen.set(true); }
  protected open(booking: Booking): void { this.drawerOpen.set(true); this.detailLoading.set(true); this.service.get(booking.id).subscribe({ next: (detail) => { this.editing.set(detail); this.populate(detail); this.detailLoading.set(false); }, error: (err) => { this.detailLoading.set(false); this.drawerOpen.set(false); this.toast.error(errorMessage(err)); } }); }
  private populate(booking: Booking): void { this.form.reset({ branch_id: booking.branch_id, customer_id: booking.customer_id, title: booking.title, source: booking.source, attendee_count: booking.attendee_count, notes: booking.notes ?? '', internal_notes: booking.internal_notes ?? '' }); this.items.set((booking.items ?? []).map((item) => ({ resource_id: item.resource_id, start: item.booking_mode === 'nightly' ? item.check_in_date! : this.localInput(item.start_datetime), end: item.booking_mode === 'nightly' ? item.check_out_date! : this.localInput(item.end_datetime), quantity: item.quantity, description: item.description, notes: '' }))); this.editable() ? this.form.enable() : this.form.disable(); this.resetItem(); }
  protected addItem(): void { if (this.itemForm.invalid) { this.itemForm.markAllAsTouched(); return; } const item = this.itemForm.getRawValue(); if (item.end <= item.start) { this.itemForm.controls.end.setErrors({ server: 'End must be after start.' }); return; } this.items.update((items) => [...items, item]); this.resetItem(); }
  protected removeItem(index: number): void { this.items.update((items) => items.filter((_, i) => i !== index)); }
  protected resourceName(id: string): string { return this.resources().find((resource) => resource.id === id)?.name ?? 'Resource'; }
  protected itemMode(id: string): string { return this.resources().find((resource) => resource.id === id)?.booking_mode ?? ''; }
  protected inputType(): 'date' | 'datetime-local' { return this.selectedResource()?.booking_mode === 'nightly' ? 'date' : 'datetime-local'; }

  protected toggleWeekday(day: number): void { this.byWeekday.update((days) => days.includes(day) ? days.filter((d) => d !== day) : [...days, day].sort()); this.preview.set(null); }
  protected recurrence(): RecurrenceInput { const value = this.repeatForm.getRawValue(); return { frequency: value.frequency, interval: value.interval, ...(value.frequency === 'weekly' && this.byWeekday().length ? { by_weekday: this.byWeekday() } : {}), ...(value.ends === 'count' ? { count: value.count } : { until: value.until }) }; }
  private seriesInput(): SeriesInput { const value = this.repeatForm.getRawValue(); return { ...this.form.getRawValue(), attendee_count: this.form.controls.attendee_count.value, items: this.items(), recurrence: this.recurrence(), skip_unavailable: value.skip_unavailable, submit: value.submit }; }
  protected checkSeries(): void { if (!this.items().length) { this.toast.error('Add at least one booking item.'); return; } this.previewing.set(true); this.service.previewSeries(this.seriesInput()).subscribe({ next: (preview) => { this.previewing.set(false); this.preview.set(preview); }, error: (err) => { this.previewing.set(false); this.toast.error(errorMessage(err)); } }); }
  private saveSeries(): void { this.saving.set(true); this.service.createSeries(this.seriesInput()).subscribe({ next: (series) => { this.saving.set(false); this.drawerOpen.set(false); this.toast.success(`Series created with ${series.booking_count} booking(s).`); this.load(); }, error: (err) => { this.saving.set(false); applyServerErrors(this.form, err); this.toast.error(errorMessage(err)); } }); }
  protected async cancelSeriesFrom(): Promise<void> { const booking = this.editing(); if (!booking?.series_id || !await this.confirmDialog.ask({ title: 'Cancel this and later occurrences?', message: 'Every open booking in this series from this date onward will be cancelled. Earlier occurrences are kept.', confirmLabel: 'Cancel occurrences', danger: true })) return; this.busy.set(true); this.service.cancelSeries(booking.series_id, 'Series cancelled by staff', booking.starts_at.slice(0, 10)).subscribe({ next: (series) => { this.busy.set(false); this.toast.success(`${series.cancelled_count} occurrence(s) cancelled.`); this.open(booking); this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } }); }
  private resetRepeat(): void { this.repeat.set(false); this.preview.set(null); this.byWeekday.set([]); this.repeatForm.reset({ frequency: 'weekly', interval: 1, ends: 'count', count: 6, until: '', skip_unavailable: false, submit: true }); }

  protected save(): void { if (!this.editing() && this.repeat()) { if (this.form.invalid || !this.items().length || this.repeatForm.invalid) { this.form.markAllAsTouched(); if (!this.items().length) this.toast.error('Add at least one booking item.'); return; } this.saveSeries(); return; } if (this.form.invalid || !this.items().length) { this.form.markAllAsTouched(); if (!this.items().length) this.toast.error('Add at least one booking item.'); return; } const input: BookingInput = { ...this.form.getRawValue(), attendee_count: this.form.controls.attendee_count.value, items: this.items() }; const current = this.editing(); this.saving.set(true); (current ? this.service.update(current.id, input) : this.service.create(input)).subscribe({ next: (booking) => { this.saving.set(false); this.editing.set(booking); this.populate(booking); this.toast.success(current ? 'Booking updated.' : 'Booking draft created.'); this.load(); }, error: (err) => { this.saving.set(false); applyServerErrors(this.form, err); this.toast.error(errorMessage(err)); } }); }
  protected submit(): void { const booking = this.editing(); if (!booking) return; this.run(this.service.submit(booking.id), 'Booking submitted.'); }
  protected confirmBooking(): void { const booking = this.editing(); if (!booking) return; this.run(this.service.confirm(booking.id), 'Booking confirmed.'); }
  protected transition(action: 'check-in' | 'start' | 'complete' | 'no-show'): void { const booking = this.editing(); if (!booking) return; this.run(this.service.transition(booking.id, action), 'Booking status updated.'); }
  protected async cancelBooking(): Promise<void> { const booking = this.editing(); if (!booking || !await this.confirmDialog.ask({ title: 'Cancel booking?', message: 'The reserved resources will become available to other customers.', confirmLabel: 'Cancel booking', danger: true })) return; this.run(this.service.cancel(booking.id, 'Cancelled by staff'), 'Booking cancelled.'); }
  private run(request: import('rxjs').Observable<Booking>, message: string): void { this.busy.set(true); request.subscribe({ next: (booking) => { this.busy.set(false); this.editing.set(booking); this.populate(booking); this.toast.success(message); this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } }); }
  private resetItem(): void { const tomorrow = new Date(Date.now() + 86400000); const date = this.ymd(tomorrow); this.itemForm.reset({ resource_id: '', start: `${date}T09:00`, end: `${date}T10:00`, quantity: 1, description: '', notes: '' }); }
  private ymd(date: Date): string { return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`; }
  private localInput(value: string): string { return value.replace(' ', 'T').slice(0, 16); }
}
