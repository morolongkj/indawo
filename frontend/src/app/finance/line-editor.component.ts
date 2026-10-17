import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, input, model } from '@angular/core';
import { ItemType, LineInput, previewLine } from './finance.service';

const TYPES: { value: ItemType; label: string }[] = [
  { value: 'custom', label: 'Custom' }, { value: 'venue', label: 'Venue' }, { value: 'accommodation', label: 'Accommodation' },
  { value: 'catering', label: 'Catering' }, { value: 'equipment', label: 'Equipment' }, { value: 'service', label: 'Service' },
  { value: 'extra', label: 'Extra' }, { value: 'package', label: 'Package' },
];

/**
 * Editable commercial lines with a live preview. Totals shown here are a
 * convenience — the API recomputes every amount (and prices package lines
 * itself) when the document is saved.
 */
@Component({
  selector: 'app-line-editor',
  imports: [DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="table-responsive border rounded">
      <table class="table in-lines align-middle mb-0">
        <thead><tr><th style="min-width: 220px">Description</th><th class="in-hide-mobile">Type</th><th style="width: 90px">Qty</th><th style="width: 120px">Unit price</th><th class="in-hide-mobile" style="width: 110px">Discount</th><th class="in-hide-mobile" style="width: 90px">Tax %</th><th class="text-end">Total</th>@if (!readonly()) {<th></th>}</tr></thead>
        <tbody>
          @for (line of lines(); track $index; let i = $index) {
            <tr>
              @if (readonly()) {
                <td><span class="fw-medium">{{ line.description }}</span>@if (line.detail) {<small class="d-block text-muted-2">{{ line.detail }}</small>}</td>
                <td class="in-hide-mobile text-capitalize">{{ line.item_type }}</td><td>{{ line.quantity }}</td><td>{{ line.unit_price | number: '1.2-2' }}</td>
                <td class="in-hide-mobile">{{ (line.discount ?? 0) | number: '1.2-2' }}</td><td class="in-hide-mobile">{{ line.tax_rate ?? defaultTaxRate() }}</td>
              } @else {
                <td><input class="form-control form-control-sm" [value]="line.description" (input)="patch(i, { description: $any($event.target).value })" placeholder="e.g. Main hall hire" aria-label="Description" />
                  @if (line.detail) {<small class="d-block text-muted-2 mt-1">{{ line.detail }}</small>}</td>
                <td class="in-hide-mobile"><select class="form-select form-select-sm" [value]="line.item_type" (change)="patch(i, { item_type: $any($event.target).value })" aria-label="Type">@for (t of types; track t.value) {<option [value]="t.value">{{ t.label }}</option>}</select></td>
                <td><input type="number" min="0.01" step="0.01" class="form-control form-control-sm" [value]="line.quantity" (input)="patch(i, { quantity: +$any($event.target).value })" aria-label="Quantity" /></td>
                <td><input type="number" min="0" step="0.01" class="form-control form-control-sm" [value]="line.unit_price" [disabled]="line.item_type === 'package'" (input)="patch(i, { unit_price: +$any($event.target).value })" aria-label="Unit price" /></td>
                <td class="in-hide-mobile"><input type="number" min="0" step="0.01" class="form-control form-control-sm" [value]="line.discount ?? 0" (input)="patch(i, { discount: +$any($event.target).value })" aria-label="Discount" /></td>
                <td class="in-hide-mobile"><input type="number" min="0" max="100" step="0.01" class="form-control form-control-sm" [value]="line.tax_rate ?? ''" [placeholder]="'' + defaultTaxRate()" (input)="patch(i, { tax_rate: $any($event.target).value === '' ? null : +$any($event.target).value })" aria-label="Tax rate" /></td>
              }
              <td class="text-end text-nowrap">{{ preview()[i].total | number: '1.2-2' }}</td>
              @if (!readonly()) {<td class="text-end"><button type="button" class="btn btn-sm btn-link text-danger" (click)="remove(i)" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></td>}
            </tr>
          } @empty {
            <tr><td colspan="8" class="text-center text-muted-2 py-4">No lines yet.</td></tr>
          }
        </tbody>
      </table>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mt-3">
      @if (!readonly()) {<button type="button" class="btn btn-sm btn-outline-primary btn-icon" (click)="add()"><i class="bi bi-plus-lg"></i>Add line</button>} @else {<span></span>}
      <div class="in-totals small">
        <div><span class="text-muted-2">Subtotal</span><span>{{ currency() }} {{ totals().net | number: '1.2-2' }}</span></div>
        <div><span class="text-muted-2">Tax</span><span>{{ currency() }} {{ totals().tax | number: '1.2-2' }}</span></div>
        <div class="grand"><span>Total</span><span>{{ currency() }} {{ totals().total | number: '1.2-2' }}</span></div>
      </div>
    </div>
  `,
})
export class LineEditorComponent {
  readonly lines = model<LineInput[]>([]);
  readonly currency = input('LSL');
  readonly readonly = input(false);
  readonly defaultTaxRate = input(0);
  readonly inclusive = input(false);
  protected readonly types = TYPES;

  protected readonly preview = computed(() => this.lines().map((l) => previewLine(l, this.defaultTaxRate(), this.inclusive())));
  protected readonly totals = computed(() => this.preview().reduce((t, p) => ({ net: t.net + p.net, tax: t.tax + p.tax, total: t.total + p.total }), { net: 0, tax: 0, total: 0 }));

  protected add(): void { this.lines.update((lines) => [...lines, { item_type: 'custom', description: '', quantity: 1, unit_price: 0, discount: 0, tax_rate: null }]); }
  protected remove(index: number): void { this.lines.update((lines) => lines.filter((_, i) => i !== index)); }
  protected patch(index: number, change: Partial<LineInput>): void { this.lines.update((lines) => lines.map((l, i) => (i === index ? { ...l, ...change } : l))); }
}
