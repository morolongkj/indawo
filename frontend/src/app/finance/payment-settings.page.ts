import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ToastService } from '../core/services/toast.service';
import { errorMessage } from '../shared/utils/form-errors';
import { FinanceService, PaymentSettings } from './finance.service';

const METHODS = [
  { key: 'cash', label: 'Cash', online: false },
  { key: 'bank_transfer', label: 'Bank transfer (EFT)', online: true },
  { key: 'manual', label: 'Other manual payment (card machine, mobile money)', online: true },
];

/** Which payment methods staff and customers can use, and the bank details shown to customers. */
@Component({
  selector: 'app-payment-settings',
  imports: [FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (model(); as m) {
      <form class="card" (ngSubmit)="save()">
        <div class="card-header">Payment methods</div>
        <div class="card-body">
          <div class="table-responsive"><table class="table"><thead><tr><th>Method</th><th class="text-center">Staff can record</th><th class="text-center">Customers can pay online</th></tr></thead><tbody>
            @for (method of methods; track method.key) {
              <tr><td>{{ method.label }}</td>
                <td class="text-center"><input class="form-check-input" type="checkbox" [checked]="m.enabled_providers.includes(method.key)" (change)="toggle('enabled_providers', method.key)" [attr.aria-label]="'Enable ' + method.label" /></td>
                <td class="text-center">@if (method.online) {<input class="form-check-input" type="checkbox" [checked]="m.customer_providers.includes(method.key)" [disabled]="!m.enabled_providers.includes(method.key)" (change)="toggle('customer_providers', method.key)" [attr.aria-label]="'Allow customers to use ' + method.label" />} @else {<span class="text-muted-2">—</span>}</td></tr>
            }
          </tbody></table></div>
          <p class="small text-muted-2 mt-2 mb-0">Online gateways (M-Pesa, EcoCash, card) plug in through the payment provider interface and will appear here once configured.</p>
        </div>
        <div class="card-header border-top">Bank details shown to customers</div>
        <div class="card-body row g-3">
          <div class="col-md-6"><label class="form-label" for="bn">Bank</label><input id="bn" class="form-control" name="bank_name" [(ngModel)]="m.bank_details.bank_name" /></div>
          <div class="col-md-6"><label class="form-label" for="an">Account name</label><input id="an" class="form-control" name="account_name" [(ngModel)]="m.bank_details.account_name" /></div>
          <div class="col-md-4"><label class="form-label" for="ac">Account number</label><input id="ac" class="form-control" name="account_number" [(ngModel)]="m.bank_details.account_number" /></div>
          <div class="col-md-4"><label class="form-label" for="bc">Branch code</label><input id="bc" class="form-control" name="branch_code" [(ngModel)]="m.bank_details.branch_code" /></div>
          <div class="col-md-4"><label class="form-label" for="sw">SWIFT</label><input id="sw" class="form-control" name="swift_code" [(ngModel)]="m.bank_details.swift_code" /></div>
          <div class="col-md-4"><label class="form-label" for="mx">Max proof size (KB)</label><input id="mx" type="number" min="256" max="20480" class="form-control" name="max_proof_kb" [(ngModel)]="m.max_proof_kb" /></div>
        </div>
        <div class="card-footer bg-white text-end"><button class="btn btn-primary" [disabled]="saving()">Save payment settings</button></div>
      </form>
    } @else { <div class="py-5 text-center"><span class="spinner-border text-primary"></span></div> }
  `,
})
export class PaymentSettingsPage {
  private readonly finance = inject(FinanceService);
  private readonly toast = inject(ToastService);
  protected readonly methods = METHODS;
  protected readonly model = signal<PaymentSettings | null>(null);
  protected readonly saving = signal(false);

  constructor() {
    this.finance.paymentSettings().subscribe({ next: (s) => this.model.set({ ...s, bank_details: { ...(s.bank_details ?? {}) } }), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected toggle(list: 'enabled_providers' | 'customer_providers', key: string): void {
    this.model.update((m) => {
      if (!m) return m;
      const values = m[list].includes(key) ? m[list].filter((k) => k !== key) : [...m[list], key];
      const next = { ...m, [list]: values };
      return { ...next, customer_providers: next.customer_providers.filter((k) => next.enabled_providers.includes(k)) };
    });
  }

  protected save(): void {
    const m = this.model();
    if (!m) return;
    this.saving.set(true);
    this.finance.savePaymentSettings(m).subscribe({
      next: (s) => { this.saving.set(false); this.model.set({ ...s, bank_details: { ...(s.bank_details ?? {}) } }); this.toast.success('Payment settings saved.'); },
      error: (err) => { this.saving.set(false); this.toast.error(errorMessage(err)); },
    });
  }
}
