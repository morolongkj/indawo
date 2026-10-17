import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

const TONES: Record<string, string> = {
  active: 'success',
  enabled: 'success',
  trialing: 'info',
  trial: 'info',
  paid: 'success',
  past_due: 'warning',
  pending: 'warning',
  planned: 'secondary',
  suspended: 'danger',
  blocked: 'danger',
  disabled: 'secondary',
  cancelled: 'secondary',
  inactive: 'secondary',
  expired: 'danger',
  maintenance: 'warning',
  clean: 'info',
  dirty: 'danger',
  cleaning: 'primary',
  needs_inspection: 'warning',
  inspected: 'success',
  out_of_service: 'dark',
  assigned: 'info',
  in_progress: 'primary',
  completed: 'warning',
  urgent: 'danger',
  high: 'warning',
  normal: 'info',
  low: 'secondary',
  // commercial / finance
  draft: 'secondary',
  sent: 'info',
  viewed: 'info',
  accepted: 'success',
  rejected: 'danger',
  converted: 'primary',
  issued: 'info',
  partially_paid: 'warning',
  overdue: 'danger',
  refunded: 'secondary',
  partially_refunded: 'warning',
  awaiting_review: 'warning',
  awaiting_payment: 'warning',
  quotation_sent: 'info',
  failed: 'danger',
  unpaid: 'warning',
  waived: 'secondary',
  // bookings / events / tickets
  confirmed: 'success',
  checked_in: 'success',
  checked_out: 'secondary',
  no_show: 'danger',
  reserved: 'warning',
  published: 'info',
  registration_open: 'success',
  sold_out: 'warning',
  registered: 'info',
  valid: 'success',
  already_used: 'warning',
  invalid: 'danger',
  wrong_event: 'danger',
  not_paid: 'warning',
  // catering / operations
  in_preparation: 'primary',
  preparing: 'primary',
  ready: 'info',
  served: 'success',
  // marketplace
  earned: 'success',
  settled: 'primary',
  reversed: 'secondary',
  scheduled: 'info',
  paused: 'secondary',
  queued: 'warning',
  skipped: 'secondary',
};

@Component({
  selector: 'app-status-badge',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `<span class="badge badge-soft bg-{{ tone() }}">{{ label() }}</span>`,
})
export class StatusBadgeComponent {
  readonly status = input.required<string>();
  readonly text = input<string>('');
  protected readonly tone = computed(() => TONES[this.status()] ?? 'secondary');
  protected readonly label = computed(
    () =>
      this.text() ||
      this.status()
        .replace(/_/g, ' ')
        .replace(/^\w/, (c) => c.toUpperCase()),
  );
}
