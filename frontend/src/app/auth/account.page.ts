import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../core/services/api.service';
import { SessionService } from '../core/auth/session.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-account-page',
  imports: [ReactiveFormsModule, PageHeaderComponent, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="My account" subtitle="Your profile and password." />
    <div class="row g-4">
      <div class="col-lg-5">
        <div class="card">
          <div class="card-header">Profile</div>
          <div class="card-body">
            <dl class="row mb-0 small">
              <dt class="col-4 text-muted-2 fw-normal">Name</dt><dd class="col-8">{{ session.user()?.name }}</dd>
              <dt class="col-4 text-muted-2 fw-normal">Email</dt><dd class="col-8">{{ session.user()?.email }}</dd>
              <dt class="col-4 text-muted-2 fw-normal">Organisation</dt><dd class="col-8 mb-0">{{ session.organisation()?.name }}</dd>
            </dl>
          </div>
        </div>
      </div>
      <div class="col-lg-7">
        <div class="card">
          <div class="card-header">Change password</div>
          <form class="card-body" [formGroup]="form" (ngSubmit)="submit()" novalidate>
            <div class="mb-3">
              <label class="form-label" for="cur">Current password</label>
              <input id="cur" type="password" class="form-control" formControlName="current_password" autocomplete="current-password" />
              <app-field-error [control]="form.controls.current_password" label="Current password" />
            </div>
            <div class="mb-3">
              <label class="form-label" for="new">New password</label>
              <input id="new" type="password" class="form-control" formControlName="new_password" autocomplete="new-password" />
              <div class="form-text">At least 10 characters. You will be signed out on other devices.</div>
              <app-field-error [control]="form.controls.new_password" label="New password" />
            </div>
            <button class="btn btn-primary" [disabled]="saving()">Update password</button>
          </form>
        </div>
      </div>
    </div>
  `,
})
export class AccountPage {
  protected readonly session = inject(SessionService);
  private readonly api = inject(ApiService);
  private readonly toast = inject(ToastService);
  private readonly fb = inject(FormBuilder);

  protected readonly saving = signal(false);
  protected readonly form = this.fb.nonNullable.group({
    current_password: ['', Validators.required],
    new_password: ['', [Validators.required, Validators.minLength(10)]],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    this.api.post('auth/change-password', this.form.getRawValue()).subscribe({
      next: () => {
        this.saving.set(false);
        this.form.reset();
        this.toast.success('Password updated.');
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }
}
