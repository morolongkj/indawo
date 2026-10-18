import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, effect, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { ModuleService } from '../core/services/module.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { errorMessage } from '../shared/utils/form-errors';
import { DOCUMENT_CATEGORIES, IndawoDocument } from './documents.models';

/**
 * Documents attached to one record (customer, booking, event, …), with
 * inline upload. Renders nothing when the Documents module is off or the
 * user cannot view documents.
 */
@Component({
  selector: 'app-record-documents',
  imports: [DatePipe, DecimalPipe, FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (visible) {
      <div class="small-caps mb-2 d-flex align-items-center">Documents @if (documents().length) { <span class="badge badge-soft bg-secondary ms-2">{{ documents().length }}</span> }</div>
      @if (loading()) { <div class="text-muted-2 small mb-3"><span class="spinner-border spinner-border-sm me-1"></span>Loading documents…</div> }
      @else if (!documents().length) { <div class="border rounded p-3 text-center text-muted-2 small mb-3">No documents attached.</div> }
      @else {
        <ul class="list-group mb-3">
          @for (d of documents(); track d.id) {
            <li class="list-group-item d-flex gap-2 align-items-center">
              <i class="bi bi-file-earmark-text text-primary"></i>
              <div class="flex-grow-1 min-w-0"><strong class="d-block text-truncate">{{ d.title }}</strong><small class="text-muted-2">{{ d.category.replace('_', ' ') }} · {{ d.size_bytes / 1024 | number: '1.0-0' }} KB · {{ d.created_at | date: 'mediumDate' }}</small></div>
              @if (d.visibility === 'customer') { <span class="badge badge-soft bg-info">Customer</span> }
              <button class="btn btn-sm btn-outline-secondary" type="button" (click)="download(d)" [attr.aria-label]="'Download ' + d.title"><i class="bi bi-download"></i></button>
              @if (canDelete) { <button class="btn btn-sm btn-link text-danger" type="button" (click)="remove(d)" [attr.aria-label]="'Remove ' + d.title"><i class="bi bi-trash"></i></button> }
            </li>
          }
        </ul>
      }
      @if (canUpload) {
        <div class="border rounded bg-light p-3"><div class="row g-2 align-items-end">
          <div class="col-md-6"><label class="form-label" [for]="id + '-file'">File</label><input [id]="id + '-file'" type="file" class="form-control form-control-sm" accept=".pdf,.png,.jpg,.jpeg,.webp,.docx,.xlsx,.csv,.txt" (change)="pick($event)" /></div>
          <div class="col-md-6"><label class="form-label" [for]="id + '-title'">Title <span class="text-muted-2">(optional)</span></label><input [id]="id + '-title'" class="form-control form-control-sm" [(ngModel)]="title" /></div>
          <div class="col-md-4"><label class="form-label" [for]="id + '-cat'">Category</label><select [id]="id + '-cat'" class="form-select form-select-sm" [(ngModel)]="category">@for (c of categories; track c) { <option [value]="c">{{ c.replace('_', ' ') }}</option> }</select></div>
          <div class="col-md-5"><label class="form-label" [for]="id + '-vis'">Visibility</label><select [id]="id + '-vis'" class="form-select form-select-sm" [(ngModel)]="visibility"><option value="internal">Internal only</option><option value="customer">Share with customer</option></select></div>
          <div class="col-md-3 d-grid"><button class="btn btn-sm btn-outline-primary" type="button" [disabled]="!file() || busy()" (click)="upload()">@if (busy()) { <span class="spinner-border spinner-border-sm me-1"></span> }<i class="bi bi-upload me-1"></i>Upload</button></div>
        </div></div>
      }
    }
  `,
})
export class RecordDocumentsComponent {
  readonly ownerType = input.required<'customer' | 'booking' | 'stay' | 'event' | 'quotation' | 'invoice' | 'payment'>();
  readonly ownerId = input.required<string>();

  private readonly api = inject(ApiService); private readonly toast = inject(ToastService); private readonly confirm = inject(ConfirmService);
  private readonly permissions = inject(PermissionService); private readonly modules = inject(ModuleService);
  private static next = 0;
  protected readonly id = `rec-docs-${RecordDocumentsComponent.next++}`;
  protected readonly visible = this.modules.isEnabled('documents') && this.permissions.can('document.view');
  protected readonly canUpload = this.visible && this.permissions.can('document.upload');
  protected readonly canDelete = this.visible && this.permissions.can('document.delete');
  protected readonly categories = DOCUMENT_CATEGORIES;
  protected readonly documents = signal<IndawoDocument[]>([]); protected readonly loading = signal(false); protected readonly busy = signal(false); protected readonly file = signal<File | null>(null);
  protected title = ''; protected category = 'contract'; protected visibility: 'internal' | 'customer' = 'internal';

  constructor() {
    effect(() => { const type = this.ownerType(); const id = this.ownerId(); if (this.visible && id) this.load(type, id); });
  }

  private load(type: string, id: string): void {
    this.loading.set(true);
    (this.api.page('documents', { owner_type: type, owner_id: id, per_page: 100 }) as Observable<Page<IndawoDocument>>).subscribe({
      next: (page) => { this.documents.set(page.items); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected pick(event: Event): void { this.file.set((event.target as HTMLInputElement).files?.[0] ?? null); }

  protected upload(): void {
    const file = this.file(); if (!file) return;
    const data = new FormData();
    data.append('file', file); data.append('owner_type', this.ownerType()); data.append('owner_id', this.ownerId());
    data.append('category', this.category); data.append('visibility', this.visibility); data.append('title', this.title);
    this.busy.set(true);
    this.api.upload<IndawoDocument>('documents', data).subscribe({
      next: (doc) => { this.busy.set(false); this.documents.update((docs) => [doc, ...docs]); this.file.set(null); this.title = ''; const input = document.getElementById(this.id + '-file') as HTMLInputElement | null; if (input) input.value = ''; this.toast.success('Document uploaded.'); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected download(d: IndawoDocument): void { this.api.download(`documents/${d.id}/download`, d.original_name).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }

  protected async remove(d: IndawoDocument): Promise<void> {
    if (!(await this.confirm.ask({ title: 'Remove document?', message: `“${d.title}” will be removed from listings. The file is retained for audit.`, confirmLabel: 'Remove', danger: true }))) return;
    this.api.delete(`documents/${d.id}`).subscribe({ next: () => { this.documents.update((docs) => docs.filter((x) => x.id !== d.id)); this.toast.success('Document removed.'); }, error: (err) => this.toast.error(errorMessage(err)) });
  }
}
