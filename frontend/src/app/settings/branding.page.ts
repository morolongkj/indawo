import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { SettingsService } from './settings.service';
import { AuthService } from '../core/auth/auth.service';
import { ToastService } from '../core/services/toast.service';
import { Organisation } from '../core/models/session.models';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

const HEX = /^#[0-9a-fA-F]{6}$/;

@Component({
  selector: 'app-branding-settings',
  imports: [ReactiveFormsModule, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="card mb-4">
      <div class="card-header">Logo</div>
      <div class="card-body d-flex align-items-center gap-3 flex-wrap">
        <div class="logo-preview">
          @if (org()?.logo_url) {
            <img [src]="org()!.logo_url" alt="Organisation logo" />
          } @else {
            <i class="bi bi-image text-muted-2 fs-4"></i>
          }
        </div>
        <div>
          <label class="btn btn-outline-primary btn-sm mb-1">
            @if (uploading()) { <span class="spinner-border spinner-border-sm me-1"></span> }
            Upload logo
            <input type="file" accept="image/png,image/jpeg,image/webp" hidden (change)="upload($event)" />
          </label>
          <div class="form-text mt-0">PNG, JPG or WEBP, up to 2 MB. Square images work best.</div>
        </div>
      </div>
    </div>

    <div class="card mb-4">
      <div class="card-header">Public page header image</div>
      <div class="card-body">
        <div class="hero-preview" [style.background-image]="heroBackground()">
          <div><div class="small text-uppercase opacity-75">Preview</div><div class="fw-semibold fs-4">{{ org()?.name }}</div><div class="small opacity-75">{{ form.controls.tagline.value || 'Your tagline' }}</div></div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
          <label class="btn btn-outline-primary btn-sm mb-0">
            @if (heroUploading()) { <span class="spinner-border spinner-border-sm me-1"></span> }
            {{ org()?.hero_image_url ? 'Replace image' : 'Upload image' }}
            <input type="file" accept="image/png,image/jpeg,image/webp" hidden (change)="uploadHero($event)" />
          </label>
          @if (hasUploadedHero()) { <button type="button" class="btn btn-link btn-sm text-danger" [disabled]="heroUploading()" (click)="removeHero()">Remove</button> }
          <span class="form-text m-0">Landscape PNG, JPG or WEBP, at least 1000px wide (1920 × 800 is ideal), up to 4 MB. Text sits on the left, so keep the subject to the right.</span>
        </div>
      </div>
    </div>

    <form class="card" [formGroup]="form" (ngSubmit)="save()" novalidate>
      <div class="card-header">Public page branding</div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-sm-6">
            <label class="form-label" for="c1">Primary colour</label>
            <div class="input-group">
              <input type="color" class="form-control form-control-color" [value]="form.controls.primary_color.value" (input)="form.controls.primary_color.setValue($any($event.target).value)" aria-label="Pick primary colour" />
              <input id="c1" class="form-control" formControlName="primary_color" />
            </div>
            <app-field-error [control]="form.controls.primary_color" label="Colour" />
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="c2">Secondary colour</label>
            <div class="input-group">
              <input type="color" class="form-control form-control-color" [value]="form.controls.secondary_color.value" (input)="form.controls.secondary_color.setValue($any($event.target).value)" aria-label="Pick secondary colour" />
              <input id="c2" class="form-control" formControlName="secondary_color" />
            </div>
            <app-field-error [control]="form.controls.secondary_color" label="Colour" />
          </div>
          <div class="col-12">
            <label class="form-label" for="tag">Tagline</label>
            <input id="tag" class="form-control" formControlName="tagline" maxlength="150" />
          </div>
          <div class="col-12">
            <label class="form-label" for="about">About</label>
            <textarea id="about" class="form-control" rows="4" formControlName="about"></textarea>
          </div>
          <div class="col-12">
            <label class="form-label" for="banner">Header image URL <span class="text-muted-2">(optional, used when no image is uploaded)</span></label>
            <input id="banner" class="form-control" formControlName="banner_url" placeholder="https://" />
            <app-field-error [control]="form.controls.banner_url" label="Banner URL" />
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="ce">Public contact email</label>
            <input id="ce" type="email" class="form-control" formControlName="contact_email" />
          </div>
          <div class="col-sm-6">
            <label class="form-label" for="cp">Public contact phone</label>
            <input id="cp" class="form-control" formControlName="contact_phone" />
          </div>
        </div>

        <div class="preview mt-4" [style.--p]="form.controls.primary_color.value" [style.--s]="form.controls.secondary_color.value">
          <div class="small-caps mb-2">Preview</div>
          <div class="preview-banner">
            <div class="fw-semibold fs-5">{{ org()?.name }}</div>
            <div class="small opacity-75">{{ form.controls.tagline.value || 'Your tagline' }}</div>
            <span class="preview-cta">Book now</span>
          </div>
        </div>
      </div>
      <div class="card-footer bg-white d-flex align-items-center">
        @if (org()) {
          <span class="small text-muted-2">Public page: <code>/{{ org()!.slug }}</code></span>
        }
        <button class="btn btn-primary ms-auto" [disabled]="saving()">Save branding</button>
      </div>
    </form>
  `,
  styles: `
    .hero-preview { aspect-ratio: 16 / 5; min-height: 140px; border-radius: 0.5rem; background-size: cover; background-position: center; color: #fff; display: flex; align-items: center; padding: 1.25rem 1.5rem; }
    .logo-preview { width: 4rem; height: 4rem; border: 1px dashed var(--in-border); border-radius: 0.5rem; display: grid; place-items: center; overflow: hidden; background: #fff; }
    .logo-preview img { max-width: 100%; max-height: 100%; object-fit: contain; }
    .preview-banner { background: var(--p); color: #fff; border-radius: 0.5rem; padding: 1.25rem; position: relative; }
    .preview-cta { position: absolute; right: 1.25rem; top: 50%; transform: translateY(-50%); background: var(--s); color: #1b2a3d; padding: 0.375rem 0.875rem; border-radius: 0.375rem; font-weight: 600; font-size: 0.8125rem; }
  `,
})
export class BrandingSettingsPage {
  private readonly settings = inject(SettingsService);
  private readonly auth = inject(AuthService);
  private readonly toast = inject(ToastService);
  private readonly fb = inject(FormBuilder);

  protected readonly org = signal<Organisation | null>(null);
  protected readonly saving = signal(false);
  protected readonly uploading = signal(false);
  protected readonly heroUploading = signal(false);
  /** Same dark overlay the public page uses, so the preview shows real text contrast. */
  protected readonly heroBackground = () =>
    `linear-gradient(90deg, rgba(10,24,21,.88) 0%, rgba(10,24,21,.62) 52%, rgba(10,24,21,.2) 100%), url("${this.org()?.hero_image_url || '/assets/marketplace/indawo-hero.jpg'}")`;
  protected readonly hasUploadedHero = () => !!this.org()?.branding?.['hero_image_path'];

  protected readonly form = this.fb.nonNullable.group({
    primary_color: ['#1f3a5f', Validators.pattern(HEX)],
    secondary_color: ['#c8a96a', Validators.pattern(HEX)],
    tagline: [''],
    about: [''],
    banner_url: ['', Validators.pattern(/^https:\/\/.+/)],
    contact_email: ['', Validators.email],
    contact_phone: [''],
  });

  constructor() {
    this.settings.organisation().subscribe((org) => this.setOrg(org));
  }

  private setOrg(org: Organisation): void {
    this.org.set(org);
    const b = org.branding ?? {};
    this.form.reset({
      primary_color: b.primary_color ?? '#1f3a5f',
      secondary_color: b.secondary_color ?? '#c8a96a',
      tagline: b.tagline ?? '',
      about: b.about ?? '',
      banner_url: b.banner_url ?? '',
      contact_email: b.contact_email ?? '',
      contact_phone: b.contact_phone ?? '',
    });
  }

  protected save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    this.settings.updateBranding(this.form.getRawValue()).subscribe({
      next: (org) => {
        this.saving.set(false);
        this.setOrg(org);
        this.toast.success('Branding saved.');
      },
      error: (err) => {
        this.saving.set(false);
        applyServerErrors(this.form, err);
        this.toast.error(errorMessage(err));
      },
    });
  }

  protected uploadHero(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    if (file.size > 4 * 1024 * 1024) { this.toast.error('The header image must be smaller than 4 MB.'); return; }
    this.heroUploading.set(true);
    this.settings.uploadHero(file).subscribe({
      next: (org) => { this.heroUploading.set(false); this.setOrg(org); this.toast.success('Header image updated.'); },
      error: (err) => { this.heroUploading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected removeHero(): void {
    this.heroUploading.set(true);
    this.settings.removeHero().subscribe({
      next: (org) => { this.heroUploading.set(false); this.setOrg(org); this.toast.success('Header image removed.'); },
      error: (err) => { this.heroUploading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected upload(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) {
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      this.toast.error('Logo must be smaller than 2 MB.');
      return;
    }
    this.uploading.set(true);
    this.settings.uploadLogo(file).subscribe({
      next: (org) => {
        this.uploading.set(false);
        this.org.set(org);
        this.toast.success('Logo uploaded.');
        this.auth.loadTenantSession().subscribe();
      },
      error: (err) => {
        this.uploading.set(false);
        this.toast.error(errorMessage(err));
      },
    });
  }
}
