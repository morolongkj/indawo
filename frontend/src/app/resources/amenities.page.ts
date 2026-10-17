import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';
import { Amenity, ResourcesService } from './resources.service';

@Component({
  selector: 'app-amenities-page', imports: [ReactiveFormsModule, EmptyStateComponent], changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="mb-3"><h2 class="h5 mb-1">Amenities</h2><p class="text-muted-2 mb-0">Reusable facilities and features shown on resources.</p></div>
    <form class="card border-0 p-3 mb-3" [formGroup]="form" (ngSubmit)="save()"><div class="row g-2 align-items-end"><div class="col-sm-6"><label class="form-label">Name</label><input class="form-control" formControlName="name" placeholder="e.g. Wi-Fi" /></div><div class="col-sm-4"><label class="form-label">Bootstrap icon class</label><input class="form-control" formControlName="icon" placeholder="bi-wifi" /></div><div class="col-sm-2 d-grid"><button class="btn btn-primary" [disabled]="saving()">{{ editing() ? 'Update' : 'Add' }}</button></div></div>@if (editing()) { <button class="btn btn-link btn-sm align-self-start px-0 mt-2" type="button" (click)="cancel()">Cancel edit</button> }</form>
    <div class="card border-0">@if (loading()) { <div class="p-4 text-center"><span class="spinner-border spinner-border-sm"></span></div> } @else if (!items().length) { <app-empty-state icon="bi-stars" title="No amenities" description="Add amenities such as Wi-Fi, parking or air conditioning." /> } @else { <div class="list-group list-group-flush">@for (item of items(); track item.id) { <div class="list-group-item d-flex align-items-center gap-3 py-3"><i class="bi {{ item.icon || 'bi-check-circle' }} fs-5 text-primary"></i><span class="flex-grow-1"><strong>{{ item.name }}</strong><small class="text-muted-2 ms-2">{{ item.resources_count || 0 }} resources</small></span><button class="btn btn-sm btn-light" (click)="edit(item)"><i class="bi bi-pencil"></i></button><button class="btn btn-sm btn-light text-danger" (click)="remove(item)"><i class="bi bi-trash"></i></button></div> }</div> }</div>
  `,
})
export class AmenitiesPage {
  private readonly service = inject(ResourcesService); private readonly toast = inject(ToastService); private readonly confirm = inject(ConfirmService); private readonly fb = inject(FormBuilder);
  protected readonly items = signal<Amenity[]>([]); protected readonly loading = signal(true); protected readonly saving = signal(false); protected readonly editing = signal<Amenity | null>(null);
  protected readonly form = this.fb.nonNullable.group({ name: ['', [Validators.required, Validators.minLength(2)]], icon: [''] });
  constructor() { this.load(); }
  private load(): void { this.loading.set(true); this.service.amenities().subscribe({ next: (items) => { this.items.set(items); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } }); }
  protected edit(item: Amenity): void { this.editing.set(item); this.form.reset({ name: item.name, icon: item.icon ?? '' }); }
  protected cancel(): void { this.editing.set(null); this.form.reset({ name: '', icon: '' }); }
  protected save(): void { if (this.form.invalid) { this.form.markAllAsTouched(); return; } this.saving.set(true); const item = this.editing(); (item ? this.service.updateAmenity(item.id, this.form.getRawValue()) : this.service.createAmenity(this.form.getRawValue())).subscribe({ next: () => { this.saving.set(false); this.cancel(); this.toast.success(item ? 'Amenity updated.' : 'Amenity added.'); this.load(); }, error: (err) => { this.saving.set(false); applyServerErrors(this.form, err); this.toast.error(errorMessage(err)); } }); }
  protected async remove(item: Amenity): Promise<void> { if (!await this.confirm.ask({ title: 'Delete amenity?', message: `Remove “${item.name}” from the amenity catalog?`, confirmLabel: 'Delete', danger: true })) return; this.service.deleteAmenity(item.id).subscribe({ next: () => { this.toast.success('Amenity deleted.'); this.load(); }, error: (err) => this.toast.error(errorMessage(err)) }); }
}
