import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';
import { ToastService } from '../core/services/toast.service';
import { BOOKING_MODES, ResourceType, ResourcesService } from './resources.service';

@Component({
  selector: 'app-resource-types-page',
  imports: [ReactiveFormsModule, DrawerComponent, EmptyStateComponent, FieldErrorComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="d-flex justify-content-between align-items-start mb-3"><div><h2 class="h5 mb-1">Resource types</h2><p class="text-muted-2 mb-0">Configure the categories your organisation can book.</p></div><button class="btn btn-sm btn-primary" (click)="open()"><i class="bi bi-plus-lg me-1"></i>Add type</button></div>
    <div class="card border-0">
      @if (loading()) { <div class="p-4 text-center"><span class="spinner-border spinner-border-sm"></span></div> }
      @else if (!items().length) { <app-empty-state icon="bi-diagram-2" title="No resource types" description="Create a type such as Conference Hall or Equipment." /> }
      @else { <div class="list-group list-group-flush">@for (item of items(); track item.id) { <button class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3" (click)="open(item)"><span class="rounded bg-light px-2 py-1"><i class="bi {{ item.icon || 'bi-box' }}"></i></span><span class="flex-grow-1 text-start"><strong class="d-block">{{ item.name }}</strong><small class="text-muted-2 text-capitalize">{{ item.category }} · {{ labelMode(item.default_booking_mode) }}</small></span><span class="small text-muted-2">{{ item.resources_count }} resources</span><i class="bi bi-chevron-right text-muted-2"></i></button> }</div> }
    </div>
    <app-drawer [open]="drawerOpen()" [title]="editing() ? 'Edit resource type' : 'Add resource type'" (closed)="drawerOpen.set(false)">
      <form [formGroup]="form" id="resource-type-form" (ngSubmit)="save()" class="row g-3">
        <div class="col-12"><label class="form-label">Name</label><input class="form-control" formControlName="name" /><app-field-error [control]="form.controls.name" label="Name" /></div>
        <div class="col-6"><label class="form-label">Category</label><select class="form-select" formControlName="category"><option value="venue">Venue</option><option value="accommodation">Accommodation</option><option value="equipment">Equipment</option><option value="vehicle">Vehicle</option><option value="other">Other</option></select></div>
        <div class="col-6"><label class="form-label">Default booking mode</label><select class="form-select" formControlName="default_booking_mode">@for (mode of modes; track mode.value) { <option [value]="mode.value">{{ mode.label }}</option> }</select></div>
        <div class="col-12"><label class="form-label">Description</label><textarea rows="3" class="form-control" formControlName="description"></textarea></div>
        <div class="col-8"><label class="form-label">Bootstrap icon class</label><input class="form-control" formControlName="icon" placeholder="bi-building" /></div>
        <div class="col-4"><label class="form-label">Order</label><input type="number" class="form-control" formControlName="sort_order" /></div>
        <div class="col-12 form-check ms-2"><input id="rt-active" class="form-check-input" type="checkbox" formControlName="is_active" /><label for="rt-active" class="form-check-label">Active</label></div>
      </form>
      <div drawer-footer class="d-flex gap-2 w-100">@if (editing(); as item) { <button class="btn btn-outline-danger me-auto" (click)="remove(item)">Delete</button> }<button class="btn btn-light" (click)="drawerOpen.set(false)">Cancel</button><button class="btn btn-primary" form="resource-type-form" [disabled]="saving()">Save</button></div>
    </app-drawer>
  `,
})
export class ResourceTypesPage {
  private readonly service = inject(ResourcesService); private readonly toast = inject(ToastService); private readonly confirm = inject(ConfirmService); private readonly fb = inject(FormBuilder);
  protected readonly modes = BOOKING_MODES; protected readonly items = signal<ResourceType[]>([]); protected readonly loading = signal(true); protected readonly drawerOpen = signal(false); protected readonly saving = signal(false); protected readonly editing = signal<ResourceType | null>(null);
  protected readonly form = this.fb.nonNullable.group({ name: ['', [Validators.required, Validators.minLength(2)]], description: [''], icon: ['bi-box'], category: ['venue'], default_booking_mode: ['hourly'], sort_order: [0], is_active: [true] });
  constructor() { this.load(); }
  protected labelMode(value: string): string { return this.modes.find((m) => m.value === value)?.label ?? value; }
  private load(): void { this.loading.set(true); this.service.types().subscribe({ next: (items) => { this.items.set(items); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } }); }
  protected open(item: ResourceType | null = null): void { this.editing.set(item); this.form.reset(item ? { name: item.name, description: item.description ?? '', icon: item.icon ?? '', category: item.category, default_booking_mode: item.default_booking_mode, sort_order: item.sort_order, is_active: item.is_active } : { name: '', description: '', icon: 'bi-box', category: 'venue', default_booking_mode: 'hourly', sort_order: 0, is_active: true }); this.drawerOpen.set(true); }
  protected save(): void { if (this.form.invalid) { this.form.markAllAsTouched(); return; } this.saving.set(true); const item = this.editing(); (item ? this.service.updateType(item.id, this.form.getRawValue() as Partial<ResourceType>) : this.service.createType(this.form.getRawValue() as Partial<ResourceType>)).subscribe({ next: () => { this.saving.set(false); this.drawerOpen.set(false); this.toast.success(item ? 'Resource type updated.' : 'Resource type created.'); this.load(); }, error: (err) => { this.saving.set(false); applyServerErrors(this.form, err); this.toast.error(errorMessage(err)); } }); }
  protected async remove(item: ResourceType): Promise<void> { if (!await this.confirm.ask({ title: 'Delete resource type?', message: `“${item.name}” can only be deleted when no resources use it.`, confirmLabel: 'Delete', danger: true })) return; this.service.deleteType(item.id).subscribe({ next: () => { this.drawerOpen.set(false); this.toast.success('Resource type deleted.'); this.load(); }, error: (err) => this.toast.error(errorMessage(err)) }); }
}
