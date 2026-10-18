import { CurrencyPipe } from '@angular/common';
import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  computed,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { Meta, Title } from '@angular/platform-browser';
import { forkJoin, merge, switchMap } from 'rxjs';
import { ApiError } from '../core/models/api.models';
import { Resource, Quote } from '../resources/resources.service';
import { FieldErrorComponent } from '../shared/components/field-error.component';
import { ImageGalleryComponent } from '../shared/components/image-gallery.component';
import { StorefrontPackagesComponent } from './storefront-packages.component';
import { StorefrontReviewsComponent } from './storefront-reviews.component';
import { errorMessage } from '../shared/utils/form-errors';
import {
  PackageMeal,
  PackageQuote,
  PackageStay,
  PublicMealPackage,
  PublicBookingOptions,
  PublicBookingResult,
  PublicBookingService,
  PublicOrganisation,
  PublicSelection,
  PublicStayExtra,
  PublicStayQuote,
  PublicStaySearch,
} from './public-booking.service';

@Component({
  selector: 'app-public-booking',
  imports: [ReactiveFormsModule, CurrencyPipe, FieldErrorComponent, ImageGalleryComponent, StorefrontReviewsComponent, StorefrontPackagesComponent],
  templateUrl: './public-booking.page.html',
  styleUrl: './public-booking.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PublicBookingPage {
  private readonly api = inject(PublicBookingService);
  private readonly route = inject(ActivatedRoute);
  /** Signed marketplace referral (?ref=) — the server decides whether it is valid. */
  protected readonly referral = this.route.snapshot.queryParamMap.get('ref') ?? '';
  private readonly fb = inject(FormBuilder);
  private readonly title = inject(Title);
  private readonly meta = inject(Meta);
  protected readonly slug = this.route.snapshot.paramMap.get('organisationSlug') ?? '';
  protected readonly loading = signal(true);
  protected readonly busy = signal(false);
  protected readonly error = signal('');
  protected readonly organisation = signal<PublicOrganisation | null>(null);
  protected readonly resources = signal<Resource[]>([]);
  protected readonly options = signal<PublicBookingOptions | null>(null);
  protected readonly quote = signal<Quote | null>(null);
  protected readonly stayQuote = signal<PublicStayQuote | null>(null);
  protected readonly stayChoice = signal<PublicStaySearch['items'][number] | null>(null);
  protected readonly stayExtras = signal<PublicStayExtra[]>([]);
  protected readonly selectedExtraIds = signal<string[]>([]);
  protected readonly stayOptions = signal<PublicStaySearch['items']>([]);
  protected readonly listingFilter = signal<'all' | 'stays' | 'spaces'>('all');
  protected readonly selectedResourceId = signal('');
  protected readonly resourceCarousel = viewChild<ElementRef<HTMLElement>>('resourceCarousel');
  protected readonly result = signal<PublicBookingResult | null>(null);
  protected readonly selected = computed(
    () => this.resources().find((resource) => resource.id === this.selectedResourceId()) ?? null,
  );
  protected readonly isDateOnly = computed(() =>
    ['daily', 'multi_day', 'nightly'].includes(this.selected()?.booking_mode ?? ''),
  );
  protected readonly primary = computed(
    () => this.organisation()?.branding?.['primary_color'] || '#1f3a5f',
  );
  /** Readable text colour on the brand colour: dark on light brand colours, white otherwise (WCAG luminance). */
  protected readonly onPrimary = computed(() => PublicBookingPage.readableOn(this.primary()));
  protected readonly secondary = computed(
    () => this.organisation()?.branding?.['secondary_color'] || '#c8a96a',
  );
  protected readonly hasQuote = computed(() => this.quote() !== null || this.stayQuote() !== null);
  protected readonly filteredResources = computed(() => {
    const filter = this.listingFilter();
    return this.resources().filter((resource) =>
      filter === 'all'
        ? true
        : filter === 'stays'
          ? resource.accommodation_inventory
          : !resource.accommodation_inventory,
    );
  });
  protected readonly stayCount = computed(
    () => this.resources().filter((resource) => resource.accommodation_inventory).length,
  );
  protected readonly spaceCount = computed(
    () => this.resources().filter((resource) => !resource.accommodation_inventory).length,
  );
  protected readonly startingStayPrice = computed(() => {
    const prices = this.resources()
      .filter((resource) => resource.accommodation_inventory)
      .map((resource) => resource.price);
    return prices.length ? Math.min(...prices) : null;
  });
  // ---- package basket: several spaces + one stay + catering, sent as one request
  protected readonly packageItems = signal<(PublicSelection & { label: string; detail: string; total: number })[]>([]);
  protected readonly packageStay = signal<(PackageStay & { label: string; detail: string; total: number }) | null>(null);
  protected readonly packageMeals = signal<(PackageMeal & { label: string })[]>([]);
  protected readonly packageQuote = signal<PackageQuote | null>(null);
  protected readonly packageQuoting = signal(false);
  protected readonly mealPackages = signal<PublicMealPackage[]>([]);
  protected readonly packageCount = computed(() => this.packageItems().length + (this.packageStay() ? 1 : 0) + this.packageMeals().length);
  protected readonly packageMode = computed(() => this.packageCount() > 0);
  protected readonly canAddToPackage = computed(() => this.quote() !== null || this.stayChoice() !== null);
  protected readonly mealForm = this.fb.nonNullable.group({
    meal_package_id: ['', Validators.required],
    quantity: [10, [Validators.required, Validators.min(1)]],
    service_date: ['', Validators.required],
    service_time: ['12:00'],
  });

  protected readonly location = computed(() =>
    [this.organisation()?.address?.['city'], this.organisation()?.country]
      .filter(Boolean)
      .join(', '),
  );

  protected readonly form = this.fb.nonNullable.group({
    resource_id: ['', Validators.required],
    start: ['', Validators.required],
    end: ['', Validators.required],
    quantity: [1, [Validators.required, Validators.min(1)]],
    title: [''],
    attendee_count: [1, [Validators.required, Validators.min(1)]],
    children: [0, [Validators.required, Validators.min(0)]],
    booking_as: ['individual' as 'individual' | 'organisation'],
    organisation_type: ['company' as 'company' | 'government' | 'ngo' | 'institution'],
    organisation_name: [''],
    registration_number: ['', Validators.maxLength(100)],
    tax_number: ['', Validators.maxLength(100)],
    name: ['', [Validators.required, Validators.minLength(2)]],
    email: ['', [Validators.required, Validators.email]],
    phone: ['', Validators.required],
    notes: [''],
  });

  protected readonly organisationTypes = [
    { value: 'company', label: 'Company / business' }, { value: 'government', label: 'Government' },
    { value: 'ngo', label: 'NGO / non-profit' }, { value: 'institution', label: 'School / institution' },
  ] as const;
  protected readonly asOrganisation = signal(false);

  constructor() {
    // Organisation name is required only when booking for an organisation.
    this.form.controls.booking_as.valueChanges.subscribe((as) => {
      const name = this.form.controls.organisation_name;
      this.asOrganisation.set(as === 'organisation');
      name.setValidators(as === 'organisation' ? [Validators.required, Validators.minLength(2), Validators.maxLength(191)] : []);
      name.updateValueAndValidity();
    });
    this.form.controls.resource_id.valueChanges.subscribe((resourceId) =>
      this.selectedResourceId.set(resourceId),
    );
    merge(
      this.form.controls.start.valueChanges,
      this.form.controls.end.valueChanges,
      this.form.controls.quantity.valueChanges,
      this.form.controls.attendee_count.valueChanges,
      this.form.controls.children.valueChanges,
    ).subscribe(() => this.clearQuote());
    forkJoin({
      profile: this.api.profile(this.slug),
      resources: this.api.resources(this.slug),
      options: this.api.options(this.slug),
    }).subscribe({
      next: ({ profile, resources, options }) => {
        this.organisation.set(profile);
        this.resources.set(resources);
        this.options.set(options);
        const location = [profile.address?.['city'], profile.country].filter(Boolean).join(', ');
        const pageTitle = `${profile.name}${location ? ` · ${location}` : ''} · Indawo`;
        const description =
          profile.branding?.['about'] ||
          `View spaces, live availability and booking options from ${profile.name} on Indawo.`;
        this.title.setTitle(pageTitle);
        this.meta.updateTag({ name: 'description', content: description });
        this.meta.updateTag({ name: 'robots', content: 'index,follow' });
        this.meta.updateTag({ property: 'og:title', content: pageTitle });
        this.meta.updateTag({ property: 'og:description', content: description });
        this.meta.updateTag({ property: 'og:type', content: 'website' });
        const firstStay = resources.find((resource) => resource.accommodation_inventory);
        if (resources.length)
          this.form.controls.resource_id.setValue((firstStay ?? resources[0]).id);
        if (firstStay) this.listingFilter.set('stays');
        this.loading.set(false);
        // Catering is optional: the list is empty (or the call fails) when it is off.
        this.api.mealPackages(this.slug).subscribe({
          next: (packages) => { this.mealPackages.set(packages); if (packages[0]) this.mealForm.patchValue({ meal_package_id: packages[0].id, quantity: Math.max(10, packages[0].minimum_quantity) }); },
          error: () => this.mealPackages.set([]),
        });
      },
      error: (error) => {
        this.error.set(errorMessage(error, 'This booking page is not available.'));
        this.loading.set(false);
      },
    });
  }

  protected select(resource: Resource): void {
    this.form.controls.resource_id.setValue(resource.id);
    this.form.controls.start.setValue('');
    this.form.controls.end.setValue('');
    this.quote.set(null);
    this.stayQuote.set(null);
    this.stayChoice.set(null);
    this.stayOptions.set([]);
    this.selectedExtraIds.set([]);
    this.error.set('');
    globalThis.document
      ?.getElementById('booking')
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  /** In-page links: scroll instead of letting the hash router treat "#booking" as a route. */
  protected scrollTo(id: string, event: Event): void {
    event.preventDefault();
    globalThis.document?.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  protected setFilter(filter: 'all' | 'stays' | 'spaces'): void {
    this.listingFilter.set(filter);
    globalThis.requestAnimationFrame?.(() => {
      const carousel = this.resourceCarousel()?.nativeElement;
      if (carousel) carousel.scrollLeft = 0;
    });
  }

  protected scrollResources(direction: -1 | 1): void {
    const carousel = this.resourceCarousel()?.nativeElement;
    if (!carousel) return;
    carousel.scrollBy({ left: direction * carousel.clientWidth, behavior: 'smooth' });
  }

  protected chooseRatePlan(ratePlanId: string): void {
    const choice = this.stayOptions().find((item) => item.rate_plan.id === ratePlanId);
    if (!choice) return;
    this.stayChoice.set(choice);
    this.stayQuote.set(choice.quote);
    if (this.selectedExtraIds().length) this.refreshStayQuote();
  }

  protected unitLabel(resource: Resource): string {
    if (resource.accommodation_inventory) return '/ night';
    if (resource.booking_mode === 'hourly') return '/ hour';
    if (resource.booking_mode === 'daily' || resource.booking_mode === 'multi_day') return '/ day';
    return '/ booking';
  }

  protected check(): void {
    const controls = [
      this.form.controls.resource_id,
      this.form.controls.start,
      this.form.controls.end,
      this.form.controls.quantity,
    ];
    controls.forEach((control) => control.markAsTouched());
    if (controls.some((control) => control.invalid)) return;
    if (this.selected()?.accommodation_inventory) {
      this.checkStay();
      return;
    }
    this.checkGeneric();
  }

  private checkGeneric(): void {
    const selection = this.selection();
    this.busy.set(true);
    this.error.set('');
    this.quote.set(null);
    this.stayQuote.set(null);
    this.stayChoice.set(null);
    this.stayOptions.set([]);
    this.api
      .availability(this.slug, selection)
      .pipe(
        switchMap((availability) => {
          if (!availability.available)
            throw new ApiError(
              availability.reasons[0]?.message || 'That time is unavailable.',
              409,
              availability.reasons[0]?.code || 'UNAVAILABLE',
            );
          return this.api.quote(this.slug, selection);
        }),
      )
      .subscribe({
        next: (quote) => {
          this.quote.set(quote);
          this.busy.set(false);
        },
        error: (error) => {
          this.error.set(errorMessage(error));
          this.busy.set(false);
        },
      });
  }

  protected submit(): void {
    if (this.packageMode()) {
      const contact = (['name', 'email', 'phone', 'organisation_name', 'registration_number', 'tax_number'] as const).map((key) => this.form.controls[key]);
      contact.forEach((control) => control.markAsTouched());
      if (contact.some((control) => control.invalid) || !this.packageQuote()) return;
      this.submitPackage();
      return;
    }
    this.form.markAllAsTouched();
    if (this.form.invalid || !this.hasQuote()) return;
    const value = this.form.getRawValue();
    this.busy.set(true);
    this.error.set('');
    const stay = this.stayChoice();
    if (stay) {
      const extras = this.selectedExtraIds().map((extra_id) => ({
        extra_id,
        quantity: 1,
        persons: value.attendee_count + value.children,
      }));
      this.api
        .stayBook(this.slug, {
          branch_id: stay.room_type.branch_id,
          check_in: value.start,
          check_out: value.end,
          adults: value.attendee_count,
          children: value.children,
          rooms: [
            {
              room_type_id: stay.room_type.id,
              rate_plan_id: stay.rate_plan.id,
              quantity: value.quantity,
              adults: value.attendee_count,
              children: value.children,
            },
          ],
          extras,
          special_requests: value.notes,
          customer: this.customer(),
          ...(this.referral ? { marketplace_ref: this.referral } : {}),
        })
        .subscribe({
          next: (result) => {
            this.result.set(result);
            this.busy.set(false);
            globalThis.scrollTo?.({ top: 0, behavior: 'smooth' });
          },
          error: (error) => {
            this.error.set(errorMessage(error));
            this.stayQuote.set(null);
            this.busy.set(false);
          },
        });
      return;
    }
    this.api
      .request(this.slug, {
        title: value.title,
        attendee_count: value.attendee_count,
        notes: value.notes,
        customer: this.customer(),
        items: [this.selection()],
        ...(this.referral ? { marketplace_ref: this.referral } : {}),
      })
      .subscribe({
        next: (result) => {
          this.result.set(result);
          this.busy.set(false);
          globalThis.scrollTo?.({ top: 0, behavior: 'smooth' });
        },
        error: (error) => {
          this.error.set(errorMessage(error));
          this.quote.set(null);
          this.busy.set(false);
        },
      });
  }

  /** Adds the checked selection (a space, or the stay with its rate plan and extras) to the package. */
  protected addToPackage(): void {
    const value = this.form.getRawValue();
    const resource = this.selected();
    const stay = this.stayChoice();
    const stayQuote = this.stayQuote();
    if (stay && stayQuote && resource) {
      const rooms = this.packageStay()?.check_in === value.start && this.packageStay()?.check_out === value.end ? [...this.packageStay()!.rooms] : [];
      if (this.packageStay() && rooms.length === 0) { this.error.set('All rooms in a package share the same dates. Remove the stay first to change them.'); return; }
      rooms.push({ room_type_id: stay.room_type.id, rate_plan_id: stay.rate_plan.id, quantity: value.quantity, adults: value.attendee_count, children: value.children });
      const previous = this.packageStay();
      this.packageStay.set({
        branch_id: stay.room_type.branch_id, check_in: value.start, check_out: value.end,
        adults: rooms.reduce((n, r) => n + r.adults, 0), children: rooms.reduce((n, r) => n + r.children, 0), rooms,
        extras: previous?.extras.length ? previous.extras : this.selectedExtraIds().map((extra_id) => ({ extra_id, quantity: 1, persons: value.attendee_count + value.children })),
        label: (previous ? previous.label + ' + ' : '') + `${value.quantity} × ${resource.name}`,
        detail: `${value.start} → ${value.end}`,
        total: (previous?.total ?? 0) + stayQuote.total,
      });
    } else if (this.quote() && resource) {
      const selection = this.selection();
      if (this.packageItems().some((i) => i.resource_id === selection.resource_id && i.start === selection.start)) { this.error.set(`${resource.name} is already in your package for that time.`); return; }
      this.packageItems.update((items) => [...items, { ...selection, label: resource.name, detail: `${selection.start.slice(0, 16)} → ${selection.end.slice(0, 16)}`, total: this.quote()!.total }]);
    } else return;
    this.clearQuote();
    this.error.set('');
    this.refreshPackageQuote();
  }

  protected addMeal(): void {
    if (this.mealForm.invalid) { this.mealForm.markAllAsTouched(); return; }
    const value = this.mealForm.getRawValue();
    const meal = this.mealPackages().find((p) => p.id === value.meal_package_id);
    if (!meal) return;
    if (value.quantity < meal.minimum_quantity) { this.error.set(`${meal.name} needs at least ${meal.minimum_quantity}.`); return; }
    this.packageMeals.update((meals) => [...meals, { meal_package_id: meal.id, quantity: value.quantity, service_date: value.service_date, service_time: value.service_time || undefined, label: meal.name }]);
    this.error.set('');
    this.refreshPackageQuote();
  }

  /** Server-priced total of the i-th meal, from the latest package quote. */
  protected mealTotal(index: number): number | null {
    return this.packageQuote()?.lines.filter((line) => line.type === 'catering')[index]?.total ?? null;
  }

  protected selectedMeal(): PublicMealPackage | null { return this.mealPackages().find((p) => p.id === this.mealForm.controls.meal_package_id.value) ?? null; }

  protected removeItem(index: number): void { this.packageItems.update((items) => items.filter((_, i) => i !== index)); this.refreshPackageQuote(); }
  protected removeStay(): void { this.packageStay.set(null); this.refreshPackageQuote(); }
  protected removeMeal(index: number): void { this.packageMeals.update((meals) => meals.filter((_, i) => i !== index)); this.refreshPackageQuote(); }

  private packagePayload(): { items: PublicSelection[]; stay: PackageStay | null; catering: PackageMeal[] } {
    const stay = this.packageStay();
    return {
      items: this.packageItems().map(({ resource_id, start, end, quantity }) => ({ resource_id, start, end, quantity })),
      stay: stay ? { branch_id: stay.branch_id, check_in: stay.check_in, check_out: stay.check_out, adults: stay.adults, children: stay.children, rooms: stay.rooms, extras: stay.extras } : null,
      catering: this.packageMeals().map(({ meal_package_id, quantity, service_date, service_time }) => ({ meal_package_id, quantity, service_date, service_time })),
    };
  }

  /** Server-side price for the whole package; also re-checks availability of every part. */
  private refreshPackageQuote(): void {
    this.packageQuote.set(null);
    if (!this.packageItems().length && !this.packageStay()) return;
    this.packageQuoting.set(true);
    this.api.packageQuote(this.slug, this.packagePayload()).subscribe({
      next: (quote) => { this.packageQuote.set(quote); this.packageQuoting.set(false); },
      error: (error) => { this.packageQuoting.set(false); this.error.set(errorMessage(error)); },
    });
  }

  private submitPackage(): void {
    const value = this.form.getRawValue();
    this.busy.set(true);
    this.error.set('');
    this.api.packageRequest(this.slug, {
      ...this.packagePayload(),
      title: value.title,
      attendee_count: value.attendee_count,
      notes: value.notes,
      customer: this.customer(),
      ...(this.referral ? { marketplace_ref: this.referral } : {}),
    }).subscribe({
      next: (result) => { this.result.set(result); this.busy.set(false); globalThis.scrollTo?.({ top: 0, behavior: 'smooth' }); },
      error: (error) => { this.error.set(errorMessage(error)); this.busy.set(false); this.refreshPackageQuote(); },
    });
  }

  protected policyLabel(policy: PublicBookingOptions['policy'] | undefined): string {
    return (
      (
        {
          instant_confirmation: 'Instant confirmation',
          manual_approval: 'Approval required',
          quotation_required: 'Quotation provided',
          deposit_required: 'Deposit required',
          full_payment_required: 'Payment required',
        } as Record<string, string>
      )[policy ?? ''] ?? ''
    );
  }

  protected toggleExtra(id: string, checked: boolean): void {
    this.selectedExtraIds.update((ids) =>
      checked ? [...ids, id] : ids.filter((value) => value !== id),
    );
    this.refreshStayQuote();
  }

  private checkStay(): void {
    const value = this.form.getRawValue();
    const resource = this.selected();
    if (!resource?.branch?.id) return;
    this.busy.set(true);
    this.error.set('');
    this.quote.set(null);
    this.stayQuote.set(null);
    this.stayChoice.set(null);
    this.api
      .staySearch(this.slug, {
        branch_id: resource.branch.id,
        check_in: value.start,
        check_out: value.end,
        adults: value.attendee_count,
        children: value.children,
        rooms: value.quantity,
      })
      .subscribe({
        next: (result) => {
          const choices = result.items
            .filter((item) => item.room_type.inventory_resource_id === resource.id)
            .sort((a, b) => a.quote.total - b.quote.total);
          const choice = choices[0];
          if (!choice) {
            this.error.set('That room type is not available for the selected dates and guests.');
            this.busy.set(false);
            return;
          }
          this.stayOptions.set(choices);
          this.stayChoice.set(choice);
          this.stayQuote.set(choice.quote);
          this.api.stayExtras(this.slug).subscribe({
            next: (extras) => this.stayExtras.set(extras),
            error: () => this.stayExtras.set([]),
          });
          this.busy.set(false);
        },
        error: (error) => {
          this.error.set(errorMessage(error));
          this.busy.set(false);
        },
      });
  }

  private refreshStayQuote(): void {
    const choice = this.stayChoice();
    if (!choice) return;
    const value = this.form.getRawValue();
    const extras = this.selectedExtraIds().map((extra_id) => ({
      extra_id,
      quantity: 1,
      persons: value.attendee_count + value.children,
    }));
    this.busy.set(true);
    this.api
      .stayQuote(this.slug, {
        branch_id: choice.room_type.branch_id,
        check_in: value.start,
        check_out: value.end,
        adults: value.attendee_count,
        children: value.children,
        rooms: value.quantity,
        room_type_id: choice.room_type.id,
        rate_plan_id: choice.rate_plan.id,
        extras,
      })
      .subscribe({
        next: (quote) => {
          this.stayQuote.set(quote);
          this.busy.set(false);
        },
        error: (error) => {
          this.error.set(errorMessage(error));
          this.stayQuote.set(null);
          this.busy.set(false);
        },
      });
  }

  /** The `customer` block for every booking request: a person, or an organisation and its contact. */
  private customer(): Record<string, string> {
    const v = this.form.getRawValue();
    const contact = { name: v.name, email: v.email, phone: v.phone };
    return v.booking_as === 'organisation'
      ? { ...contact, type: v.organisation_type, organisation_name: v.organisation_name.trim(), registration_number: v.registration_number.trim(), tax_number: v.tax_number.trim() }
      : { ...contact, type: 'individual' };
  }

  static readableOn(hex: string): string {
    const match = /^#?([0-9a-f]{6})$/i.exec(hex.trim());
    if (!match) return '#ffffff';
    const channel = (i: number) => { const c = parseInt(match[1].slice(i, i + 2), 16) / 255; return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };
    const luminance = 0.2126 * channel(0) + 0.7152 * channel(2) + 0.0722 * channel(4);
    // Pick whichever of white or near-black gives the higher contrast ratio.
    return (1.05 / (luminance + 0.05)) >= ((luminance + 0.05) / 0.0631) ? '#ffffff' : '#14251f';
  }

  private selection(): PublicSelection {
    const value = this.form.getRawValue();
    return {
      resource_id: value.resource_id,
      start: this.normalise(value.start),
      end: this.normalise(value.end),
      quantity: value.quantity,
    };
  }

  private normalise(value: string): string {
    return this.isDateOnly() ? value : value.replace('T', ' ') + (value.length === 16 ? ':00' : '');
  }

  private clearQuote(): void {
    this.quote.set(null);
    this.stayQuote.set(null);
    this.stayChoice.set(null);
    this.stayOptions.set([]);
    this.selectedExtraIds.set([]);
  }
}
