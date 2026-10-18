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
        <a routerLink="/" class="brand" aria-label="Indawo home"><span class="mark"><i class="bi bi-geo-alt-fill"></i></span>indawo</a>
        <div class="aside-copy">
          <span class="kicker">FOR HOSPITALITY TEAMS</span>
          <h2>Venues, stays and events, <span class="accent">run from one place.</span></h2>
          <ul class="aside-points">
            <li><i class="bi bi-calendar2-check"></i><span><strong>Bookings without double-booking</strong>Live availability across rooms, halls and grounds.</span></li>
            <li><i class="bi bi-stars"></i><span><strong>Every team on the same page</strong>Front desk, housekeeping, kitchen and finance.</span></li>
            <li><i class="bi bi-shield-check"></i><span><strong>Your data, kept private</strong>Each organisation is fully separate and audited.</span></li>
          </ul>
        </div>
        <p class="aside-foot">© {{ year }} Indawo · <a routerLink="/how-it-works" [queryParams]="{ for: 'businesses' }">How it works</a></p>
      </aside>

      <main class="auth-main">
        <div class="auth-top">
          <a routerLink="/" class="brand brand-dark d-lg-none" aria-label="Indawo home"><span class="mark"><i class="bi bi-geo-alt-fill"></i></span>indawo</a>
          <a routerLink="/" class="back-link"><i class="bi bi-arrow-left"></i>Back to Indawo</a>
        </div>

        <div class="auth-card">
          <h1>Welcome back</h1>
          <p class="lead-text">Sign in to manage your organisation.</p>

          @if (error()) {
            <div class="auth-alert" role="alert"><i class="bi bi-exclamation-circle"></i><span>{{ error() }}</span></div>
          }

          <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
            <div class="field">
              <label class="form-label" for="email">Email</label>
              <div class="input-icon">
                <i class="bi bi-envelope" aria-hidden="true"></i>
                <input id="email" type="email" class="form-control" formControlName="email" autocomplete="username" placeholder="you@yourlodge.co.ls" />
              </div>
              <app-field-error [control]="form.controls.email" label="Email" />
            </div>
            <div class="field">
              <label class="form-label" for="password">Password</label>
              <div class="input-icon">
                <i class="bi bi-lock" aria-hidden="true"></i>
                <input id="password" [type]="showPassword() ? 'text' : 'password'" class="form-control has-toggle" formControlName="password" autocomplete="current-password"
                  (keyup)="checkCaps($event)" (keydown)="checkCaps($event)" (blur)="capsLock.set(false)" />
                <button type="button" class="toggle" (click)="showPassword.set(!showPassword())" [attr.aria-label]="showPassword() ? 'Hide password' : 'Show password'" [attr.aria-pressed]="showPassword()">
                  <i class="bi" [class.bi-eye]="!showPassword()" [class.bi-eye-slash]="showPassword()"></i>
                </button>
              </div>
              @if (capsLock()) { <div class="caps-warning"><i class="bi bi-capslock-fill"></i>Caps Lock is on</div> }
              <app-field-error [control]="form.controls.password" label="Password" />
            </div>

            @if (showOrganisation()) {
              <div class="field">
                <label class="form-label" for="organisation">Organisation web address</label>
                <div class="input-group">
                  <span class="input-group-text">indawo/</span>
                  <input id="organisation" class="form-control" formControlName="organisation" placeholder="your-organisation" />
                </div>
                <div class="form-text">Your email is used by more than one organisation. Enter the one you want to open.</div>
              </div>
            }

            <div class="form-row-links">
              @if (!showOrganisation()) {
                <button type="button" class="link-btn" (click)="showOrganisation.set(true)">Sign in to a specific organisation</button>
              }
              <button type="button" class="link-btn ms-auto" (click)="forgotHelp.set(!forgotHelp())" [attr.aria-expanded]="forgotHelp()">Forgot password?</button>
            </div>
            @if (forgotHelp()) {
              <div class="help-box"><i class="bi bi-info-circle"></i><span>Ask your organisation's administrator to reset your password under <strong>Users</strong>. Administrators who are locked out can contact Indawo support.</span></div>
            }

            <button class="btn btn-primary btn-submit" type="submit" [disabled]="loading()">
              @if (loading()) { <span class="spinner-border spinner-border-sm me-2"></span>Signing in… } @else { Sign in <i class="bi bi-arrow-right ms-1"></i> }
            </button>
          </form>

          <div class="divider"><span>New to Indawo?</span></div>
          <a routerLink="/register" class="btn btn-outline-secondary w-100 btn-secondary-action"><i class="bi bi-rocket-takeoff me-2"></i>Start a free trial</a>

          <p class="auth-footnote">Booked with a lodge or venue? Use the link in your confirmation email to open your customer portal.<br />Platform team? <a routerLink="/platform/login">Sign in here</a>.</p>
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
  protected readonly showPassword = signal(false);
  protected readonly capsLock = signal(false);
  protected readonly forgotHelp = signal(false);
  protected readonly year = new Date().getFullYear();

  protected checkCaps(event: KeyboardEvent): void {
    this.capsLock.set(typeof event.getModifierState === 'function' && event.getModifierState('CapsLock'));
  }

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
