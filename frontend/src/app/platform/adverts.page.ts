import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { forkJoin } from 'rxjs';
import { PlatformAdvert, PlatformService, PlatformTenantRow } from './platform.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';

@Component({
  selector: 'app-platform-adverts',
  imports: [DatePipe, ReactiveFormsModule, PageHeaderComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styles: `
    .advert-thumb { width: 132px; height: 74px; object-fit: cover; border-radius: .6rem; background: var(--bs-tertiary-bg); }
    .advert-preview { width: 100%; aspect-ratio: 16 / 5; object-fit: cover; border-radius: .75rem; background: var(--bs-tertiary-bg); }
  `,
  template: `
    <app-page-header title="Marketplace adverts" subtitle="Schedule tasteful promotions across public discovery pages.">
      <button class="btn btn-primary btn-icon" (click)="openCreate()"><i class="bi bi-plus-lg"></i> New advert</button>
    </app-page-header>

    <div class="card overflow-hidden">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>Creative</th><th>Advert</th><th>Placement</th><th>Schedule</th><th>Status</th><th class="text-end">Priority</th></tr></thead>
          <tbody>
            @for (advert of adverts(); track advert.id) {
              <tr role="button" tabindex="0" (click)="openEdit(advert)" (keydown.enter)="openEdit(advert)">
                <td><img class="advert-thumb" [src]="advert.image_url" [alt]="advert.title" /></td>
                <td><div class="fw-semibold">{{ advert.title }}</div><div class="small text-muted-2">{{ advert.advertiser_name }}</div></td>
                <td><code class="small">{{ advert.placement }}</code><div class="small text-muted-2">{{ advert.advert_type }}</div></td>
                <td class="small"><div>{{ advert.start_at ? (advert.start_at | date:'mediumDate') : 'Immediately' }}</div><div class="text-muted-2">to {{ advert.end_at ? (advert.end_at | date:'mediumDate') : 'No end date' }}</div></td>
                <td><span class="badge badge-soft" [class.bg-success]="advert.status === 'active'" [class.bg-secondary]="advert.status !== 'active'">{{ advert.status }}</span></td>
                <td class="text-end">{{ advert.priority }}</td>
              </tr>
            } @empty {
              <tr><td colspan="6" class="text-center py-5 text-muted-2">No adverts yet. Create the first marketplace campaign.</td></tr>
            }
          </tbody>
        </table>
      </div>
    </div>

    <app-drawer [open]="drawerOpen()" [title]="editing() ? 'Edit advert' : 'New advert'" width="680px" (closed)="drawerOpen.set(false)">
      <form id="advert-form" [formGroup]="form" (ngSubmit)="save()" novalidate>
        @if (previewUrl()) { <img class="advert-preview mb-3" [src]="previewUrl()" alt="Advert preview" /> }
        <div class="row g-3">
          <div class="col-sm-8"><label class="form-label" for="ad-title">Title</label><input id="ad-title" class="form-control" formControlName="title" /></div>
          <div class="col-sm-4"><label class="form-label" for="ad-advertiser">Advertiser</label><input id="ad-advertiser" class="form-control" formControlName="advertiser_name" /></div>
          <div class="col-12"><label class="form-label" for="ad-description">Description</label><textarea id="ad-description" rows="2" class="form-control" formControlName="description"></textarea></div>
          <div class="col-sm-6"><label class="form-label" for="ad-placement">Placement</label><select id="ad-placement" class="form-select" formControlName="placement">@for (value of placements; track value) { <option [value]="value">{{ value }}</option> }</select></div>
          <div class="col-sm-3"><label class="form-label" for="ad-type">Type</label><select id="ad-type" class="form-select" formControlName="advert_type"><option value="banner">Banner</option><option value="card">Card</option><option value="promoted_tenant">Promoted tenant</option></select></div>
          <div class="col-sm-3"><label class="form-label" for="ad-priority">Priority</label><input id="ad-priority" type="number" min="0" class="form-control" formControlName="priority" /></div>
          <div class="col-12"><label class="form-label" for="ad-url">Target URL</label><input id="ad-url" class="form-control" formControlName="target_url" placeholder="https://… or /organisation" /></div>
          <div class="col-sm-6"><label class="form-label" for="ad-tenant">Linked organisation <span class="text-muted-2">(optional)</span></label><select id="ad-tenant" class="form-select" formControlName="tenant_id"><option value="">None</option>@for (tenant of tenants(); track tenant.id) { <option [value]="tenant.id">{{ tenant.name }}</option> }</select></div>
          <div class="col-sm-6"><label class="form-label" for="ad-status">Status</label><select id="ad-status" class="form-select" formControlName="status"><option value="draft">Draft</option><option value="scheduled">Scheduled</option><option value="active">Active</option><option value="paused">Paused</option><option value="expired">Expired</option></select></div>
          <div class="col-sm-6"><label class="form-label" for="ad-start">Starts</label><input id="ad-start" type="datetime-local" class="form-control" formControlName="start_at" /></div>
          <div class="col-sm-6"><label class="form-label" for="ad-end">Ends</label><input id="ad-end" type="datetime-local" class="form-control" formControlName="end_at" /></div>
          <div class="col-12"><label class="form-label" for="ad-image">{{ editing() ? 'Replace desktop image (optional)' : 'Desktop image' }}</label><input id="ad-image" type="file" accept="image/png,image/jpeg,image/webp" class="form-control" (change)="chooseImage($event)" /><div class="form-text">PNG, JPG or WEBP. A wide image works best.</div></div>
          @if (editing()) { <div class="col-12"><label class="form-label" for="ad-mobile">Replace mobile image (optional)</label><input id="ad-mobile" type="file" accept="image/png,image/jpeg,image/webp" class="form-control" (change)="chooseMobileImage($event)" /></div> }
        </div>
      </form>
      <ng-container drawer-footer>
        @if (editing()) { <button class="btn btn-outline-danger me-auto" (click)="remove()">Delete</button> }
        <button class="btn btn-light" (click)="drawerOpen.set(false)">Cancel</button>
        <button type="submit" form="advert-form" class="btn btn-primary" [disabled]="saving()">Save advert</button>
      </ng-container>
    </app-drawer>
  `,
})
export class PlatformAdvertsPage {
  private readonly platform = inject(PlatformService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  protected readonly adverts = signal<PlatformAdvert[]>([]);
  protected readonly tenants = signal<PlatformTenantRow[]>([]);
  protected readonly drawerOpen = signal(false);
  protected readonly editing = signal<PlatformAdvert | null>(null);
  protected readonly saving = signal(false);
  protected readonly previewUrl = signal<string | null>(null);
  private image: File | null = null;
  private mobileImage: File | null = null;
  protected readonly placements = ['HOME_HERO_SECONDARY', 'HOME_AFTER_FEATURED', 'HOME_MID_BANNER', 'HOME_SIDEBAR', 'HOME_BEFORE_FOOTER', 'SEARCH_TOP', 'SEARCH_INLINE', 'TENANT_PAGE_BANNER'];
  protected readonly form = inject(FormBuilder).nonNullable.group({
    title: ['', Validators.required], description: [''], advertiser_name: ['', Validators.required],
    target_url: ['', Validators.required], placement: ['HOME_MID_BANNER', Validators.required], advert_type: ['banner', Validators.required],
    tenant_id: [''], start_at: [''], end_at: [''], priority: [0], status: ['draft', Validators.required],
  });

  constructor() {
    this.load();
    this.platform.tenants({ page: 1, per_page: 100 }).subscribe((page) => this.tenants.set(page.items));
  }

  private load(): void { this.platform.adverts().subscribe((rows) => this.adverts.set(rows)); }

  protected openCreate(): void {
    this.editing.set(null); this.image = null; this.mobileImage = null; this.previewUrl.set(null);
    this.form.reset({ placement: 'HOME_MID_BANNER', advert_type: 'banner', priority: 0, status: 'draft' });
    this.drawerOpen.set(true);
  }

  protected openEdit(advert: PlatformAdvert): void {
    this.editing.set(advert); this.image = null; this.mobileImage = null; this.previewUrl.set(advert.image_url);
    this.form.reset({ ...advert, tenant_id: advert.tenant_id ?? '', description: advert.description ?? '', start_at: this.localDate(advert.start_at), end_at: this.localDate(advert.end_at) });
    this.drawerOpen.set(true);
  }

  protected chooseImage(event: Event): void {
    this.image = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (this.image) this.previewUrl.set(URL.createObjectURL(this.image));
  }

  protected chooseMobileImage(event: Event): void { this.mobileImage = (event.target as HTMLInputElement).files?.[0] ?? null; }

  protected save(): void {
    if (this.form.invalid || (!this.editing() && !this.image)) {
      this.form.markAllAsTouched();
      if (!this.editing() && !this.image) this.toast.info('Choose an advert image.');
      return;
    }
    this.saving.set(true);
    const value = this.form.getRawValue();
    const payload: Record<string, unknown> = { ...value, tenant_id: value.tenant_id || null, start_at: value.start_at || null, end_at: value.end_at || null };
    const current = this.editing();
    const save$ = current ? this.platform.updateAdvert(current.id, payload) : this.platform.createAdvert(payload, this.image!);
    save$.subscribe({
      next: (advert) => {
        const uploads = [];
        if (current && this.image) uploads.push(this.platform.uploadAdvertImage(advert.id, this.image));
        if (current && this.mobileImage) uploads.push(this.platform.uploadAdvertImage(advert.id, this.mobileImage, true));
        if (uploads.length) forkJoin(uploads).subscribe({ next: () => this.finishSave(), error: (e) => this.fail(e) });
        else this.finishSave();
      },
      error: (e) => this.fail(e),
    });
  }

  protected async remove(): Promise<void> {
    const advert = this.editing();
    if (!advert || !(await this.confirm.ask({ title: 'Delete advert?', message: 'This removes the campaign and its uploaded images.', confirmLabel: 'Delete', danger: true }))) return;
    this.platform.deleteAdvert(advert.id).subscribe({ next: () => { this.drawerOpen.set(false); this.toast.success('Advert deleted.'); this.load(); }, error: (e) => this.toast.error(errorMessage(e)) });
  }

  private finishSave(): void { this.saving.set(false); this.drawerOpen.set(false); this.toast.success('Advert saved.'); this.load(); }
  private fail(error: unknown): void { this.saving.set(false); applyServerErrors(this.form, error); this.toast.error(errorMessage(error)); }
  private localDate(value: string | null): string { return value ? value.replace(' ', 'T').slice(0, 16) : ''; }
}
