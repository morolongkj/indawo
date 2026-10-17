import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../core/services/api.service';
import { ToastService } from '../core/services/toast.service';
import { errorMessage } from '../shared/utils/form-errors';

interface TemplateRow { event_key: string; label: string; audience: string; variables: string[]; default: { subject: string; body: string }; overrides: { channel: string; subject: string | null; body: string; active: number }[]; }
interface Settings { disabled_events: string[]; customer_channels: string[]; staff_email: boolean; channels: { key: string; configured: boolean }[]; }

/** Which events notify whom, channel availability, and branded email templates. */
@Component({
  selector: 'app-notification-settings',
  imports: [FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (settings(); as s) {
      <div class="card mb-3">
        <div class="card-header">Channels</div>
        <div class="card-body">
          <div class="d-flex flex-wrap gap-2 mb-3">@for (c of s.channels; track c.key) { <span class="badge badge-soft" [class.bg-success]="c.configured" [class.bg-secondary]="!c.configured">{{ c.key.replace('_', '-') }} · {{ c.configured ? 'ready' : 'not configured' }}</span> }</div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="ce" [checked]="s.customer_channels.includes('email')" (change)="toggleChannel('email')" /><label class="form-check-label" for="ce">Email customers</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="ci" [checked]="s.customer_channels.includes('in_app')" (change)="toggleChannel('in_app')" /><label class="form-check-label" for="ci">Show notifications in the customer portal</label></div>
          <div class="form-check"><input class="form-check-input" type="checkbox" id="se" [(ngModel)]="s.staff_email" /><label class="form-check-label" for="se">Also email staff (in-app notifications are always on)</label></div>
          <p class="small text-muted-2 mt-2 mb-0">SMS, push and WhatsApp providers can be connected later; messages are skipped (and logged) until then.</p>
        </div>
      </div>
      <div class="card">
        <div class="card-header">Events &amp; templates</div>
        <div class="list-group list-group-flush">
          @for (t of templates(); track t.event_key) {
            <div class="list-group-item">
              <div class="d-flex justify-content-between align-items-center gap-2">
                <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" [id]="'ev-' + t.event_key" [checked]="!s.disabled_events.includes(t.event_key)" (change)="toggleEvent(t.event_key)" /><label class="form-check-label" [for]="'ev-' + t.event_key">{{ t.label }} <small class="text-muted-2">· {{ t.audience }}</small></label></div>
                <button class="btn btn-sm btn-link" (click)="edit(t)">{{ editing() === t.event_key ? 'Close' : 'Edit email' }}</button>
              </div>
              @if (editing() === t.event_key) {
                <div class="mt-2">
                  <input class="form-control form-control-sm mb-2" [(ngModel)]="draft.subject" aria-label="Subject" />
                  <textarea class="form-control form-control-sm" rows="5" [(ngModel)]="draft.body" aria-label="Body"></textarea>
                  <div class="small text-muted-2 mt-1">Variables: @for (v of t.variables; track v) { <code class="me-1">{{ '{{' + v + '}}' }}</code> } — values are always escaped.</div>
                  <button class="btn btn-sm btn-primary mt-2" (click)="saveTemplate(t)">Save template</button>
                </div>
              }
            </div>
          }
        </div>
      </div>
      <div class="text-end mt-3"><button class="btn btn-primary" [disabled]="saving()" (click)="save()">Save notification settings</button></div>
    } @else { <div class="py-5 text-center"><span class="spinner-border text-primary"></span></div> }
  `,
})
export class NotificationSettingsPage {
  private readonly api = inject(ApiService);
  private readonly toast = inject(ToastService);
  protected readonly settings = signal<Settings | null>(null);
  protected readonly templates = signal<TemplateRow[]>([]);
  protected readonly editing = signal('');
  protected readonly saving = signal(false);
  protected draft = { subject: '', body: '' };

  constructor() {
    this.api.get<Settings>('notifications/settings').subscribe({ next: (s) => this.settings.set({ ...s }), error: (e) => this.toast.error(errorMessage(e)) });
    this.api.get<TemplateRow[]>('notifications/templates').subscribe({ next: (t) => this.templates.set(t) });
  }

  protected toggleEvent(key: string): void {
    this.settings.update((s) => s && { ...s, disabled_events: s.disabled_events.includes(key) ? s.disabled_events.filter((k) => k !== key) : [...s.disabled_events, key] });
  }

  protected toggleChannel(key: string): void {
    this.settings.update((s) => s && { ...s, customer_channels: s.customer_channels.includes(key) ? s.customer_channels.filter((k) => k !== key) : [...s.customer_channels, key] });
  }

  protected edit(t: TemplateRow): void {
    if (this.editing() === t.event_key) { this.editing.set(''); return; }
    const override = t.overrides.find((o) => o.channel === 'email');
    this.draft = { subject: override?.subject ?? t.default.subject, body: override?.body ?? t.default.body };
    this.editing.set(t.event_key);
  }

  protected saveTemplate(t: TemplateRow): void {
    this.api.put('notifications/templates', { event_key: t.event_key, channel: 'email', ...this.draft, active: true }).subscribe({
      next: () => { this.toast.success('Template saved.'); this.editing.set(''); this.api.get<TemplateRow[]>('notifications/templates').subscribe({ next: (r) => this.templates.set(r) }); },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  protected save(): void {
    const s = this.settings();
    if (!s) return;
    this.saving.set(true);
    this.api.put('notifications/settings', { disabled_events: s.disabled_events, customer_channels: s.customer_channels, staff_email: s.staff_email }).subscribe({
      next: () => { this.saving.set(false); this.toast.success('Notification settings saved.'); },
      error: (e) => { this.saving.set(false); this.toast.error(errorMessage(e)); },
    });
  }
}
