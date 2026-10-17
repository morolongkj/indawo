import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ToastService } from '../core/services/toast.service';
import { errorMessage } from '../shared/utils/form-errors';
import { FinanceService, FinanceSettings } from './finance.service';

/** Deposit policy, tax and document defaults for quotations and invoices. */
@Component({
  selector: 'app-finance-settings',
  imports: [FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (model(); as m) {
      <form class="card" (ngSubmit)="save()">
        <div class="card-header">Deposits &amp; payment terms</div>
        <div class="card-body row g-3">
          <div class="col-md-6"><label class="form-label" for="dp">Deposit policy</label>
            <select id="dp" class="form-select" name="deposit_policy" [(ngModel)]="m.deposit_policy">
              <option value="none">No deposit</option><option value="percentage">Percentage of total</option><option value="fixed">Fixed amount</option>
              <option value="resource">Use each resource's own deposit</option><option value="full">Full payment required</option>
            </select></div>
          @if (m.deposit_policy === 'percentage' || m.deposit_policy === 'fixed') {
            <div class="col-md-3"><label class="form-label" for="dv">{{ m.deposit_policy === 'percentage' ? 'Deposit %' : 'Deposit amount' }}</label><input id="dv" type="number" min="0" step="0.01" class="form-control" name="deposit_value" [(ngModel)]="m.deposit_value" /></div>
          }
          <div class="col-md-3"><label class="form-label" for="terms">Payment terms (days)</label><input id="terms" type="number" min="0" max="365" class="form-control" name="payment_terms_days" [(ngModel)]="m.payment_terms_days" /></div>
          <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="auto" name="confirm" [(ngModel)]="m.confirm_booking_on_deposit" /><label class="form-check-label" for="auto">Confirm bookings automatically once the deposit is paid</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" id="inv" name="auto_inv" [(ngModel)]="m.auto_invoice_on_quotation_acceptance" /><label class="form-check-label" for="inv">Create the invoice automatically when a quotation is accepted</label></div></div>
          <p class="small text-muted-2 mb-0">Example: a M20,000 booking with a 50% deposit needs M10,000 before it confirms; the M10,000 balance is due by the invoice due date.</p>
        </div>
        <div class="card-header border-top">Tax</div>
        <div class="card-body row g-3">
          <div class="col-md-4"><label class="form-label" for="tl">Tax label</label><input id="tl" class="form-control" name="tax_label" [(ngModel)]="m.tax_label" /></div>
          <div class="col-md-4"><label class="form-label" for="tr">Default tax rate %</label><input id="tr" type="number" min="0" max="100" step="0.01" class="form-control" name="default_tax_rate" [(ngModel)]="m.default_tax_rate" /></div>
          <div class="col-md-4 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="incl" name="incl" [(ngModel)]="m.prices_include_tax" /><label class="form-check-label" for="incl">Prices include tax</label></div></div>
        </div>
        <div class="card-header border-top">Documents</div>
        <div class="card-body row g-3">
          <div class="col-md-4"><label class="form-label" for="qv">Quotation validity (days)</label><input id="qv" type="number" min="1" max="365" class="form-control" name="qv" [(ngModel)]="m.quotation_validity_days" /></div>
          <div class="col-12"><label class="form-label" for="qt">Default quotation terms</label><textarea id="qt" class="form-control" rows="3" name="qt" [(ngModel)]="m.quotation_terms"></textarea></div>
          <div class="col-12"><label class="form-label" for="it">Default invoice terms</label><textarea id="it" class="form-control" rows="3" name="it" [(ngModel)]="m.invoice_terms"></textarea></div>
          <div class="col-12"><label class="form-label" for="if">Invoice footer (e.g. bank details)</label><textarea id="if" class="form-control" rows="2" name="if" [(ngModel)]="m.invoice_footer"></textarea></div>
        </div>
        <div class="card-footer bg-white text-end"><button class="btn btn-primary" [disabled]="saving()">Save finance settings</button></div>
      </form>
    } @else { <div class="py-5 text-center"><span class="spinner-border text-primary"></span></div> }
  `,
})
export class FinanceSettingsPage {
  private readonly finance = inject(FinanceService);
  private readonly toast = inject(ToastService);
  protected readonly model = signal<FinanceSettings | null>(null);
  protected readonly saving = signal(false);

  constructor() {
    this.finance.financeSettings().subscribe({ next: (s) => this.model.set({ ...s }), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected save(): void {
    const m = this.model();
    if (!m) return;
    this.saving.set(true);
    this.finance.saveFinanceSettings(m).subscribe({
      next: (s) => { this.saving.set(false); this.model.set({ ...s }); this.toast.success('Finance settings saved.'); },
      error: (err) => { this.saving.set(false); this.toast.error(errorMessage(err)); },
    });
  }
}
