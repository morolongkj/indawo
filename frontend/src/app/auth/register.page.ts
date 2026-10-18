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
        <a routerLink="/" class="brand" aria-label="Indawo home"><span class="mark"><i class="bi bi-geo-alt-fill"></i></span>indawo</a>
        <div class="aside-copy">
          <span class="kicker">LIST YOUR BUSINESS</span>
          <h2>Start your <span class="accent">free trial</span>.</h2>
          <ul class="aside-points">
            <li><i class="bi bi-credit-card-2-front"></i><span><strong>No card required</strong>Try everything before you decide.</span></li>
            <li><i class="bi bi-grid-1x2"></i><span><strong>Only the modules you need</strong>Rooms, venues, events, catering and more.</span></li>
            <li><i class="bi bi-globe2"></i><span><strong>Your own booking page</strong>Branded, and listed on the marketplace if you like.</span></li>
          </ul>
        </div>
        <p class="aside-foot">© Indawo · <a routerLink="/how-it-works" [queryParams]="{ for: 'businesses' }">How it works</a></p>
      </aside>

      <main class="auth-main">
        <div class="auth-top">
          <a routerLink="/" class="brand brand-dark d-lg-none" aria-label="Indawo home"><span class="mark"><i class="bi bi-geo-alt-fill"></i></span>indawo</a>
          <a routerLink="/" class="back-link"><i class="bi bi-arrow-left"></i>Back to Indawo</a>
        </div>
        <div class="auth-card">
          <h1>Create your organisation</h1>
          <p class="lead-text">It takes less than a minute.</p>

          @if (error()) {
            <div class="auth-alert" role="alert"><i class="bi bi-exclamation-circle"></i><span>{{ error() }}</span></div>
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
