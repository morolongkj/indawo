import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { ApiEnvelope, Pagination } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { ToastService } from '../core/services/toast.service';
import { EmptyStateComponent } from '../shared/components/empty-state.component';
import { PageHeaderComponent } from '../shared/components/page-header.component';
import { PaginationComponent } from '../shared/components/pagination.component';
import { TableSkeletonComponent } from '../shared/components/table-skeleton.component';
import { errorMessage } from '../shared/utils/form-errors';
import { StarRatingComponent } from './star-rating.component';

export interface Review {
  id: string; booking_id: string; rating: number; title: string | null; body: string | null; reviewer_name: string;
  status: 'pending' | 'published' | 'hidden'; response: string | null; responded_at: string | null; published_at: string | null; created_at: string;
  booking: { id: string; booking_number: string; title: string } | null;
}
export interface RatingSummary { average: number | null; count: number; distribution: Record<string, number>; }

/** Verified customer reviews: approve or hide, and reply publicly. */
@Component({
  selector: 'app-reviews-page',
  imports: [DatePipe, FormsModule, PageHeaderComponent, PaginationComponent, TableSkeletonComponent, EmptyStateComponent, StarRatingComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-page-header title="Reviews" subtitle="Verified reviews from customers with completed bookings, shown on your public page and the marketplace." />

    @if (summary(); as s) {
      <div class="card border-0 mb-3"><div class="card-body d-flex flex-wrap gap-4 align-items-center">
        <div>@if (s.average !== null) { <div class="display-6 fw-semibold">{{ s.average.toFixed(1) }}</div><app-star-rating [value]="s.average" [count]="s.count" [showValue]="false" /> } @else { <span class="text-muted-2">No published reviews yet</span> }</div>
        <div class="flex-grow-1" style="max-width: 360px">
          @for (n of [5, 4, 3, 2, 1]; track n) {
            <div class="d-flex align-items-center gap-2 small"><span style="width: 1.5rem">{{ n }}★</span><div class="progress flex-grow-1" style="height: 6px" role="progressbar" [attr.aria-label]="n + ' star reviews'" [attr.aria-valuenow]="s.distribution[n] || 0" aria-valuemin="0" [attr.aria-valuemax]="s.count"><div class="progress-bar bg-warning" [style.width.%]="s.count ? (s.distribution[n] || 0) / s.count * 100 : 0"></div></div><span class="text-muted-2" style="width: 2rem">{{ s.distribution[n] || 0 }}</span></div>
          }
        </div>
      </div></div>
    }

    <div class="card border-0">
      <div class="card-header border-bottom d-flex flex-wrap gap-2">
        <select class="form-select form-select-sm" style="max-width: 180px" [(ngModel)]="status" (ngModelChange)="page = 1; load()" aria-label="Status"><option value="">All reviews</option><option value="pending">Awaiting approval</option><option value="published">Published</option><option value="hidden">Hidden</option></select>
        <select class="form-select form-select-sm" style="max-width: 140px" [(ngModel)]="rating" (ngModelChange)="page = 1; load()" aria-label="Rating"><option value="">Any rating</option>@for (n of [5, 4, 3, 2, 1]; track n) { <option [value]="n">{{ n }} star{{ n > 1 ? 's' : '' }}</option> }</select>
      </div>
      @if (loading()) { <app-table-skeleton [rows]="4" [cols]="3" /> }
      @else if (!reviews().length) { <app-empty-state icon="bi-star" title="No reviews" message="Customers can review a booking from their portal once it is completed." /> }
      @else {
        <div class="list-group list-group-flush">
          @for (r of reviews(); track r.id) {
            <div class="list-group-item py-3">
              <div class="d-flex flex-wrap align-items-center gap-2">
                <app-star-rating [value]="r.rating" [showValue]="false" />
                <strong>{{ r.title || 'No headline' }}</strong>
                @switch (r.status) { @case ('pending') { <span class="badge badge-soft bg-warning">Awaiting approval</span> } @case ('hidden') { <span class="badge badge-soft bg-secondary">Hidden</span> } }
                <small class="text-muted-2 ms-auto">{{ r.reviewer_name }} · {{ r.created_at | date: 'mediumDate' }}@if (r.booking) { · {{ r.booking.booking_number }} }</small>
              </div>
              @if (r.body) { <p class="mb-2 mt-2">{{ r.body }}</p> }
              @if (replying() === r.id) {
                <textarea class="form-control form-control-sm mb-2" rows="3" maxlength="2000" [(ngModel)]="reply" aria-label="Public reply"></textarea>
                <div class="d-flex gap-2"><button class="btn btn-sm btn-primary" [disabled]="busy()" (click)="saveReply(r)">Save reply</button><button class="btn btn-sm btn-light" (click)="replying.set(null)">Cancel</button></div>
              } @else {
                @if (r.response) { <div class="border-start ps-2 small text-muted-2 mb-2"><strong>Your reply:</strong> {{ r.response }}</div> }
                <div class="d-flex flex-wrap gap-2">
                  @if (r.status !== 'published') { <button class="btn btn-sm btn-outline-success" [disabled]="busy()" (click)="setStatus(r, 'published')">Publish</button> }
                  @if (r.status !== 'hidden') { <button class="btn btn-sm btn-outline-secondary" [disabled]="busy()" (click)="setStatus(r, 'hidden')">Hide</button> }
                  <button class="btn btn-sm btn-link" (click)="replying.set(r.id); reply = r.response ?? ''">{{ r.response ? 'Edit reply' : 'Reply publicly' }}</button>
                </div>
              }
            </div>
          }
        </div>
      }
      <app-pagination [pagination]="pagination()" (pageChange)="page = $event; load()" />
    </div>
  `,
})
export class ReviewsPage {
  private readonly api = inject(ApiService); private readonly http = inject(HttpClient); private readonly toast = inject(ToastService);
  protected readonly reviews = signal<Review[]>([]); protected readonly summary = signal<RatingSummary | null>(null); protected readonly pagination = signal<Pagination | null>(null);
  protected readonly loading = signal(true); protected readonly busy = signal(false); protected readonly replying = signal<string | null>(null);
  protected status = ''; protected rating = ''; protected page = 1; protected reply = '';

  constructor() { this.load(); }

  protected load(): void {
    this.loading.set(true);
    const params: Record<string, string> = { page: String(this.page), per_page: '20' };
    if (this.status) params['status'] = this.status;
    if (this.rating) params['rating'] = this.rating;
    this.http.get<ApiEnvelope<Review[]> & { meta: { pagination: Pagination; summary: RatingSummary } }>(this.api.url('marketplace/reviews'), { params }).subscribe({
      next: (res) => { this.reviews.set(res.data); this.pagination.set(res.meta.pagination); this.summary.set(res.meta.summary); this.loading.set(false); },
      error: (err) => { this.loading.set(false); this.toast.error(errorMessage(ApiService.toApiError(err))); },
    });
  }

  protected setStatus(review: Review, status: 'published' | 'hidden'): void {
    this.busy.set(true);
    this.api.post<Review>(`marketplace/reviews/${review.id}/status`, { status }).subscribe({ next: () => { this.busy.set(false); this.toast.success(status === 'published' ? 'Review published.' : 'Review hidden.'); this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }

  protected saveReply(review: Review): void {
    this.busy.set(true);
    this.api.put<Review>(`marketplace/reviews/${review.id}/response`, { response: this.reply }).subscribe({ next: (updated) => { this.busy.set(false); this.replying.set(null); this.reviews.update((rows) => rows.map((r) => (r.id === updated.id ? { ...r, ...updated } : r))); this.toast.success('Reply saved.'); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }
}
