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
import { errorMessage } from '../shared/utils/form-errors';
import {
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
  imports: [ReactiveFormsModule, CurrencyPipe, FieldErrorComponent],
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
    name: ['', [Validators.required, Validators.minLength(2)]],
    email: ['', [Validators.required, Validators.email]],
    phone: ['', Validators.required],
    notes: [''],
  });

  constructor() {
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
          customer: { name: value.name, email: value.email, phone: value.phone },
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
        customer: { name: value.name, email: value.email, phone: value.phone },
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
