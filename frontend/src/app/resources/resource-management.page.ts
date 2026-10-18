import { CurrencyPipe, DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { concatMap, forkJoin, from } from 'rxjs';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { LightboxService } from '../shared/components/image-gallery.component';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { applyServerErrors, errorMessage } from '../shared/utils/form-errors';
import { AvailabilityResult, Closure, PriceRule, Quote, Resource, ResourcesService } from './resources.service';

@Component({
  selector: 'app-resource-management',
  imports: [ReactiveFormsModule, CurrencyPipe, DatePipe, PageHeaderComponent, EmptyStateComponent, FieldErrorComponent],
  templateUrl: './resource-management.page.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ResourceManagementPage {
  private readonly service = inject(ResourcesService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly lightbox = inject(LightboxService);
  private readonly fb = inject(FormBuilder);
  private readonly id = inject(ActivatedRoute).snapshot.paramMap.get('id') ?? '';
  protected readonly canManage = inject(PermissionService).can('resource.manage');
  protected readonly canManageAvailability = inject(PermissionService).can('resource.availability.manage');
  protected readonly resource = signal<Resource | null>(null);
  protected readonly rules = signal<PriceRule[]>([]);
  protected readonly closures = signal<Closure[]>([]);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly availability = signal<AvailabilityResult | null>(null);
  protected readonly quote = signal<Quote | null>(null);
  protected readonly editingRule = signal<PriceRule | null>(null);
  protected readonly editingClosure = signal<Closure | null>(null);
  protected readonly dateOnly = computed(() => ['daily', 'multi_day', 'nightly'].includes(this.resource()?.booking_mode ?? ''));
  protected readonly weekdays = [{ n: 1, label: 'Mon' }, { n: 2, label: 'Tue' }, { n: 3, label: 'Wed' }, { n: 4, label: 'Thu' }, { n: 5, label: 'Fri' }, { n: 6, label: 'Sat' }, { n: 7, label: 'Sun' }];

  protected readonly ruleForm = this.fb.nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(100)]], rule_type: ['override' as PriceRule['rule_type'], Validators.required],
    value: [0, Validators.required], starts_on: [''], ends_on: [''], priority: [0], days_of_week: this.fb.nonNullable.control<number[]>([]), is_active: [true],
  });
  protected readonly closureForm = this.fb.nonNullable.group({
    title: ['', [Validators.required, Validators.maxLength(150)]], type: ['blackout' as Closure['type'], Validators.required],
    starts_at: ['', Validators.required], ends_at: ['', Validators.required], quantity: [null as number | null], notes: [''],
  });
  protected readonly checkForm = this.fb.nonNullable.group({
    start: ['', Validators.required], end: ['', Validators.required], quantity: [1, [Validators.required, Validators.min(1)]],
  });

  constructor() { this.load(); }

  protected load(): void {
    this.loading.set(true);
    forkJoin({ resource: this.service.get(this.id), rules: this.service.priceRules(this.id), closures: this.service.closures({ resource_id: this.id }) }).subscribe({
      next: ({ resource, rules, closures }) => { this.resource.set(resource); this.rules.set(rules); this.closures.set(closures); this.loading.set(false); },
      error: (error) => { this.loading.set(false); this.toast.error(errorMessage(error)); },
    });
  }

  protected readonly maxImages = 12;

  /** Uploads every selected file in turn, stopping at the first failure or the image limit. */
  protected upload(event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';
    if (!files.length || !this.canManage) return;
    const room = this.maxImages - (this.resource()?.images.length ?? 0);
    const tooLarge = files.filter((file) => file.size > 4 * 1024 * 1024);
    if (tooLarge.length) { this.toast.error(`${tooLarge.map((f) => f.name).join(', ')} must be smaller than 4 MB.`); return; }
    if (files.length > room) { this.toast.error(room > 0 ? `You can add ${room} more image${room === 1 ? '' : 's'} (limit ${this.maxImages}).` : `This resource already has ${this.maxImages} images.`); return; }
    this.busy.set(true);
    from(files).pipe(concatMap((file) => this.service.uploadImage(this.id, file))).subscribe({
      next: (resource) => this.resource.set(resource),
      complete: () => { this.busy.set(false); this.toast.success(files.length === 1 ? 'Image uploaded.' : `${files.length} images uploaded.`); },
      error: (error) => { this.busy.set(false); this.toast.error(errorMessage(error)); },
    });
  }

  /** Moves an image to `to`; position 0 is the cover customers see first. */
  protected moveImage(from: number, to: number): void {
    const count = this.resource()?.images.length ?? 0;
    if (to < 0 || to >= count || from === to) return;
    const order = Array.from({ length: count }, (_, i) => i);
    order.splice(to, 0, ...order.splice(from, 1));
    this.busy.set(true);
    this.service.reorderImages(this.id, order).subscribe({
      next: (resource) => { this.resource.set(resource); this.busy.set(false); if (to === 0) this.toast.success('Cover image updated.'); },
      error: (error) => { this.busy.set(false); this.toast.error(errorMessage(error)); },
    });
  }

  protected preview(index: number): void {
    const item = this.resource();
    if (item) this.lightbox.open(item.image_urls, item.name, index);
  }

  protected async removeImage(index: number): Promise<void> {
    if (!await this.confirm.ask({ title: 'Remove image?', message: 'This image will be removed from the resource and public booking page.', confirmLabel: 'Remove', danger: true })) return;
    this.service.removeImage(this.id, index).subscribe({ next: (resource) => { this.resource.set(resource); this.toast.success('Image removed.'); }, error: (error) => this.toast.error(errorMessage(error)) });
  }

  protected weekday(day: number, checked: boolean): void {
    const days = new Set(this.ruleForm.controls.days_of_week.value);
    checked ? days.add(day) : days.delete(day);
    this.ruleForm.controls.days_of_week.setValue([...days].sort());
  }

  protected editRule(rule: PriceRule): void {
    this.editingRule.set(rule);
    this.ruleForm.reset({ name: rule.name, rule_type: rule.rule_type, value: rule.value, starts_on: rule.starts_on ?? '', ends_on: rule.ends_on ?? '', priority: rule.priority, days_of_week: rule.days_of_week, is_active: rule.is_active });
  }

  protected cancelRuleEdit(): void { this.editingRule.set(null); this.resetRuleForm(); }

  protected saveRule(): void {
    if (this.ruleForm.invalid) { this.ruleForm.markAllAsTouched(); return; }
    this.busy.set(true);
    const current = this.editingRule();
    const request = current ? this.service.updatePriceRule(current.id, this.ruleForm.getRawValue()) : this.service.createPriceRule(this.id, this.ruleForm.getRawValue());
    request.subscribe({
      next: () => { this.editingRule.set(null); this.resetRuleForm(); this.busy.set(false); this.reloadRules(); this.toast.success(current ? 'Price rule updated.' : 'Price rule added.'); },
      error: (error) => { this.busy.set(false); applyServerErrors(this.ruleForm, error); this.toast.error(errorMessage(error)); },
    });
  }

  protected toggleRule(rule: PriceRule, active: boolean): void {
    this.service.updatePriceRule(rule.id, { is_active: active }).subscribe({ next: () => this.reloadRules(), error: (error) => this.toast.error(errorMessage(error)) });
  }

  protected async removeRule(rule: PriceRule): Promise<void> {
    if (!await this.confirm.ask({ title: 'Delete price rule?', message: `“${rule.name}” will stop affecting future quotes.`, confirmLabel: 'Delete', danger: true })) return;
    this.service.deletePriceRule(rule.id).subscribe({ next: () => { if (this.editingRule()?.id === rule.id) this.cancelRuleEdit(); this.reloadRules(); this.toast.success('Price rule deleted.'); }, error: (error) => this.toast.error(errorMessage(error)) });
  }

  protected editClosure(closure: Closure): void {
    this.editingClosure.set(closure);
    this.closureForm.reset({ title: closure.title, type: closure.type, starts_at: this.localDateTime(closure.starts_at), ends_at: this.localDateTime(closure.ends_at), quantity: closure.quantity, notes: closure.notes ?? '' });
  }

  protected cancelClosureEdit(): void { this.editingClosure.set(null); this.resetClosureForm(); }

  protected saveClosure(): void {
    if (this.closureForm.invalid) { this.closureForm.markAllAsTouched(); return; }
    const value = this.closureForm.getRawValue(); this.busy.set(true);
    const input = { ...value, resource_id: this.id, starts_at: this.dateTime(value.starts_at), ends_at: this.dateTime(value.ends_at) };
    const current = this.editingClosure();
    const request = current ? this.service.updateClosure(current.id, input) : this.service.createClosure(input);
    request.subscribe({
      next: () => { this.editingClosure.set(null); this.resetClosureForm(); this.busy.set(false); this.reloadClosures(); this.toast.success(current ? 'Closure updated.' : 'Closure added.'); },
      error: (error) => { this.busy.set(false); applyServerErrors(this.closureForm, error); this.toast.error(errorMessage(error)); },
    });
  }

  protected async removeClosure(closure: Closure): Promise<void> {
    if (!await this.confirm.ask({ title: 'Delete closure?', message: `“${closure.title}” will no longer block availability.`, confirmLabel: 'Delete', danger: true })) return;
    this.service.deleteClosure(closure.id).subscribe({ next: () => { if (this.editingClosure()?.id === closure.id) this.cancelClosureEdit(); this.reloadClosures(); this.toast.success('Closure deleted.'); }, error: (error) => this.toast.error(errorMessage(error)) });
  }

  protected checkAvailability(): void {
    if (this.checkForm.invalid) { this.checkForm.markAllAsTouched(); return; }
    const value = this.checkForm.getRawValue(); const start = this.dateOnly() ? value.start : this.dateTime(value.start); const end = this.dateOnly() ? value.end : this.dateTime(value.end);
    this.busy.set(true); this.availability.set(null); this.quote.set(null);
    forkJoin({ availability: this.service.check(this.id, start, end, value.quantity), quote: this.service.quote(this.id, start, end, value.quantity) }).subscribe({
      next: ({ availability, quote }) => { this.availability.set(availability); this.quote.set(quote); this.busy.set(false); },
      error: (error) => { this.busy.set(false); this.toast.error(errorMessage(error)); },
    });
  }

  private reloadRules(): void { this.service.priceRules(this.id).subscribe((rules) => this.rules.set(rules)); }
  private reloadClosures(): void { this.service.closures({ resource_id: this.id }).subscribe((closures) => this.closures.set(closures)); }
  private dateTime(value: string): string { return value.replace('T', ' ') + (value.length === 16 ? ':00' : ''); }
  private localDateTime(value: string): string { return value.replace(' ', 'T').slice(0, 16); }
  private resetRuleForm(): void { this.ruleForm.reset({ name: '', rule_type: 'override', value: 0, starts_on: '', ends_on: '', priority: 0, days_of_week: [], is_active: true }); }
  private resetClosureForm(): void { this.closureForm.reset({ title: '', type: 'blackout', starts_at: '', ends_at: '', quantity: null, notes: '' }); }
}
