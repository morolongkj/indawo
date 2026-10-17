import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { PlatformService } from './platform.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-platform-settings',
  imports: [ReactiveFormsModule, PageHeaderComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Platform settings" />
    <form class="card" style="max-width: 640px" [formGroup]="form" (ngSubmit)="save()">
      <div class="card-body row g-3">
        <div class="col-sm-6"><label class="form-label" for="s1">Platform name</label><input id="s1" class="form-control" formControlName="platform_name" /></div>
        <div class="col-sm-6"><label class="form-label" for="s2">Support email</label><input id="s2" type="email" class="form-control" formControlName="support_email" /></div>
        <div class="col-sm-6"><label class="form-label" for="s3">Default plan code (signup)</label><input id="s3" class="form-control" formControlName="default_plan_code" /></div>
        <div class="col-sm-3"><label class="form-label" for="s4">Default trial days</label><input id="s4" type="number" min="0" class="form-control" formControlName="default_trial_days" /></div>
        <div class="col-sm-3"><label class="form-label" for="s5">Past-due grace days</label><input id="s5" type="number" min="0" class="form-control" formControlName="past_due_grace_days" /></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="s6" formControlName="signup_enabled" /><label class="form-check-label" for="s6">Allow self-service signup</label></div></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="s7" formControlName="suspended_public_profile" /><label class="form-check-label" for="s7">Keep suspended organisations' public pages visible (bookings stay blocked)</label></div></div>
      </div>
      <div class="card-header border-top">Marketplace commission</div>
      <div class="card-body row g-3" formGroupName="commission_rates">
        <p class="small text-muted-2 mb-0">Percentage of the booking value charged per booking source. Internal bookings are never charged.</p>
        <div class="col-sm-4"><label class="form-label" for="c1">Indawo marketplace %</label><input id="c1" type="number" min="0" max="50" step="0.1" class="form-control" formControlName="marketplace" /></div>
        <div class="col-sm-4"><label class="form-label" for="c2">Organisation's own page %</label><input id="c2" type="number" min="0" max="50" step="0.1" class="form-control" formControlName="public_booking_page" /></div>
        <div class="col-sm-4"><label class="form-label" for="c3">API bookings %</label><input id="c3" type="number" min="0" max="50" step="0.1" class="form-control" formControlName="api" /></div>
      </div>
      <div class="card-body row g-3 pt-0"><div class="col-sm-4"><label class="form-label" for="c4">Fixed fee per marketplace booking</label><input id="c4" type="number" min="0" step="0.01" class="form-control" formControlName="commission_platform_fee" /></div></div>
      <div class="card-footer bg-white text-end"><button class="btn btn-primary" [disabled]="saving()">Save</button></div>
    </form>
  `,
})
export class PlatformSettingsPage {
  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  protected readonly saving = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    platform_name: [''],
    support_email: ['', Validators.email],
    default_plan_code: [''],
    default_trial_days: [14],
    past_due_grace_days: [7],
    signup_enabled: [true],
    suspended_public_profile: [false],
    commission_platform_fee: [0],
    commission_rates: inject(FormBuilder).nonNullable.group({ marketplace: [5], public_booking_page: [0], api: [0] }),
  });

  constructor() {
    this.platform.settings().subscribe((s) => this.form.patchValue(s));
  }

  protected save(): void {
    this.saving.set(true);
    this.platform.saveSettings(this.form.getRawValue()).subscribe({
      next: () => { this.saving.set(false); this.toast.success('Settings saved.'); },
      error: (e) => { this.saving.set(false); this.toast.error(errorMessage(e)); },
    });
  }
}
