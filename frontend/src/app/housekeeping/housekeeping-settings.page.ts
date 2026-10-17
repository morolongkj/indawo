import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ToastService } from '../core/services/toast.service';
import { errorMessage } from '../shared/utils/form-errors';
import {
  ChecklistTemplate,
  HousekeepingService,
  HousekeepingSettings,
} from './housekeeping.service';

@Component({
  selector: 'app-housekeeping-settings',
  imports: [ReactiveFormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div style="max-width: 900px" class="vstack gap-4">
      <form class="card" [formGroup]="form" (ngSubmit)="save()">
        <div class="card-header">Housekeeping settings</div>
        <div class="card-body row g-4">
          <div class="col-12">
            <div class="form-check form-switch">
              <input
                id="inspection"
                class="form-check-input"
                type="checkbox"
                formControlName="require_housekeeping_inspection"
              />
              <label class="form-check-label" for="inspection"
                >Require supervisor inspection before a cleaned room is ready</label
              >
            </div>
          </div>
          <div class="col-12">
            <div class="form-check form-switch">
              <input
                id="checklist"
                class="form-check-input"
                type="checkbox"
                formControlName="require_complete_checklist"
              />
              <label class="form-check-label" for="checklist"
                >Require every mandatory checklist item before completion</label
              >
            </div>
          </div>
          <div class="col-12">
            <div class="form-check form-switch">
              <input
                id="automatic-tasks"
                class="form-check-input"
                type="checkbox"
                formControlName="auto_create_checkout_tasks"
              />
              <label class="form-check-label" for="automatic-tasks"
                >Create a cleaning task automatically at check-out</label
              >
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="stayover-policy">Stay-over cleaning policy</label>
            <select
              id="stayover-policy"
              class="form-select"
              formControlName="stayover_cleaning_policy"
            >
              <option value="daily">Daily</option>
              <option value="on_request">On request</option>
              <option value="none">No automatic service</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="priority">Default check-out priority</label>
            <select
              id="priority"
              class="form-select"
              formControlName="default_checkout_clean_priority"
            >
              <option value="low">Low</option>
              <option value="normal">Normal</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="target">Cleaning target (minutes)</label>
            <input
              id="target"
              class="form-control"
              type="number"
              min="1"
              formControlName="cleaning_target_minutes"
            />
            <div class="form-text">Used to plan room turnaround workloads.</div>
          </div>
        </div>
        <div class="card-footer bg-white text-end">
          <button class="btn btn-primary" [disabled]="saving() || form.invalid">
            Save settings
          </button>
        </div>
      </form>
      <section class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
          <div>
            <strong>Cleaning checklists</strong>
            <div class="small text-muted">
              Templates are copied onto new tasks, preserving historical work.
            </div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-primary" (click)="newTemplate()">
            New template
          </button>
        </div>
        <div class="list-group list-group-flush">
          @for (template of templates(); track template.id) {
            <button
              type="button"
              class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
              (click)="editTemplate(template)"
            >
              <span
                ><strong>{{ template.name }}</strong
                ><small class="d-block text-muted"
                  >{{ template.task_type || 'All task types' }} ·
                  {{ template.items.length }} items</small
                ></span
              >
              <i class="bi bi-pencil"></i>
            </button>
          } @empty {
            <div class="p-4 text-muted">No cleaning checklist templates yet.</div>
          }
        </div>
        @if (editingTemplate()) {
          <form
            class="card-body border-top row g-3"
            [formGroup]="templateForm"
            (ngSubmit)="saveTemplate()"
          >
            <div class="col-md-7">
              <label class="form-label">Template name</label
              ><input class="form-control" formControlName="name" />
            </div>
            <div class="col-md-5">
              <label class="form-label">Task type</label
              ><select class="form-select" formControlName="task_type">
                <option value="">All task types</option>
                <option value="checkout_clean">Checkout clean</option>
                <option value="stayover_clean">Stay-over clean</option>
                <option value="deep_clean">Deep clean</option>
                <option value="inspection">Inspection</option>
                <option value="turndown">Turndown</option>
                <option value="maintenance_followup">Maintenance follow-up</option>
                <option value="custom">Custom</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">Description</label
              ><input class="form-control" formControlName="description" />
            </div>
            <div class="col-12">
              <label class="form-label">Required items — one per line</label
              ><textarea class="form-control" rows="8" formControlName="items_text"></textarea>
            </div>
            <div class="col-12 text-end">
              <button type="button" class="btn btn-light me-2" (click)="editingTemplate.set(false)">
                Cancel</button
              ><button
                class="btn btn-primary"
                [disabled]="templateSaving() || templateForm.invalid"
              >
                Save checklist
              </button>
            </div>
          </form>
        }
      </section>
    </div>
  `,
})
export class HousekeepingSettingsPage {
  private readonly api = inject(HousekeepingService);
  private readonly toast = inject(ToastService);
  private readonly fb = inject(FormBuilder);
  protected readonly saving = signal(false);
  protected readonly templateSaving = signal(false);
  protected readonly templates = signal<ChecklistTemplate[]>([]);
  protected readonly editingTemplate = signal(false);
  protected readonly form = this.fb.nonNullable.group({
    require_housekeeping_inspection: [true],
    require_complete_checklist: [true],
    stayover_cleaning_policy:
      this.fb.nonNullable.control<HousekeepingSettings['stayover_cleaning_policy']>('on_request'),
    default_checkout_clean_priority: ['high'],
    auto_create_checkout_tasks: [true],
    cleaning_target_minutes: [45, [Validators.required, Validators.min(1)]],
  });
  protected readonly templateForm = this.fb.nonNullable.group({
    id: [''],
    name: ['', Validators.required],
    task_type: [''],
    description: [''],
    items_text: ['', Validators.required],
  });

  constructor() {
    this.api.settings().subscribe((settings) => this.form.patchValue(settings));
    this.loadTemplates();
  }

  protected save(): void {
    if (this.form.invalid) return;
    this.saving.set(true);
    this.api.updateSettings(this.form.getRawValue()).subscribe({
      next: () => {
        this.saving.set(false);
        this.toast.success('Housekeeping settings saved.');
      },
      error: (error) => {
        this.saving.set(false);
        this.toast.error(errorMessage(error));
      },
    });
  }

  protected newTemplate(): void {
    this.templateForm.reset({
      id: '',
      name: '',
      task_type: 'checkout_clean',
      description: '',
      items_text: '',
    });
    this.editingTemplate.set(true);
  }

  protected editTemplate(template: ChecklistTemplate): void {
    this.templateForm.reset({
      id: template.id,
      name: template.name,
      task_type: template.task_type ?? '',
      description: template.description ?? '',
      items_text: template.items.map((item) => item.label).join('\n'),
    });
    this.editingTemplate.set(true);
  }

  protected saveTemplate(): void {
    if (this.templateForm.invalid) return;
    this.templateSaving.set(true);
    const value = this.templateForm.getRawValue();
    const payload = {
      name: value.name,
      task_type: value.task_type || undefined,
      description: value.description,
      items: value.items_text
        .split(/\r?\n/)
        .map((label) => label.trim())
        .filter(Boolean)
        .map((label) => ({ label, is_required: true })),
    };
    const request = value.id
      ? this.api.updateChecklist(value.id, payload)
      : this.api.createChecklist(payload);
    request.subscribe({
      next: () => {
        this.templateSaving.set(false);
        this.editingTemplate.set(false);
        this.toast.success('Cleaning checklist saved.');
        this.loadTemplates();
      },
      error: (error) => {
        this.templateSaving.set(false);
        this.toast.error(errorMessage(error));
      },
    });
  }

  private loadTemplates(): void {
    this.api.checklists().subscribe({
      next: (templates) => this.templates.set(templates),
      error: (error) => this.toast.error(errorMessage(error)),
    });
  }
}
