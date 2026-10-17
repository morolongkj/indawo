import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { BookingSettings, SettingsService } from './settings.service';
import { ToastService } from '../core/services/toast.service';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-booking-settings',
  imports: [ReactiveFormsModule, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <form class="card" [formGroup]="form" (ngSubmit)="save()" novalidate>
      <div class="card-header">Public booking policy</div>
      <div class="card-body">
        <p class="text-muted-2">Choose what happens after a customer submits an available selection on your public page.</p>
        <div class="row g-3">
          <div class="col-lg-7">
            <label class="form-label" for="policy">Request handling</label>
            <select id="policy" class="form-select" formControlName="public_policy">
              <option value="instant_confirmation">Confirm instantly</option>
              <option value="manual_approval">Wait for manual approval</option>
              <option value="quotation_required">Prepare a quotation</option>
              <option value="deposit_required">Request the configured deposit</option>
              <option value="full_payment_required">Request full payment</option>
            </select>
            <div class="form-text">A resource marked “requires approval” always waits for approval, even with instant confirmation.</div>
          </div>
          <div class="col-lg-5">
            <label class="form-label" for="hold">Reservation hold (minutes)</label>
            <input id="hold" class="form-control" type="number" min="5" max="1440" formControlName="default_hold_minutes" />
            <app-field-error [control]="form.controls.default_hold_minutes" label="Hold duration" />
            <div class="form-text">Pending, quotation, and payment requests release inventory after this period.</div>
          </div>
          <div class="col-lg-7">
            <label class="form-label" for="cancel">Customer self-cancellation</label>
            <select id="cancel" class="form-select" formControlName="customer_cancellation">
              <option value="before_confirmation">Allowed until the booking is confirmed (and nothing has been paid)</option>
              <option value="never">Never — customers must contact us</option>
            </select>
          </div>
        </div>
        @if (form.controls.public_policy.value === 'deposit_required' || form.controls.public_policy.value === 'full_payment_required') {
          <div class="alert alert-info mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>Requests enter “awaiting payment”. With Finance enabled, an invoice is created and the booking confirms automatically once the deposit (or full amount) is paid — see Finance &amp; deposits.</div>
        }
      </div>
      <div class="card-footer bg-white text-end"><button class="btn btn-primary" [disabled]="saving()">@if (saving()) { <span class="spinner-border spinner-border-sm me-1"></span> }Save policy</button></div>
    </form>
  `,
})
export class BookingSettingsPage {
  private readonly settings = inject(SettingsService);
  private readonly toast = inject(ToastService);
  private readonly fb = inject(FormBuilder);
  protected readonly saving = signal(false);
  protected readonly form = this.fb.nonNullable.group({
    public_policy: ['manual_approval' as BookingSettings['public_policy'], Validators.required],
    default_hold_minutes: [60, [Validators.required, Validators.min(5), Validators.max(1440)]],
    customer_cancellation: ['before_confirmation' as NonNullable<BookingSettings['customer_cancellation']>],
  });

  constructor() {
    this.settings.bookingSettings().subscribe({
      next: (value) => this.form.reset(value),
      error: (error) => this.toast.error(errorMessage(error)),
    });
  }

  protected save(): void {
    if (this.form.invalid) { this.form.markAllAsTouched(); return; }
    this.saving.set(true);
    this.settings.updateBookingSettings(this.form.getRawValue()).subscribe({
      next: (value) => { this.form.reset(value); this.saving.set(false); this.toast.success('Booking policy saved.'); },
      error: (error) => { this.saving.set(false); applyServerErrors(this.form, error); this.toast.error(errorMessage(error)); },
    });
  }
}
