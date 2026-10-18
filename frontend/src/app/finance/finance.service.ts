import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ListQuery, Page } from '../core/models/api.models';
import { ApiService } from '../core/services/api.service';
import { Customer } from '../customers/customers.service';

export type ItemType = 'resource' | 'accommodation' | 'venue' | 'catering' | 'package' | 'extra' | 'equipment' | 'service' | 'ticket' | 'custom';
export interface LineInput {
  item_type: ItemType;
  description: string;
  detail?: string | null;
  quantity: number;
  unit_price: number;
  discount?: number;
  tax_rate?: number | null;
  reference_id?: string | null;
}
export interface Line extends LineInput {
  id: string;
  unit: string | null;
  tax: number;
  subtotal: number;
  total: number;
  reference_type: string | null;
}
export type QuotationStatus = 'draft' | 'sent' | 'viewed' | 'accepted' | 'rejected' | 'expired' | 'converted' | 'cancelled';
export interface QuotationVersion { id: string; version: number; subtotal: number; tax_total: number; total: number; valid_until: string | null; change_note: string | null; created_at: string; }
export interface Quotation {
  id: string; quotation_number: string; title: string; status: QuotationStatus; current_version: number; currency: string;
  customer_id: string; booking_id: string | null; event_id: string | null; branch_id: string; invoice_id: string | null;
  issue_date: string | null; valid_until: string | null; subtotal: number; discount_total: number; tax_total: number; total: number;
  notes: string | null; terms: string | null; sent_at: string | null; accepted_at: string | null; accepted_by: string | null;
  rejection_reason: string | null; is_expired: boolean; customer: Customer | null; items?: Line[]; versions?: QuotationVersion[];
}
export interface QuotationInput { customer_id?: string; booking_id?: string | null; title?: string; valid_until?: string | null; notes?: string; terms?: string; include_booking_lines?: boolean; items?: LineInput[]; }
export type InvoiceStatus = 'draft' | 'issued' | 'partially_paid' | 'paid' | 'overdue' | 'cancelled' | 'refunded';
export interface CreditNote { id: string; credit_note_number: string; amount: number; reason: string; issued_at: string; }
export interface Invoice {
  id: string; invoice_number: string | null; status: InvoiceStatus; currency: string; customer_id: string; booking_id: string | null;
  quotation_id: string | null; source_type: string | null; issue_date: string | null; due_date: string | null; subtotal: number;
  discount_total: number; tax_total: number; total: number; deposit_amount: number; amount_paid: number; amount_refunded: number;
  amount_credited: number; balance_due: number; deposit_paid: boolean; deposit_outstanding: number; notes: string | null; terms: string | null;
  customer: Customer | null; items?: Line[]; credit_notes?: CreditNote[];
}
export type PaymentStatus = 'pending' | 'awaiting_review' | 'completed' | 'rejected' | 'failed' | 'cancelled' | 'partially_refunded' | 'refunded';
export interface Refund { id: string; refund_number: string; amount: number; reason: string; status: string; created_at: string; }
export interface Payment {
  id: string; payment_number: string; provider: string; provider_label: string; status: PaymentStatus; amount: number; amount_allocated: number;
  amount_refunded: number; currency: string; channel: string; external_reference: string | null; received_at: string | null; has_proof: boolean;
  proof_name: string | null; rejection_reason: string | null; notes: string | null; created_at: string; customer: Customer | null;
  invoice: { id: string; invoice_number: string; total: number; balance_due: number; status: InvoiceStatus } | null;
  receipt: { id: string; receipt_number: string } | null; refunds?: Refund[];
}
export interface PaymentMethod { key: string; label: string; capabilities: { customer_initiated: boolean; requires_proof: boolean; online: boolean; refunds: boolean }; }
export interface FinanceSummary {
  currency: string;
  outstanding: number; outstanding_count: number;
  overdue: number; overdue_count: number; oldest_overdue_days: number | null;
  issued_this_month: number; issued_this_month_count: number; issued_last_month_to_date: number;
  /** Null when the Payments module is off. */
  collected_this_month: number | null;
  open_quotations: number; open_quotation_value: number; quotations_expiring_soon: number;
  draft_invoices: number;
}
export interface FinanceSettings {
  deposit_policy: 'none' | 'resource' | 'fixed' | 'percentage' | 'full'; deposit_value: number; payment_terms_days: number; default_tax_rate: number;
  tax_label: string; prices_include_tax: boolean; quotation_validity_days: number; confirm_booking_on_deposit: boolean;
  auto_invoice_on_quotation_acceptance: boolean; quotation_terms: string; invoice_terms: string; invoice_footer: string;
}
export interface PaymentSettings {
  enabled_providers: string[]; customer_providers: string[]; max_proof_kb: number;
  bank_details: { bank_name?: string; account_name?: string; account_number?: string; branch_code?: string; swift_code?: string };
}

@Injectable({ providedIn: 'root' })
export class FinanceService {
  private readonly api = inject(ApiService);

  summary(): Observable<FinanceSummary> { return this.api.get('finance/summary'); }

  quotations(query: ListQuery = {}): Observable<Page<Quotation>> { return this.api.page('finance/quotations', query); }
  quotation(id: string): Observable<Quotation> { return this.api.get(`finance/quotations/${id}`); }
  createQuotation(input: QuotationInput): Observable<Quotation> { return this.api.post('finance/quotations', input); }
  updateQuotation(id: string, input: QuotationInput): Observable<Quotation> { return this.api.put(`finance/quotations/${id}`, input); }
  quotationAction(id: string, action: 'send' | 'revise' | 'accept' | 'reject' | 'cancel', body: object = {}): Observable<Quotation> { return this.api.post(`finance/quotations/${id}/${action}`, body); }
  convertQuotation(id: string, to: 'invoice' | 'booking'): Observable<unknown> { return this.api.post(`finance/quotations/${id}/convert-to-${to}`); }
  quotationPdf(q: Quotation): Observable<void> { return this.api.download(`finance/quotations/${q.id}/pdf`, `${q.quotation_number}.pdf`); }

  invoices(query: ListQuery = {}): Observable<Page<Invoice>> { return this.api.page('finance/invoices', query); }
  invoice(id: string): Observable<Invoice> { return this.api.get(`finance/invoices/${id}`); }
  createInvoice(input: { customer_id: string; booking_id?: string | null; due_date?: string | null; notes?: string; items: LineInput[] }): Observable<Invoice> { return this.api.post('finance/invoices', input); }
  updateInvoice(id: string, input: object): Observable<Invoice> { return this.api.put(`finance/invoices/${id}`, input); }
  issueInvoice(id: string): Observable<Invoice> { return this.api.post(`finance/invoices/${id}/issue`); }
  cancelInvoice(id: string, reason: string): Observable<Invoice> { return this.api.post(`finance/invoices/${id}/cancel`, { reason }); }
  invoiceFromBooking(bookingId: string): Observable<Invoice> { return this.api.post(`finance/invoices/from-booking/${bookingId}`); }
  creditNote(id: string, amount: number, reason: string): Observable<CreditNote> { return this.api.post(`finance/invoices/${id}/credit-notes`, { amount, reason }); }
  invoicePdf(i: Invoice): Observable<void> { return this.api.download(`finance/invoices/${i.id}/pdf`, `${i.invoice_number ?? 'draft-invoice'}.pdf`); }

  payments(query: ListQuery = {}): Observable<Page<Payment>> { return this.api.page('payments', query); }
  payment(id: string): Observable<Payment> { return this.api.get(`payments/${id}`); }
  methods(): Observable<PaymentMethod[]> { return this.api.get('payments/methods'); }
  recordPayment(input: { provider: string; invoice_id?: string; customer_id?: string; amount: number; external_reference?: string; received_at?: string; notes?: string; idempotency_key?: string }): Observable<Payment> { return this.api.post('payments', input); }
  approvePayment(id: string): Observable<Payment> { return this.api.post(`payments/${id}/approve`); }
  rejectPayment(id: string, reason: string): Observable<Payment> { return this.api.post(`payments/${id}/reject`, { reason }); }
  refundPayment(id: string, amount: number, reason: string, idempotencyKey: string): Observable<Refund> { return this.api.post(`payments/${id}/refund`, { amount, reason, idempotency_key: idempotencyKey }); }
  uploadProof(id: string, file: File): Observable<Payment> { const form = new FormData(); form.append('proof', file); return this.api.upload(`payments/${id}/proof`, form); }
  proof(p: Payment): Observable<void> { return this.api.download(`payments/${p.id}/proof`, p.proof_name ?? `${p.payment_number}-proof`); }
  receiptPdf(receipt: { id: string; receipt_number: string }): Observable<void> { return this.api.download(`payments/receipts/${receipt.id}/pdf`, `${receipt.receipt_number}.pdf`); }

  financeSettings(): Observable<FinanceSettings> { return this.api.get('finance/settings'); }
  saveFinanceSettings(input: Partial<FinanceSettings>): Observable<FinanceSettings> { return this.api.put('finance/settings', input); }
  paymentSettings(): Observable<PaymentSettings> { return this.api.get('payments/settings'); }
  savePaymentSettings(input: Partial<PaymentSettings>): Observable<PaymentSettings> { return this.api.put('payments/settings', input); }
}

/** Client-side preview of line maths (the server recomputes and is authoritative). */
export function previewLine(line: LineInput, defaultTaxRate: number, inclusive: boolean): { net: number; tax: number; total: number } {
  const gross = Math.round((line.unit_price || 0) * 100 * (line.quantity || 0));
  const net = gross - Math.round((line.discount || 0) * 100);
  const rate = line.tax_rate ?? defaultTaxRate;
  const tax = inclusive ? net - Math.round(net / (1 + rate / 100)) : Math.round((net * rate) / 100);
  return { net: net / 100, tax: tax / 100, total: (inclusive ? net : net + tax) / 100 };
}

/** Stable random key so retried submissions are not recorded twice. */
export function idempotencyKey(prefix: string): string {
  return `${prefix}-${crypto.randomUUID()}`;
}
