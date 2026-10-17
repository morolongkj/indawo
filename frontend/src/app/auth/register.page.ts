import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../core/auth/auth.service';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-register-page',
  imports: [ReactiveFormsModule, RouterLink, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './auth-layout.scss',
  template: `
    <div class="auth">
      <aside class="auth-aside">
        <div class="brand"><span class="mark">I</span> Indawo</div>
        <div>
          <h2>Start your <span class="accent">free trial</span>.</h2>
          <ul class="list-unstyled mt-3 mb-0 d-grid gap-2">
            <li><i class="bi bi-check2 text-warning me-2"></i>No card required</li>
            <li><i class="bi bi-check2 text-warning me-2"></i>Turn on only the modules you need</li>
            <li><i class="bi bi-check2 text-warning me-2"></i>Your own public booking page</li>
          </ul>
        </div>
        <p class="small mb-0 opacity-75">© Indawo</p>
      </aside>

      <main class="auth-main">
        <div class="auth-card">
          <h1 class="h3 mb-1">Create your organisation</h1>
          <p class="text-muted-2 mb-4">It takes less than a minute.</p>

          @if (error()) {
            <div class="alert alert-danger py-2 small" role="alert">{{ error() }}</div>
          }

          <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
            <div class="mb-3">
              <label class="form-label" for="org">Organisation name</label>
              <input id="org" class="form-control" formControlName="organisation_name" placeholder="e.g. Maluti Mountain Lodge" />
              <app-field-error [control]="form.controls.organisation_name" label="Organisation name" />
            </div>
            <div class="mb-3">
              <label class="form-label" for="name">Your name</label>
              <input id="name" class="form-control" formControlName="name" autocomplete="name" />
              <app-field-error [control]="form.controls.name" label="Name" />
            </div>
            <div class="mb-3">
              <label class="form-label" for="email">Work email</label>
              <input id="email" type="email" class="form-control" formControlName="email" autocomplete="email" />
              <app-field-error [control]="form.controls.email" label="Email" />
            </div>
            <div class="mb-3">
              <label class="form-label" for="password">Password</label>
              <input id="password" type="password" class="form-control" formControlName="password" autocomplete="new-password" />
              <div class="form-text">At least 10 characters.</div>
              <app-field-error [control]="form.controls.password" label="Password" />
            </div>
            <button class="btn btn-primary w-100" type="submit" [disabled]="loading()">
              @if (loading()) {
                <span class="spinner-border spinner-border-sm me-2"></span>
              }
              Create organisation
            </button>
          </form>

          <p class="text-center small text-muted-2 mt-4 mb-0">Already have an account? <a routerLink="/login" class="fw-medium">Sign in</a></p>
        </div>
      </main>
    </div>
  `,
})
export class RegisterPage {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = this.fb.nonNullable.group({
    organisation_name: ['', [Validators.required, Validators.minLength(2)]],
    name: ['', [Validators.required, Validators.minLength(2)]],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(10)]],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    this.error.set(null);
    this.auth.register(this.form.getRawValue()).subscribe({
      next: () => void this.router.navigateByUrl('/dashboard'),
      error: (err) => {
        this.loading.set(false);
        applyServerErrors(this.form, err);
        this.error.set(errorMessage(err));
      },
    });
  }
}
