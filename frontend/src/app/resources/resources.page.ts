import { ChangeDetectionStrategy, Component, ViewChild, inject, signal } from '@angular/core';
import { DecimalPipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { Subject, debounceTime, distinctUntilChanged, forkJoin } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Pagination } from '../core/models/api.models';
import { SessionService } from '../core/auth/session.service';
import { PermissionService } from '../core/services/permission.service';
import { ToastService } from '../core/services/toast.service';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { StatusBadgeComponent } from '../shared/components/status-badge.component';
import { DrawerComponent } from '../shared/components/drawer.component';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { errorMessage } from '../shared/utils/form-errors';
import { ResourceFormComponent } from './resource-form.component';
import { Amenity, Resource, ResourceInput, ResourceType, ResourcesService } from './resources.service';

@Component({
  selector: 'app-resources-page',
  imports: [DecimalPipe, RouterLink, PageHeaderComponent, EmptyStateComponent, TableSkeletonComponent, PaginationComponent, StatusBadgeComponent, DrawerComponent, ResourceFormComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './resources.page.html',
})
export class ResourcesPage {
  @ViewChild(ResourceFormComponent) private form?: ResourceFormComponent;

  private readonly service = inject(ResourcesService);
  private readonly toast = inject(ToastService);
  private readonly confirm = inject(ConfirmService);
  private readonly session = inject(SessionService);
  protected readonly canManage = inject(PermissionService).can('resource.manage');

  protected readonly resources = signal<Resource[]>([]);
  protected readonly types = signal<ResourceType[]>([]);
  protected readonly amenities = signal<Amenity[]>([]);
  protected readonly branches = () => this.session.tenant()?.branches ?? [];
  protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
  protected readonly page = signal(1);
  protected readonly search = signal('');
  protected readonly typeFilter = signal('');
  protected readonly statusFilter = signal('');
  protected readonly drawerOpen = signal(false);
  protected readonly editing = signal<Resource | null>(null);
  private readonly searchInput = new Subject<string>();

  constructor() {
    this.searchInput.pipe(debounceTime(300), distinctUntilChanged(), takeUntilDestroyed()).subscribe((term) => {
      this.search.set(term);
      this.page.set(1);
      this.load();
    });
    forkJoin({ types: this.service.types(), amenities: this.service.amenities() }).subscribe({
      next: ({ types, amenities }) => {
        this.types.set(types);
        this.amenities.set(amenities);
      },
      error: (err) => this.toast.error(errorMessage(err)),
    });
    this.load();
  }

  protected onSearch(value: string): void { this.searchInput.next(value); }
  protected filter(type: string, status: string): void {
    this.typeFilter.set(type);
    this.statusFilter.set(status);
    this.page.set(1);
    this.load();
  }
  protected goToPage(page: number): void { this.page.set(page); this.load(); }

  protected load(): void {
    this.loading.set(true);
    this.service.list({ page: this.page(), per_page: 25, search: this.search(), resource_type_id: this.typeFilter(), status: this.statusFilter() }).subscribe({
      next: (result) => {
        this.resources.set(result.items);
        this.pagination.set(result.pagination);
        this.loading.set(false);
      },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected openCreate(): void { this.editing.set(null); this.drawerOpen.set(true); }
  protected openEdit(resource: Resource): void {
    if (!this.canManage) return;
    this.editing.set(resource);
    this.drawerOpen.set(true);
  }
  protected save(input: ResourceInput): void {
    this.saving.set(true);
    const current = this.editing();
    const request = current ? this.service.update(current.id, input) : this.service.create(input);
    request.subscribe({
      next: () => {
        this.saving.set(false);
        this.drawerOpen.set(false);
        this.toast.success(current ? 'Resource updated.' : 'Resource created.');
        this.load();
      },
      error: (err) => {
        this.saving.set(false);
        this.form?.applyErrors(err);
        this.toast.error(errorMessage(err));
      },
    });
  }
  protected async remove(resource: Resource): Promise<void> {
    if (!await this.confirm.ask({ title: 'Delete resource?', message: `“${resource.name}” will no longer be available. Historical records are retained.`, confirmLabel: 'Delete', danger: true })) return;
    this.service.delete(resource.id).subscribe({
      next: () => { this.drawerOpen.set(false); this.toast.success('Resource deleted.'); this.load(); },
      error: (err) => this.toast.error(errorMessage(err)),
    });
  }
}
