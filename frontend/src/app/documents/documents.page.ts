import { DatePipe, DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable, Subject, catchError, debounceTime, of, switchMap } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ListQuery, Page, Pagination } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';

import { DOCUMENT_CATEGORIES, DOCUMENT_OWNERS, DocumentOwner, IndawoDocument } from './documents.models';

export type { IndawoDocument } from './documents.models';

/** Private document library. Files download only through the authenticated API. */
@Component({
  selector: 'app-documents-page',
  imports: [DatePipe, DecimalPipe, FormsModule, PageHeaderComponent, PaginationComponent, TableSkeletonComponent, EmptyStateComponent, DrawerComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Documents" subtitle="Contracts, IDs, guest lists, permits and proofs — stored privately.">
      @if (canUpload) { <button class="btn btn-primary btn-icon" (click)="uploadOpen.set(true)"><i class="bi bi-upload"></i>Upload</button> }
    </app-page-header>
    <div class="card border-0">
      <div class="card-header border-bottom d-flex flex-wrap gap-2">
        <input class="form-control form-control-sm" style="max-width: 280px" type="search" placeholder="Search title or file name" (input)="search = $any($event.target).value; load()" aria-label="Search" />
        <select class="form-select form-select-sm" style="max-width: 200px" [(ngModel)]="category" (ngModelChange)="load()" aria-label="Category"><option value="">All categories</option>@for (c of categories; track c) { <option [value]="c">{{ c.replace('_', ' ') }}</option> }</select>
      </div>
      @if (loading()) { <app-table-skeleton [rows]="5" [cols]="5" /> }
      @else if (!documents().length) { <app-empty-state icon="bi-folder2-open" title="No documents" message="Attach contracts, guest lists and permits to customers, bookings or events." /> }
      @else {
        <div class="table-responsive"><table class="table"><thead><tr><th>Document</th><th class="in-hide-mobile">Attached to</th><th class="in-hide-mobile">Size</th><th>Shared</th><th></th></tr></thead><tbody>
          @for (d of documents(); track d.id) {
            <tr><td><strong>{{ d.title }}</strong><small class="d-block text-muted-2">{{ d.category.replace('_', ' ') }} · {{ d.created_at | date: 'mediumDate' }}</small></td>
              <td class="in-hide-mobile text-capitalize">{{ d.owner_type }}</td><td class="in-hide-mobile">{{ d.size_bytes / 1024 | number: '1.0-0' }} KB</td>
              <td>@if (d.visibility === 'customer') { <span class="badge badge-soft bg-info">Customer</span> } @else { <span class="badge badge-soft bg-secondary">Internal</span> }</td>
              <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-secondary" (click)="download(d)" aria-label="Download"><i class="bi bi-download"></i></button>
                @if (canDelete) { <button class="btn btn-sm btn-link text-danger" (click)="remove(d)" aria-label="Delete"><i class="bi bi-trash"></i></button> }</td></tr>
          }
        </tbody></table></div>
      }
      <app-pagination [pagination]="pagination()" (pageChange)="page = $event; load()" />
    </div>

    <app-drawer [open]="uploadOpen()" title="Upload document" width="480px" (closed)="uploadOpen.set(false)">
      <div class="row g-3">
        <div class="col-5"><label class="form-label" for="ot">Attach to</label><select id="ot" class="form-select text-capitalize" [(ngModel)]="form.owner_type" (ngModelChange)="clearOwner()">@for (o of owners; track o) { <option [value]="o">{{ o }}</option> }</select></div>
        <div class="col-7 position-relative"><label class="form-label" for="oid">Record</label>
          @if (owner(); as o) {
            <div class="form-control d-flex align-items-center gap-2"><div class="flex-grow-1 min-w-0"><strong class="d-block text-truncate small">{{ o.label }}</strong><small class="text-muted-2 d-block text-truncate">{{ o.detail }}</small></div><button type="button" class="btn btn-sm btn-link p-0" (click)="clearOwner()" aria-label="Change record"><i class="bi bi-x-lg"></i></button></div>
          } @else {
            <input id="oid" class="form-control" autocomplete="off" placeholder="Search by name or number" (input)="lookup($any($event.target).value)" (focus)="lookup($any($event.target).value)" />
            @if (candidates().length) { <div class="list-group position-absolute w-100 shadow-sm" style="z-index: 5; max-height: 240px; overflow-y: auto">@for (c of candidates(); track c.id) { <button type="button" class="list-group-item list-group-item-action py-1" (click)="chooseOwner(c)"><strong class="d-block small">{{ c.label }}</strong><small class="text-muted-2">{{ c.detail }}</small></button> }</div> }
          }
        </div>
        <div class="col-6"><label class="form-label" for="dc">Category</label><select id="dc" class="form-select" [(ngModel)]="form.category">@for (c of categories; track c) { <option [value]="c">{{ c.replace('_', ' ') }}</option> }</select></div>
        <div class="col-6"><label class="form-label" for="dv">Visibility</label><select id="dv" class="form-select" [(ngModel)]="form.visibility"><option value="internal">Internal only</option><option value="customer">Share with customer</option></select></div>
        <div class="col-12"><label class="form-label" for="dt">Title</label><input id="dt" class="form-control" [(ngModel)]="form.title" /></div>
        <div class="col-12"><label class="form-label" for="df">File</label><input id="df" type="file" class="form-control" accept=".pdf,.png,.jpg,.jpeg,.webp,.docx,.xlsx,.csv,.txt" (change)="file = $any($event.target).files?.[0] ?? null" /><div class="form-text">PDF, images, Word, Excel or CSV. Max 10 MB.</div></div>
      </div>
      <div drawer-footer><button class="btn btn-primary" [disabled]="busy() || !file || !form.owner_id" (click)="upload()">Upload</button></div>
    </app-drawer>
  `,
})
export class DocumentsPage {
  private readonly api = inject(ApiService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly permissions = inject(PermissionService);
  protected readonly canUpload = this.permissions.can('document.upload');
  protected readonly canDelete = this.permissions.can('document.delete');
  protected readonly categories = DOCUMENT_CATEGORIES;
  protected readonly owners = DOCUMENT_OWNERS;
  protected readonly owner = signal<DocumentOwner | null>(null);
  protected readonly candidates = signal<DocumentOwner[]>([]);
  private readonly ownerSearch = new Subject<string>();
  protected readonly documents = signal<IndawoDocument[]>([]);
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly uploadOpen = signal(false);
  protected search = '';
  protected category = '';
  protected page = 1;
  protected file: File | null = null;
  protected form = { owner_type: 'booking', owner_id: '', category: 'contract', visibility: 'internal', title: '' };

  constructor() {
    this.ownerSearch.pipe(debounceTime(250), switchMap((search) => this.api.get<DocumentOwner[]>('documents/owners', { owner_type: this.form.owner_type, search }).pipe(catchError((err) => { this.toast.error(errorMessage(err)); return of([]); }))), takeUntilDestroyed())
      .subscribe((rows) => this.candidates.set(this.owner() ? [] : rows));
    this.load();
  }

  protected lookup(search: string): void { this.ownerSearch.next(search); }
  protected chooseOwner(owner: DocumentOwner): void { this.owner.set(owner); this.form.owner_id = owner.id; this.candidates.set([]); }
  protected clearOwner(): void { this.owner.set(null); this.form.owner_id = ''; this.candidates.set([]); }

  protected load(): void {
    this.loading.set(true);
    const query: ListQuery = { page: this.page, per_page: 25, search: this.search, category: this.category };
    (this.api.page('documents', query) as Observable<Page<IndawoDocument>>).subscribe({
      next: (r) => { this.documents.set(r.items); this.pagination.set(r.pagination); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected download(d: IndawoDocument): void { this.api.download(`documents/${d.id}/download`, d.original_name).subscribe({ error: (err) => this.toast.error(errorMessage(err)) }); }

  protected upload(): void {
    if (!this.file) return;
    const data = new FormData();
    data.append('file', this.file);
    Object.entries(this.form).forEach(([k, v]) => data.append(k, v));
    this.busy.set(true);
    this.api.upload('documents', data).subscribe({
      next: () => { this.busy.set(false); this.uploadOpen.set(false); this.file = null; this.clearOwner(); this.toast.success('Document uploaded.'); this.load(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected async remove(d: IndawoDocument): Promise<void> {
    if (!(await this.confirm.ask({ title: 'Remove document?', message: `“${d.title}” will be removed from listings. The file is retained for audit.`, confirmLabel: 'Remove', danger: true }))) return;
    this.api.delete(`documents/${d.id}`).subscribe({ next: () => { this.toast.success('Document removed.'); this.load(); }, error: (err) => this.toast.error(errorMessage(err)) });
  }
}
