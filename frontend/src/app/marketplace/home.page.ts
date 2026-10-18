import {
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Meta, Title } from '@angular/platform-browser';
import { Router, RouterLink } from '@angular/router';
import { AdvertSlotComponent } from './advert-slot.component';
import { EventCardComponent } from './event-card.component';
import { MarketplaceHome, MarketplaceService, SearchIntent } from './marketplace.service';
import { PublicFooterComponent } from './public-footer.component';
import { PublicHeaderComponent } from './public-header.component';
import { MarketResourceCardComponent } from './resource-card.component';
import { MarketTenantCardComponent } from './tenant-card.component';

@Component({
  selector: 'app-marketplace-home',
  imports: [
    EventCardComponent,
    ReactiveFormsModule,
    RouterLink,
    PublicHeaderComponent,
    PublicFooterComponent,
    MarketTenantCardComponent,
    MarketResourceCardComponent,
    AdvertSlotComponent,
  ],
  templateUrl: './home.page.html',
  styleUrl: './home.page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class MarketplaceHomePage {
  private readonly marketplace = inject(MarketplaceService);
  private readonly router = inject(Router);
  private readonly fb = inject(FormBuilder);
  protected readonly data = signal<MarketplaceHome | null>(null);
  protected readonly loading = signal(true);
  protected readonly error = signal(false);
  protected readonly intent = signal<SearchIntent>('stays');
  protected readonly showAllLocations = signal(false);
  protected readonly featuredCarousel = viewChild<ElementRef<HTMLElement>>('featuredCarousel');
  protected readonly gatheringCarousel = viewChild<ElementRef<HTMLElement>>('gatheringCarousel');
  protected readonly stayCarousel = viewChild<ElementRef<HTMLElement>>('stayCarousel');
  protected readonly categoryCarousel = viewChild<ElementRef<HTMLElement>>('categoryCarousel');
  protected readonly eventCarousel = viewChild<ElementRef<HTMLElement>>('eventCarousel');
  protected readonly searchForm = this.fb.nonNullable.group({
    location: [''],
    start: [''],
    end: [''],
    guests: [2, [Validators.required, Validators.min(1)]],
    category: [''],
  });
  protected readonly categoryIcons: Record<string, string> = {
    accommodation: 'bi-buildings',
    'guest room': 'bi-door-closed',
    'conference hall': 'bi-easel2',
    'meeting room': 'bi-people',
    venue: 'bi-calendar-heart',
    equipment: 'bi-speaker',
    kitchen: 'bi-cup-hot',
  };

  constructor() {
    const title = 'Indawo · Find places to stay, meet and celebrate';
    const description =
      'Discover and book stays, venues and gathering spaces from trusted organisations on Indawo.';
    inject(Title).setTitle(title);
    const meta = inject(Meta);
    meta.updateTag({ name: 'description', content: description });
    meta.updateTag({ name: 'robots', content: 'index,follow' });
    meta.updateTag({ property: 'og:title', content: title });
    meta.updateTag({ property: 'og:description', content: description });
    meta.updateTag({ property: 'og:type', content: 'website' });
    meta.updateTag({
      property: 'og:image',
      content: `${location.origin}/assets/marketplace/indawo-hero.jpg`,
    });
    this.load();
  }
  protected load(): void {
    this.loading.set(true);
    this.error.set(false);
    this.marketplace.home().subscribe({
      next: (data) => {
        this.data.set(data);
        this.loading.set(false);
      },
      error: () => {
        this.error.set(true);
        this.loading.set(false);
      },
    });
  }
  protected setIntent(intent: SearchIntent): void {
    this.intent.set(intent);
    this.searchForm.controls.category.setValue('');
  }
  protected search(): void {
    const value = this.searchForm.getRawValue();
    void this.router.navigate(['/search'], { queryParams: { intent: this.intent(), ...value } });
  }
  protected searchCategory(key: string, intent: SearchIntent): void {
    void this.router.navigate(['/search'], { queryParams: { intent, category: key } });
  }
  protected searchLocation(name: string): void {
    void this.router.navigate(['/search'], { queryParams: { intent: 'venues', location: name } });
  }
  protected toggleLocations(): void {
    this.showAllLocations.update((showAll) => !showAll);
  }
  protected icon(key: string): string {
    const found = Object.entries(this.categoryIcons).find(([name]) => key.includes(name));
    return found?.[1] ?? 'bi-geo-alt';
  }
  protected scrollFeatured(direction: -1 | 1): void {
    this.scrollCarousel(this.featuredCarousel(), direction);
  }
  protected scrollGatherings(direction: -1 | 1): void {
    this.scrollCarousel(this.gatheringCarousel(), direction);
  }
  protected scrollStays(direction: -1 | 1): void {
    this.scrollCarousel(this.stayCarousel(), direction);
  }
  protected scrollEvents(direction: -1 | 1): void {
    this.scrollCarousel(this.eventCarousel(), direction);
  }
  protected scrollCategories(direction: -1 | 1): void {
    this.scrollCarousel(this.categoryCarousel(), direction);
  }
  private scrollCarousel(reference: ElementRef<HTMLElement> | undefined, direction: -1 | 1): void {
    const carousel = reference?.nativeElement;
    if (!carousel) return;
    carousel.scrollBy({ left: direction * carousel.clientWidth, behavior: 'smooth' });
  }
}
