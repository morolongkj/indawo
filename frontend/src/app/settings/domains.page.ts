import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/services/api.service';
import { FeatureService } from '../core/services/feature.service';
import { ToastService } from '../core/services/toast.service';
import { ConfirmService } from '../shared/components/confirm-dialog.component';
import { errorMessage } from '../shared/utils/form-errors';

export interface CustomDomain {
  id: string; domain: string; status: 'pending' | 'verified' | 'failed'; is_primary: boolean; verified_at: string | null;
  last_checked_at: string | null; failure_reason: string | null; url: string; cname_ok: boolean | null;
  dns: { txt: { name: string; value: string }; cname: { name: string; value: string } | null };
}
export interface DomainList { domains: CustomDomain[]; cname_target: string | null; limit: number; }

/** Custom domains for the public pages and customer portal, verified through DNS. */
@Component({
  selector: 'app-domains-settings',
  imports: [DatePipe, FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="card mb-3">
      <div class="card-header">Custom domains</div>
      <div class="card-body">
        <p class="text-muted-2 small mb-3">Serve your booking page, events and customer portal from your own domain, such as <code>bookings.yourlodge.co.ls</code>. Emailed portal links use your primary domain once it is verified.</p>
        @if (!enabled) { <div class="alert alert-info small mb-0">Custom domains are not included in your current plan.</div> }
        @else {
          <form class="d-flex flex-wrap gap-2" (ngSubmit)="add()">
            <input class="form-control" style="max-width: 360px" name="domain" [(ngModel)]="domain" placeholder="bookings.example.com" aria-label="Domain" autocomplete="off" />
            <button class="btn btn-primary" [disabled]="busy() || !domain.trim()">Add domain</button>
          </form>
        }
      </div>
    </div>

    @if (loading()) { <div class="card"><div class="card-body"><span class="skeleton mb-3"></span><span class="skeleton"></span></div></div> }
    @else {
      @for (d of list()?.domains ?? []; track d.id) {
        <div class="card mb-3">
          <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <strong>{{ d.domain }}</strong>
            @switch (d.status) {
              @case ('verified') { <span class="badge badge-soft bg-success">Verified</span> }
              @case ('failed') { <span class="badge badge-soft bg-danger">Not verified</span> }
              @default { <span class="badge badge-soft bg-warning">Pending</span> }
            }
            @if (d.is_primary) { <span class="badge badge-soft bg-primary">Primary</span> }
            <div class="ms-auto d-flex gap-2">
              @if (d.status === 'verified' && !d.is_primary) { <button class="btn btn-sm btn-outline-primary" [disabled]="busy()" (click)="primary(d)">Make primary</button> }
              @if (d.status === 'verified') { <a class="btn btn-sm btn-light" [href]="d.url" target="_blank" rel="noopener">Open</a> }
              <button class="btn btn-sm btn-outline-secondary" [disabled]="busy()" (click)="verify(d)">Check DNS</button>
              <button class="btn btn-sm btn-link text-danger" [disabled]="busy()" (click)="remove(d)" [attr.aria-label]="'Remove ' + d.domain"><i class="bi bi-trash"></i></button>
            </div>
          </div>
          <div class="card-body">
            @if (d.failure_reason && d.status !== 'verified') { <div class="alert alert-warning small">{{ d.failure_reason }}</div> }
            @if (d.status !== 'verified') { <p class="small mb-2">Add these records at your DNS provider, then choose <strong>Check DNS</strong>:</p> }
            <div class="table-responsive"><table class="table table-sm small mb-2"><thead><tr><th>Type</th><th>Name</th><th>Value</th><th></th></tr></thead><tbody>
              <tr><td>TXT</td><td><code>{{ d.dns.txt.name }}</code></td><td><code>{{ d.dns.txt.value }}</code></td><td>@if (d.status === 'verified') { <i class="bi bi-check-circle-fill text-success" title="Verified"></i> }</td></tr>
              @if (d.dns.cname; as cname) { <tr><td>CNAME</td><td><code>{{ cname.name }}</code></td><td><code>{{ cname.value }}</code></td><td>@if (d.cname_ok === true) { <i class="bi bi-check-circle-fill text-success" title="Pointing to Indawo"></i> } @else if (d.cname_ok === false) { <i class="bi bi-exclamation-circle text-warning" title="Not pointing to Indawo yet"></i> }</td></tr> }
            </tbody></table></div>
            @if (d.last_checked_at) { <small class="text-muted-2">Last checked {{ d.last_checked_at | date: 'medium' }}</small> }
          </div>
        </div>
      } @empty { <div class="card"><div class="card-body text-muted-2 small text-center">No custom domains yet.</div></div> }
    }
  `,
})
export class DomainsSettingsPage {
  private readonly api = inject(ApiService); private readonly toast = inject(ToastService); private readonly confirm = inject(ConfirmService);
  protected readonly enabled = inject(FeatureService).isEnabled('custom_domains');
  protected readonly list = signal<DomainList | null>(null); protected readonly loading = signal(true); protected readonly busy = signal(false);
  protected domain = '';

  constructor() { this.load(); }

  private load(): void { this.api.get<DomainList>('organisation/domains').subscribe({ next: (list) => { this.list.set(list); this.loading.set(false); }, error: (err) => { this.loading.set(false); this.toast.error(errorMessage(err)); } }); }

  protected add(): void {
    this.busy.set(true);
    this.api.post<CustomDomain>('organisation/domains', { domain: this.domain.trim() }).subscribe({
      next: () => { this.busy.set(false); this.domain = ''; this.toast.success('Domain added. Create the DNS records below.'); this.load(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected verify(d: CustomDomain): void {
    this.busy.set(true);
    this.api.post<CustomDomain>(`organisation/domains/${d.id}/verify`).subscribe({
      next: (result) => { this.busy.set(false); result.status === 'verified' ? this.toast.success(`${d.domain} is verified.`) : this.toast.error(result.failure_reason ?? 'Not verified yet.'); this.load(); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  protected primary(d: CustomDomain): void {
    this.busy.set(true);
    this.api.post<DomainList>(`organisation/domains/${d.id}/primary`).subscribe({ next: (list) => { this.busy.set(false); this.list.set(list); this.toast.success(`${d.domain} is now your primary domain.`); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }

  protected async remove(d: CustomDomain): Promise<void> {
    if (!(await this.confirm.ask({ title: 'Remove domain?', message: `${d.domain} will stop showing your pages. Links already sent with this domain will no longer work.`, confirmLabel: 'Remove', danger: true }))) return;
    this.busy.set(true);
    this.api.delete(`organisation/domains/${d.id}`).subscribe({ next: () => { this.busy.set(false); this.toast.success('Domain removed.'); this.load(); }, error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); } });
  }
}
