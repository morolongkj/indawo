import { ChangeDetectionStrategy, Component, computed, effect, inject, input, output, signal } from '@angular/core';
import { FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { toSignal } from '@angular/core/rxjs-interop';
import { Amenity, BOOKING_MODES, BookingMode, CustomField, DURATION_UNIT, OperatingHours, Resource, ResourceInput, ResourceType } from './resources.service';
import { BranchSummary } from '../core/models/session.models';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors } from '../shared/utils/form-errors';

const DAYS = [
  { key: 'mon', label: 'Monday' }, { key: 'tue', label: 'Tuesday' }, { key: 'wed', label: 'Wednesday' }, { key: 'thu', label: 'Thursday' },
  { key: 'fri', label: 'Friday' }, { key: 'sat', label: 'Saturday' }, { key: 'sun', label: 'Sunday' },
] as const;

type DayKey = (typeof DAYS)[number]['key'];

/**
 * Create / edit form for a resource. Custom fields are rendered from the
 * selected resource type's definitions.
 */
@Component({
  selector: 'app-resource-form',
  imports: [ReactiveFormsModule, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './resource-form.component.html',
})
export class ResourceFormComponent {
  readonly resource = input<Resource | null>(null);
  readonly types = input<ResourceType[]>([]);
  readonly amenities = input<Amenity[]>([]);
  readonly branches = input<BranchSummary[]>([]);
  readonly formId = input('resource-form');
  readonly readonly = input(false);
  readonly submitted = output<ResourceInput>();

  private readonly fb = inject(FormBuilder);
  protected readonly modes = BOOKING_MODES;
  protected readonly days = DAYS;

  protected readonly form = this.fb.group({
    name: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(150)]],
    code: ['', [Validators.required, Validators.maxLength(30), Validators.pattern(/^[A-Za-z0-9_-]+$/)]],
    resource_type_id: ['', Validators.required],
    branch_id: ['', Validators.required],
    booking_mode: ['hourly' as BookingMode, Validators.required],
    status: ['active'],
    description: [''],
    capacity: [null as number | null, Validators.min(0)],
    quantity: [1, [Validators.required, Validators.min(1)]],
    price: [0, [Validators.required, Validators.min(0)]],
    currency: [''],
    deposit: [0, Validators.min(0)],
    minimum_duration: [null as number | null, Validators.min(0)],
    maximum_duration: [null as number | null, Validators.min(0)],
    buffer_before: [0, [Validators.min(0), Validators.max(1440)]],
    buffer_after: [0, [Validators.min(0), Validators.max(1440)]],
    check_in_time: ['14:00'],
    check_out_time: ['10:00'],
    publicly_bookable: [false],
    requires_approval: [false],
    restrict_hours: [false],
  });

  protected attributes = new FormGroup<Record<string, FormControl>>({});
  protected readonly hours = signal<Record<DayKey, { open: boolean; from: string; to: string }>>(this.defaultHours());
  protected readonly selectedAmenities = signal<Set<string>>(new Set());

  private readonly typeId = toSignal(this.form.controls.resource_type_id.valueChanges, { initialValue: '' });
  protected readonly mode = toSignal(this.form.controls.booking_mode.valueChanges, { initialValue: 'hourly' as BookingMode });
  protected readonly restrictHours = toSignal(this.form.controls.restrict_hours.valueChanges, { initialValue: false });

  protected readonly selectedType = computed(() => this.types().find((t) => t.id === this.typeId()) ?? null);
  protected readonly customFields = computed<CustomField[]>(() => this.selectedType()?.custom_fields ?? []);
  protected readonly durationUnit = computed(() => DURATION_UNIT[this.mode() ?? 'hourly']);
  protected readonly timeBased = computed(() => ['hourly', 'flexible', 'quantity'].includes(this.mode() ?? 'hourly'));
  protected readonly priceUnit = computed(
    () => ({ hourly: 'per hour', flexible: 'per hour', daily: 'per day', multi_day: 'per day', nightly: 'per night', quantity: 'per unit per day' })[this.mode() ?? 'hourly'],
  );

  constructor() {
    // Populate when an existing resource is supplied.
    effect(() => {
      const r = this.resource();
      if (r) {
        this.form.reset({
          name: r.name, code: r.code, resource_type_id: r.resource_type_id, branch_id: r.branch_id, booking_mode: r.booking_mode,
          status: r.status, description: r.description ?? '', capacity: r.capacity, quantity: r.quantity, price: r.price,
          currency: r.currency ?? '', deposit: r.deposit, minimum_duration: r.minimum_duration, maximum_duration: r.maximum_duration,
          buffer_before: r.buffer_before, buffer_after: r.buffer_after, check_in_time: r.check_in_time ?? '14:00',
          check_out_time: r.check_out_time ?? '10:00', publicly_bookable: r.publicly_bookable, requires_approval: r.requires_approval,
          restrict_hours: !!r.operating_hours,
        });
        this.hours.set(this.fromOperatingHours(r.operating_hours));
        this.selectedAmenities.set(new Set(r.amenity_ids));
      } else if (this.branches().length && !this.form.controls.branch_id.value) {
        this.form.controls.branch_id.setValue(this.branches()[0].id);
      }
    });

    // Rebuild the custom field controls when the type changes.
    effect(() => {
      const fields = this.customFields();
      const existing = (this.resource()?.attributes ?? {}) as Record<string, unknown>;
      const group = new FormGroup<Record<string, FormControl>>({});
      for (const f of fields) {
        const value = existing[f.key] ?? (f.type === 'boolean' ? false : '');
        group.addControl(f.key, new FormControl(value, f.required && f.type !== 'boolean' ? Validators.required : []));
      }
      this.attributes = group;
      if (this.readonly()) {
        group.disable();
      }
    });

    // New resource: adopt the type's default booking mode.
    this.form.controls.resource_type_id.valueChanges.subscribe((id) => {
      const type = this.types().find((t) => t.id === id);
      if (type && !this.resource()) {
        this.form.controls.booking_mode.setValue(type.default_booking_mode);
      }
    });

    effect(() => (this.readonly() ? this.form.disable({ emitEvent: false }) : this.form.enable({ emitEvent: false })));
  }

  protected toggleAmenity(id: string, checked: boolean): void {
    this.selectedAmenities.update((s) => {
      const next = new Set(s);
      checked ? next.add(id) : next.delete(id);
      return next;
    });
  }

  protected setDay(key: DayKey, patch: Partial<{ open: boolean; from: string; to: string }>): void {
    this.hours.update((h) => ({ ...h, [key]: { ...h[key], ...patch } }));
  }

  /** Called by parents after a failed save. */
  applyErrors(error: unknown): void {
    applyServerErrors(this.form, error);
  }

  protected submit(): void {
    this.form.markAllAsTouched();
    this.attributes.markAllAsTouched();
    if (this.form.invalid || this.attributes.invalid) {
      return;
    }
    const v = this.form.getRawValue();
    const { restrict_hours, ...rest } = v;
    const input: ResourceInput = {
      ...rest,
      booking_mode: v.booking_mode ?? 'hourly',
      currency: v.currency || undefined,
      quantity: v.booking_mode === 'quantity' ? v.quantity ?? 1 : 1,
      check_in_time: v.booking_mode === 'nightly' ? v.check_in_time : null,
      check_out_time: v.booking_mode === 'nightly' ? v.check_out_time : null,
      operating_hours: restrict_hours ? this.toOperatingHours() : null,
      attributes: this.attributes.getRawValue(),
      amenity_ids: [...this.selectedAmenities()],
    } as ResourceInput;
    this.submitted.emit(input);
  }

  private defaultHours(): Record<DayKey, { open: boolean; from: string; to: string }> {
    return Object.fromEntries(DAYS.map((d) => [d.key, { open: true, from: '08:00', to: '22:00' }])) as Record<DayKey, { open: boolean; from: string; to: string }>;
  }

  private fromOperatingHours(hours: OperatingHours | null): Record<DayKey, { open: boolean; from: string; to: string }> {
    const base = this.defaultHours();
    if (!hours) return base;
    for (const d of DAYS) {
      if (d.key in hours) {
        const h = hours[d.key];
        base[d.key] = h ? { open: true, from: h.open, to: h.close } : { ...base[d.key], open: false };
      }
    }
    return base;
  }

  private toOperatingHours(): OperatingHours {
    const out: OperatingHours = {};
    for (const d of DAYS) {
      const h = this.hours()[d.key];
      out[d.key] = h.open ? { open: h.from, close: h.to } : null;
    }
    return out;
  }
}
