import { CurrencyPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, input, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { merge } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { errorMessage } from '../shared/utils/form-errors';

export interface OfferedPackage {
  id: string; name: string; description: string | null; package_type: string; pricing_type: 'fixed' | 'per_person' | 'per_hour' | 'per_day' | 'per_night';
  price: number; currency: string; minimum_quantity: number; components: { component_type: string; description: string; quantity: number }[];
}
interface PackageQuote { units: number; unit_label: string; total: number; currency: string; available: boolean; components: { description: string; available: boolean; reason: string | null }[]; }
interface PackageResult { booking_number: string | null; quotation_number: string | null; status: string; package: string; currency: string; total: number; portal_url: string; }

const PRICE_UNIT: Record<OfferedPackage['pricing_type'], string> = { fixed: 'per event', per_person: 'per guest', per_hour: 'per hour', per_day: 'per day', per_night: 'per night' };
const TYPE_ICON: Record<string, string> = { wedding: 'bi-heart', conference: 'bi-easel2', retreat: 'bi-tree', party: 'bi-balloon', meeting: 'bi-people', other: 'bi-box2-heart' };

/**
 * Ready-made packages (Wedding, Conference, Retreat…) configured by the
 * organisation under Settings → Booking packages and marked public. The
 * server prices each request and reserves linked venues and rooms.
 */
@Component({
  selector: 'app-storefront-packages',
  imports: [CurrencyPipe, ReactiveFormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (packages().length) {
      <section id="packages" class="packages-section" aria-labelledby="packages-title">
        <div class="section-intro">
          <div>
            <span class="eyebrow">PACKAGES</span>
            <h2 id="packages-title">Everything arranged for you</h2>
            <p>One price for the venue, catering and extras — pick a package, choose your date and guests, and we'll confirm the details.</p>
          </div>
        </div>

        @if (result(); as r) {
          <article class="pkg-done">
            <i class="bi bi-check-circle-fill"></i>
            <div>
              <h3>Your {{ r.package }} request has been sent</h3>
              <p>
                @if (r.booking_number) { Reference <strong>{{ r.booking_number }}</strong>. }
                @if (r.quotation_number) { Your quotation <strong>{{ r.quotation_number }}</strong> for {{ r.total | currency: r.currency : 'symbol-narrow' }} is ready to review and accept. }
                @else { We'll confirm your booking shortly. }
              </p>
              <a class="pkg-primary" [href]="r.portal_url">Open my booking <i class="bi bi-arrow-right"></i></a>
              <button type="button" class="pkg-link" (click)="reset()">Book another package</button>
            </div>
          </article>
        } @else {
          <div class="pkg-grid">
            @for (p of packages(); track p.id) {
              <article class="pkg-card" [class.selected]="selected()?.id === p.id">
                <div class="pkg-head">
                  <span class="pkg-icon"><i class="bi" [class]="icon(p.package_type)"></i></span>
                  <span class="pkg-type">{{ p.package_type }}</span>
                </div>
                <h3>{{ p.name }}</h3>
                @if (p.description) { <p class="pkg-desc">{{ p.description }}</p> }
                @if (p.components.length) {
                  <ul class="pkg-includes">@for (c of p.components; track $index) { <li><i class="bi bi-check2"></i>{{ c.quantity > 1 ? c.quantity + ' × ' : '' }}{{ c.description }}</li> }</ul>
                }
                <div class="pkg-foot">
                  <div class="pkg-price"><strong>{{ p.price | currency: p.currency : 'symbol-narrow' : '1.0-0' }}</strong><span>{{ unit(p) }}@if (p.pricing_type !== 'fixed' && p.minimum_quantity > 1) { · min. {{ p.minimum_quantity }} }</span></div>
                  <button type="button" class="pkg-primary" (click)="choose(p)">{{ selected()?.id === p.id ? 'Selected' : 'Book this package' }}</button>
                </div>
              </article>
            }
          </div>

          @if (selected(); as p) {
            <article class="pkg-form" [formGroup]="form">
              <div class="pkg-form-head">
                <h3>Book the {{ p.name }}</h3>
                <button type="button" class="pkg-link" (click)="selected.set(null)">Choose another</button>
              </div>
              <div class="pkg-fields">
                <label><span>From</span><input class="form-control" type="date" formControlName="start_date" [min]="today" /></label>
                <label><span>Start time</span><input class="form-control" type="time" formControlName="start_time" /></label>
                <label><span>To</span><input class="form-control" type="date" formControlName="end_date" [min]="form.controls.start_date.value || today" /></label>
                <label><span>End time</span><input class="form-control" type="time" formControlName="end_time" /></label>
                <label><span>Guests</span><input class="form-control" type="number" [min]="1" formControlName="guests" /></label>
              </div>
              <button type="button" class="pkg-secondary" [disabled]="busy()" (click)="check()">@if (busy() && !quote()) { <span class="spinner-border spinner-border-sm"></span> } Check price &amp; availability</button>

              @if (error()) { <div class="pkg-error"><i class="bi bi-exclamation-circle"></i>{{ error() }}</div> }

              @if (quote(); as q) {
                <div class="pkg-quote" [class.unavailable]="!q.available">
                  <div class="pkg-quote-total">
                    <span>{{ q.units }} {{ q.unit_label }} × {{ p.price | currency: q.currency : 'symbol-narrow' }}</span>
                    <strong>{{ q.total | currency: q.currency : 'symbol-narrow' }}</strong>
                  </div>
                  @for (c of q.components; track $index) {
                    <div class="pkg-check" [class.no]="!c.available"><i class="bi" [class.bi-check-circle-fill]="c.available" [class.bi-x-circle-fill]="!c.available"></i>{{ c.description }}@if (!c.available) { — {{ c.reason }} }</div>
                  }
                  @if (!q.available) { <p class="small mb-0">Try other dates, or contact us and we'll find an alternative.</p> }
                </div>

                @if (q.available) {
                  <div class="pkg-as" role="radiogroup" aria-label="Who is this booking for?">
                    <label [class.active]="!asOrganisation()"><input type="radio" value="individual" formControlName="booking_as" /><i class="bi bi-person"></i>Myself</label>
                    <label [class.active]="asOrganisation()"><input type="radio" value="organisation" formControlName="booking_as" /><i class="bi bi-building"></i>An organisation</label>
                  </div>
                  <div class="pkg-fields contact">
                    @if (asOrganisation()) { <label class="wide"><span>Organisation name</span><input class="form-control" formControlName="organisation_name" autocomplete="organization" /></label> }
                    <label><span>{{ asOrganisation() ? 'Contact person' : 'Full name' }}</span><input class="form-control" formControlName="name" autocomplete="name" /></label>
                    <label><span>Email</span><input class="form-control" type="email" formControlName="email" autocomplete="email" /></label>
                    <label><span>Phone</span><input class="form-control" type="tel" formControlName="phone" autocomplete="tel" /></label>
                    <label class="wide"><span>Anything we should know? <em>optional</em></span><textarea class="form-control" rows="2" formControlName="notes" maxlength="2000"></textarea></label>
                  </div>
                  <div class="pkg-submit">
                    <p><i class="bi bi-shield-lock"></i>Sending does not charge you. You'll receive a quotation to review and accept.</p>
                    <button type="button" class="pkg-primary" [disabled]="busy()" (click)="send()">@if (busy()) { <span class="spinner-border spinner-border-sm"></span> } Send package request <i class="bi bi-arrow-right"></i></button>
                  </div>
                }
              }
            </article>
          }
        }
      </section>
    }
  `,
  styles: `
    :host { display: block; }
    .packages-section { margin: 1rem 0 4rem; scroll-margin-top: 90px; }
    /* Same section heading as the rest of the booking page. */
    .section-intro { margin-bottom: 2rem; }
    .eyebrow { font-size: .69rem; font-weight: 800; letter-spacing: .16em; text-transform: uppercase; color: var(--brand-primary); }
    .section-intro h2 { font-family: Georgia, serif; font-size: clamp(2rem, 4vw, 3rem); letter-spacing: -.025em; margin: .45rem 0 .5rem; }
    .section-intro p { color: var(--muted, #66736e); margin: 0; max-width: 46rem; }
    .pkg-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 1rem; }
    .pkg-card { display: flex; flex-direction: column; gap: .5rem; padding: 1.3rem; background: #fff; border: 1px solid var(--line, #dfe5df); border-radius: 14px; }
    .pkg-card.selected { border-color: var(--brand-primary); box-shadow: 0 0 0 2px var(--brand-primary); }
    .pkg-head { display: flex; align-items: center; justify-content: space-between; }
    .pkg-icon { width: 2.4rem; height: 2.4rem; display: grid; place-items: center; border-radius: 50%; background: color-mix(in srgb, var(--brand-primary) 12%, #fff); color: var(--brand-primary); font-size: 1.1rem; }
    .pkg-type { font-size: .68rem; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; color: var(--muted, #66736e); }
    .pkg-card h3 { font-family: Georgia, serif; font-size: 1.3rem; margin: .2rem 0 0; }
    .pkg-desc { color: var(--muted, #66736e); font-size: .88rem; margin: 0; }
    .pkg-includes { list-style: none; padding: 0; margin: .3rem 0 0; display: grid; gap: .3rem; font-size: .85rem; }
    .pkg-includes i { color: #2f8a5b; margin-right: .4rem; }
    .pkg-foot { margin-top: auto; padding-top: .9rem; border-top: 1px solid var(--line, #dfe5df); display: flex; align-items: flex-end; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
    .pkg-price strong { display: block; font-family: Georgia, serif; font-size: 1.45rem; color: var(--brand-primary); line-height: 1.1; }
    .pkg-price span { font-size: .75rem; color: var(--muted, #66736e); }
    .pkg-primary, .pkg-secondary { display: inline-flex; align-items: center; gap: .4rem; border-radius: 999px; padding: .6rem 1.1rem; font-weight: 700; font-size: .85rem; text-decoration: none; }
    .pkg-primary { border: 0; background: var(--brand-primary); color: var(--brand-on-primary, #fff); }
    .pkg-primary:hover { filter: brightness(.92); color: var(--brand-on-primary, #fff); }
    .pkg-secondary { border: 1px solid var(--brand-primary); background: #fff; color: var(--brand-primary); margin-top: 1rem; }
    .pkg-primary:disabled, .pkg-secondary:disabled { opacity: .55; }
    .pkg-link { border: 0; background: none; padding: 0; color: var(--brand-primary); font-weight: 700; font-size: .85rem; }
    .pkg-form { margin-top: 1.25rem; padding: 1.4rem; background: #fff; border: 1px solid var(--line, #dfe5df); border-radius: 14px; }
    .pkg-form-head { display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; }
    .pkg-form-head h3 { font-family: Georgia, serif; font-size: 1.25rem; margin: 0 0 1rem; }
    .pkg-fields { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; }
    .pkg-fields.contact { grid-template-columns: repeat(3, minmax(0, 1fr)); margin-top: 1rem; }
    .pkg-fields label > span { display: block; font-size: .7rem; font-weight: 750; color: #46544f; margin-bottom: .3rem; }
    .pkg-fields em { font-style: normal; font-weight: 500; color: var(--muted, #66736e); }
    .pkg-fields .wide { grid-column: 1 / -1; }
    .pkg-error { display: flex; gap: .5rem; margin-top: 1rem; padding: .7rem .9rem; border-radius: 9px; background: #fff1f0; color: #a33a32; font-size: .88rem; }
    .pkg-quote { margin-top: 1.1rem; padding: 1rem 1.1rem; border-radius: 12px; background: #f2faf5; border: 1px solid #b9ddca; display: grid; gap: .4rem; }
    .pkg-quote.unavailable { background: #fff8f0; border-color: #f2d3b1; }
    .pkg-quote-total { display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; }
    .pkg-quote-total span { color: var(--muted, #66736e); font-size: .88rem; }
    .pkg-quote-total strong { font-family: Georgia, serif; font-size: 1.5rem; color: var(--brand-primary); }
    .pkg-check { font-size: .85rem; display: flex; gap: .45rem; align-items: center; color: #2f8a5b; }
    .pkg-check.no { color: #b3541e; }
    .pkg-as { display: flex; gap: .6rem; margin-top: 1.1rem; }
    .pkg-as label { display: inline-flex; align-items: center; gap: .45rem; padding: .5rem .95rem; border: 1px solid var(--line, #dfe5df); border-radius: 999px; cursor: pointer; font-weight: 600; font-size: .85rem; }
    .pkg-as label.active { border-color: var(--brand-primary); box-shadow: inset 0 0 0 1px var(--brand-primary); }
    .pkg-as input { position: absolute; opacity: 0; pointer-events: none; }
    .pkg-submit { margin-top: 1.1rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
    .pkg-submit p { margin: 0; font-size: .82rem; color: var(--muted, #66736e); }
    .pkg-submit p i { margin-right: .35rem; }
    .pkg-done { display: flex; gap: 1rem; padding: 1.5rem; background: #f2faf5; border: 1px solid #b9ddca; border-radius: 14px; }
    .pkg-done > i { font-size: 2rem; color: #2f8a5b; }
    .pkg-done h3 { font-family: Georgia, serif; font-size: 1.3rem; margin: 0 0 .4rem; }
    .pkg-done .pkg-link { margin-left: 1rem; }
    @media (max-width: 767.98px) {
      .pkg-fields, .pkg-fields.contact { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      .pkg-fields label:last-child:nth-child(odd) { grid-column: 1 / -1; }
    }
  `,
})
export class StorefrontPackagesComponent {
  readonly slug = input.required<string>();
  private readonly api = inject(ApiService);
  private readonly fb = inject(FormBuilder);

  protected readonly packages = signal<OfferedPackage[]>([]);
  protected readonly selected = signal<OfferedPackage | null>(null);
  protected readonly quote = signal<PackageQuote | null>(null);
  protected readonly result = signal<PackageResult | null>(null);
  protected readonly busy = signal(false);
  protected readonly error = signal('');
  protected readonly asOrganisation = signal(false);
  protected readonly today = new Date().toISOString().slice(0, 10);

  protected readonly form = this.fb.nonNullable.group({
    start_date: ['', Validators.required], start_time: ['08:00'], end_date: [''], end_time: ['17:00'], guests: [20, [Validators.required, Validators.min(1)]],
    booking_as: ['individual' as 'individual' | 'organisation'], organisation_name: [''],
    name: ['', [Validators.required, Validators.minLength(2)]], email: ['', [Validators.required, Validators.email]], phone: ['', Validators.required], notes: [''],
  });

  constructor() {
    queueMicrotask(() => this.api.get<OfferedPackage[]>(`public/${this.slug()}/offered-packages`).subscribe({ next: (p) => this.packages.set(p), error: () => this.packages.set([]) }));
    // Any change to dates or guests needs a fresh price.
    const c = this.form.controls;
    merge(c.start_date.valueChanges, c.start_time.valueChanges, c.end_date.valueChanges, c.end_time.valueChanges, c.guests.valueChanges).subscribe(() => this.quote.set(null));
    this.form.controls.booking_as.valueChanges.subscribe((as) => this.asOrganisation.set(as === 'organisation'));
  }

  protected icon(type: string): string { return TYPE_ICON[type] ?? TYPE_ICON['other']; }
  protected unit(p: OfferedPackage): string { return PRICE_UNIT[p.pricing_type]; }

  protected choose(p: OfferedPackage): void {
    this.selected.set(p);
    this.quote.set(null);
    this.error.set('');
    if (p.pricing_type === 'per_person' && this.form.controls.guests.value < p.minimum_quantity) this.form.controls.guests.setValue(p.minimum_quantity);
    setTimeout(() => document.querySelector('.pkg-form')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50);
  }

  private window(): Record<string, string | number> {
    const v = this.form.getRawValue();
    return { start_date: v.start_date, start_time: v.start_time, end_date: v.end_date || v.start_date, end_time: v.end_time, guests: v.guests };
  }

  protected check(): void {
    const p = this.selected();
    if (!p) return;
    if (!this.form.controls.start_date.value) { this.error.set('Choose a date.'); return; }
    this.busy.set(true);
    this.error.set('');
    this.api.post<PackageQuote>(`public/${this.slug()}/offered-packages/${p.id}/quote`, this.window()).subscribe({
      next: (q) => { this.quote.set(q); this.busy.set(false); },
      error: (e) => { this.busy.set(false); this.error.set(errorMessage(e)); },
    });
  }

  protected send(): void {
    const p = this.selected();
    const v = this.form.getRawValue();
    for (const key of ['name', 'email', 'phone'] as const) this.form.controls[key].markAsTouched();
    if (this.form.controls.name.invalid || this.form.controls.email.invalid || this.form.controls.phone.invalid) { this.error.set('Please add your name, a valid email and a phone number.'); return; }
    if (v.booking_as === 'organisation' && v.organisation_name.trim().length < 2) { this.error.set('Please enter the organisation name.'); return; }
    if (!p) return;
    this.busy.set(true);
    this.error.set('');
    const customer = v.booking_as === 'organisation'
      ? { type: 'company', organisation_name: v.organisation_name.trim(), name: v.name, email: v.email, phone: v.phone }
      : { type: 'individual', name: v.name, email: v.email, phone: v.phone };
    this.api.post<PackageResult>(`public/${this.slug()}/offered-packages/${p.id}/request`, { ...this.window(), notes: v.notes, customer }).subscribe({
      next: (r) => { this.busy.set(false); this.result.set(r); document.getElementById('packages')?.scrollIntoView({ behavior: 'smooth' }); },
      error: (e) => { this.busy.set(false); this.error.set(errorMessage(e)); },
    });
  }

  protected reset(): void { this.result.set(null); this.selected.set(null); this.quote.set(null); }
}
