import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ToastService } from '../core/services/toast.service';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';
import { SettingsService } from './settings.service';
import { SessionService } from '../core/auth/session.service';

@Component({ selector: 'app-marketplace-settings', imports: [ReactiveFormsModule, FieldErrorComponent], changeDetection: ChangeDetectionStrategy.OnPush, template: `
  <form class="card" [formGroup]="form" (ngSubmit)="save()" novalidate>
    <div class="card-header">Marketplace listing</div><div class="card-body"><div class="alert alert-light border"><i class="bi bi-info-circle me-1"></i>Your public booking page can remain accessible without appearing in marketplace search. Marketplace participation is always opt-in.</div>
      <div class="form-check form-switch mb-3"><input id="market-on" class="form-check-input" type="checkbox" formControlName="marketplace_enabled" /><label for="market-on" class="form-check-label fw-medium">Show this organisation in marketplace discovery</label><div class="form-text">Only active, publicly bookable resources are listed.</div></div>
      <div class="form-check form-switch mb-4"><input id="profile-on" class="form-check-input" type="checkbox" formControlName="public_profile_enabled" /><label for="profile-on" class="form-check-label fw-medium">Keep the public organisation profile available</label></div>
      <div class="form-check form-switch mb-4"><input id="review-mod" class="form-check-input" type="checkbox" formControlName="review_moderation" /><label for="review-mod" class="form-check-label fw-medium">Approve customer reviews before they are published</label><div class="form-text">Only customers with a completed booking can leave a review. When this is off, reviews appear straight away and you can still hide them.</div></div>
      <div class="row g-3"><div class="col-12"><label class="form-label" for="market-headline">Marketplace headline</label><input id="market-headline" class="form-control" formControlName="headline" maxlength="191" placeholder="A short reason to choose your property or venue" /><app-field-error [control]="form.controls.headline" label="Headline" /></div><div class="col-12"><label class="form-label" for="market-description">Description</label><textarea id="market-description" class="form-control" rows="4" formControlName="description" maxlength="2000"></textarea></div><div class="col-12"><label class="form-label" for="market-types">Business types</label><input id="market-types" class="form-control" formControlName="business_types" placeholder="Accommodation, Conference, Events" /><div class="form-text">Separate labels with commas.</div></div></div>
    </div><div class="card-footer bg-white d-flex align-items-center">@if (profileUrl()) { <a [href]="profileUrl()!" target="_blank" rel="noopener">Preview public page <i class="bi bi-box-arrow-up-right"></i></a> }<button class="btn btn-primary ms-auto" [disabled]="saving()">@if (saving()) { <span class="spinner-border spinner-border-sm me-1"></span> }Save listing</button></div>
  </form>
` })
export class MarketplaceSettingsPage {
  private readonly settings = inject(SettingsService); private readonly toast = inject(ToastService); private readonly fb = inject(FormBuilder);
  private readonly session = inject(SessionService);
  protected readonly saving = signal(false); protected readonly profileUrl = signal<string | null>(null);
  protected readonly form = this.fb.nonNullable.group({ marketplace_enabled: [false], public_profile_enabled: [true], review_moderation: [false], headline: ['', Validators.maxLength(191)], description: ['', Validators.maxLength(2000)], business_types: [''] });
  constructor() { const slug = this.session.organisation()?.slug; this.profileUrl.set(slug ? `/${slug}` : null); this.settings.marketplaceProfile().subscribe({ next: (p) => { this.form.reset({ marketplace_enabled:p.marketplace_enabled, public_profile_enabled:p.public_profile_enabled, review_moderation:!!p.review_moderation, headline:p.headline ?? '', description:p.description ?? '', business_types:p.business_types.join(', ') }); }, error: (e) => this.toast.error(errorMessage(e)) }); }
  protected save(): void { if(this.form.invalid){this.form.markAllAsTouched();return;} this.saving.set(true); const v=this.form.getRawValue(); this.settings.updateMarketplaceProfile({...v,business_types:v.business_types.split(',').map(x=>x.trim()).filter(Boolean)}).subscribe({next:()=>{this.saving.set(false);this.toast.success('Marketplace listing saved.');},error:e=>{this.saving.set(false);applyServerErrors(this.form,e);this.toast.error(errorMessage(e));}}); }
}
