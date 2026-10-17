import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../core/auth/auth.service';
import { ApiError } from '../core/models/api.models';
import { FieldErrorComponent } from '../shared/components/field-error.component';

@Component({
  selector: 'app-login-page',
  imports: [ReactiveFormsModule, RouterLink, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styleUrl: './auth-layout.scss',
  template: `
    <div class="auth">
      <aside class="auth-aside">
        <div class="brand"><span class="mark">I</span> Indawo</div>
        <div>
          <h2>Venues, stays and events — <span class="accent">run from one place.</span></h2>
          <p class="mt-3 mb-0" style="max-width: 24rem">
            Bookings, accommodation, events, catering and operations for hospitality teams of every size.
          </p>
        </div>
        <p class="small mb-0 opacity-75">© Indawo</p>
      </aside>

      <main class="auth-main">
        <div class="auth-card">
          <h1 class="h3 mb-1">Sign in</h1>
          <p class="text-muted-2 mb-4">Welcome back. Sign in to your organisation.</p>

          @if (error()) {
            <div class="alert alert-danger py-2 small" role="alert">{{ error() }}</div>
          }

          <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
            <div class="mb-3">
              <label class="form-label" for="email">Email</label>
              <input id="email" type="email" class="form-control" formControlName="email" autocomplete="username" />
              <app-field-error [control]="form.controls.email" label="Email" />
            </div>
            <div class="mb-3">
              <label class="form-label" for="password">Password</label>
              <input id="password" type="password" class="form-control" formControlName="password" autocomplete="current-password" />
              <app-field-error [control]="form.controls.password" label="Password" />
            </div>
            @if (showOrganisation()) {
              <div class="mb-3">
                <label class="form-label" for="organisation">Organisation URL name</label>
                <div class="input-group">
                  <span class="input-group-text">indawo.com/</span>
                  <input id="organisation" class="form-control" formControlName="organisation" placeholder="your-organisation" />
                </div>
                <div class="form-text">Your email is used by more than one organisation.</div>
              </div>
            } @else {
              <button type="button" class="btn btn-link btn-sm px-0 mb-2" (click)="showOrganisation.set(true)">Sign in to a specific organisation</button>
            }
            <button class="btn btn-primary w-100" type="submit" [disabled]="loading()">
              @if (loading()) {
                <span class="spinner-border spinner-border-sm me-2"></span>
              }
              Sign in
            </button>
          </form>

          <p class="text-center small text-muted-2 mt-4 mb-0">
            New to Indawo? <a routerLink="/register" class="fw-medium">Start a free trial</a>
          </p>
        </div>
      </main>
    </div>
  `,
})
export class LoginPage {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly showOrganisation = signal(false);

  protected readonly form = this.fb.nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
    organisation: [''],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    this.error.set(null);
    const { email, password, organisation } = this.form.getRawValue();

    this.auth.login({ email, password, organisation: organisation || undefined }).subscribe({
      next: () => {
        const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl') || '/dashboard';
        void this.router.navigateByUrl(returnUrl);
      },
      error: (err: ApiError) => {
        this.loading.set(false);
        if (err.code === 'ORGANISATION_REQUIRED') {
          this.showOrganisation.set(true);
        }
        this.error.set(err.message);
      },
    });
  }
}
