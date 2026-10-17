import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { SettingsService } from './settings.service';
import { AuthService } from '../core/auth/auth.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-general-settings',
  imports: [ReactiveFormsModule, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <form class="card" [formGroup]="form" (ngSubmit)="save()" novalidate>
      <div class="card-header">Organisation profile</div>
      <div class="card-body">
        @if (loading()) {
          <span class="skeleton mb-3"></span><span class="skeleton mb-3"></span
          ><span class="skeleton"></span>
        } @else {
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="o-name">Display name</label>
              <input id="o-name" class="form-control" formControlName="name" />
              <app-field-error [control]="form.controls.name" label="Name" />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="o-legal">Legal name</label>
              <input id="o-legal" class="form-control" formControlName="legal_name" />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="o-email">Email</label>
              <input id="o-email" type="email" class="form-control" formControlName="email" />
              <app-field-error [control]="form.controls.email" label="Email" />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="o-phone">Phone</label>
              <input id="o-phone" class="form-control" formControlName="phone" />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="o-web">Website</label>
              <input
                id="o-web"
                class="form-control"
                formControlName="website"
                placeholder="https://"
              />
              <app-field-error [control]="form.controls.website" label="Website" />
            </div>
            <div class="col-md-3">
              <label class="form-label" for="o-tax">Tax number</label>
              <input id="o-tax" class="form-control" formControlName="tax_number" />
            </div>
            <div class="col-md-3">
              <label class="form-label" for="o-reg">Registration no.</label>
              <input id="o-reg" class="form-control" formControlName="registration_number" />
            </div>
            <div class="col-md-3">
              <label class="form-label" for="o-country">Country</label>
              <input
                id="o-country"
                class="form-control text-uppercase"
                maxlength="2"
                formControlName="country"
              />
            </div>
            <div class="col-md-3">
              <label class="form-label" for="o-cur">Currency</label>
              <select id="o-cur" class="form-select" formControlName="currency">
                @for (currency of currencies; track currency) {
                  <option [value]="currency">{{ currency }}</option>
                }
              </select>
              <div class="form-text">Default currency for new resources and transactions.</div>
              <app-field-error [control]="form.controls.currency" label="Currency" />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="o-tz">Timezone</label>
              <select id="o-tz" class="form-select" formControlName="timezone">
                @for (tz of timezones; track tz) {
                  <option [value]="tz">{{ tz }}</option>
                }
              </select>
            </div>
            <div class="col-12"><div class="small-caps mt-2">Address</div></div>
            <ng-container formGroupName="address">
              <div class="col-md-6">
                <label class="form-label" for="a1">Street</label
                ><input id="a1" class="form-control" formControlName="line1" />
              </div>
              <div class="col-md-3">
                <label class="form-label" for="a2">City</label
                ><input id="a2" class="form-control" formControlName="city" />
              </div>
              <div class="col-md-3">
                <label class="form-label" for="a3">Postal code</label
                ><input id="a3" class="form-control" formControlName="postal_code" />
              </div>
            </ng-container>
          </div>
        }
      </div>
      @if (canEdit) {
        <div class="card-footer bg-white text-end">
          <button class="btn btn-primary" [disabled]="saving() || loading()">Save changes</button>
        </div>
      }
    </form>
  `,
})
export class GeneralSettingsPage {
  private readonly settings = inject(SettingsService);
  private readonly auth = inject(AuthService);
  private readonly toast = inject(ToastService);
  private readonly fb = inject(FormBuilder);
  protected readonly canEdit = inject(PermissionService).can('organisation.update');

  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
  protected readonly timezones = Intl.supportedValuesOf?.('timeZone') ?? ['Africa/Maseru'];
  protected readonly currencies = Intl.supportedValuesOf?.('currency') ?? [
    'LSL',
    'ZAR',
    'USD',
    'EUR',
    'GBP',
  ];

  protected readonly form = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    legal_name: [''],
    email: ['', Validators.email],
    phone: [''],
    website: ['', Validators.pattern(/^https?:\/\/.+/)],
    tax_number: [''],
    registration_number: [''],
    country: [''],
    currency: ['', [Validators.required, Validators.pattern(/^[A-Z]{3}$/)]],
    timezone: ['Africa/Maseru'],
    address: this.fb.nonNullable.group({ line1: [''], city: [''], postal_code: [''] }),
  });

  constructor() {
    this.settings.organisation().subscribe((org) => {
      this.form.patchValue({
        name: org.name,
        legal_name: org.legal_name ?? '',
        email: org.email ?? '',
        phone: org.phone ?? '',
        website: org.website ?? '',
        tax_number: org.tax_number ?? '',
        registration_number: org.registration_number ?? '',
        country: org.country ?? '',
        currency: org.currency,
        timezone: org.timezone,
        address: {
          line1: org.address?.line1 ?? '',
          city: org.address?.city ?? '',
          postal_code: org.address?.postal_code ?? '',
        },
      });
      if (!this.canEdit) {
        this.form.disable();
      }
      this.loading.set(false);
    });
  }

  protected save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    const value = this.form.getRawValue();
    this.settings
      .updateOrganisation({
        ...value,
        country: value.country.toUpperCase(),
        currency: value.currency.toUpperCase(),
      })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.toast.success('Organisation updated.');
          this.auth.loadTenantSession().subscribe();
        },
        error: (err) => {
          this.saving.set(false);
          applyServerErrors(this.form, err);
          this.toast.error(errorMessage(err));
        },
      });
  }
}
