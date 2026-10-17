import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../core/auth/auth.service';
import { errorMessage } from '../shared/utils/form-errors';
import { FieldErrorComponent } from '../shared/components/field-error.component';

@Component({
  selector: 'app-platform-login',
  imports: [ReactiveFormsModule, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="min-vh-100 d-flex align-items-center justify-content-center p-3" style="background: #0f1f33">
      <form class="card shadow border-0 w-100" style="max-width: 380px" [formGroup]="form" (ngSubmit)="submit()" novalidate>
        <div class="card-body p-4">
          <div class="d-flex align-items-center gap-2 mb-3">
            <span class="badge bg-warning text-dark">ADMIN</span>
            <span class="fw-semibold">Indawo platform</span>
          </div>
          <h1 class="h4 mb-4">Super admin sign in</h1>
          @if (error()) { <div class="alert alert-danger py-2 small">{{ error() }}</div> }
          <div class="mb-3">
            <label class="form-label" for="pe">Email</label>
            <input id="pe" type="email" class="form-control" formControlName="email" autocomplete="username" />
            <app-field-error [control]="form.controls.email" label="Email" />
          </div>
          <div class="mb-4">
            <label class="form-label" for="pp">Password</label>
            <input id="pp" type="password" class="form-control" formControlName="password" autocomplete="current-password" />
            <app-field-error [control]="form.controls.password" label="Password" />
          </div>
          <button class="btn btn-primary w-100" [disabled]="loading()">Sign in</button>
        </div>
      </form>
    </div>
  `,
})
export class PlatformLoginPage {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    const { email, password } = this.form.getRawValue();
    this.auth.platformLogin(email, password).subscribe({
      next: () => void this.router.navigateByUrl('/platform'),
      error: (err) => {
        this.loading.set(false);
        this.error.set(errorMessage(err));
      },
    });
  }
}
