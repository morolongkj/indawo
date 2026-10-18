import { ChangeDetectionStrategy, Component, Injectable, computed, inject, input, linkedSignal, signal } from '@angular/core';

interface LightboxRequest {
  images: string[];
  alt: string;
  index: number;
}

/** Opens a full-screen photo viewer mounted at the app root (cards use transforms, which break position: fixed). */
@Injectable({ providedIn: 'root' })
export class LightboxService {
  readonly current = signal<LightboxRequest | null>(null);

  open(images: string[], alt: string, index = 0): void {
    if (images.length) this.current.set({ images, alt, index });
  }

  close(): void {
    this.current.set(null);
  }

  step(delta: number): void {
    const req = this.current();
    if (!req) return;
    const count = req.images.length;
    this.current.set({ ...req, index: (req.index + delta + count) % count });
  }

  go(index: number): void {
    const req = this.current();
    if (req) this.current.set({ ...req, index });
  }
}

/** Swipeable photo strip for cards; shows arrows, dots and a counter when there is more than one photo. */
@Component({
  selector: 'app-image-gallery',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { class: 'in-gallery' },
  template: `
    @if (images().length) {
      <img
        [src]="images()[index()]"
        [alt]="alt() + (images().length > 1 ? ' photo ' + (index() + 1) + ' of ' + images().length : '')"
        [attr.loading]="lazy() ? 'lazy' : null"
        (touchstart)="touchStart($event)"
        (touchend)="touchEnd($event)"
      />
      @if (images().length > 1) {
        <button type="button" class="in-gallery-nav prev" aria-label="Previous photo" (click)="step($event, -1)"><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="in-gallery-nav next" aria-label="Next photo" (click)="step($event, 1)"><i class="bi bi-chevron-right"></i></button>
        <div class="in-gallery-dots" aria-hidden="true">
          @for (dot of dots(); track dot) { <span [class.active]="dot === index()"></span> }
        </div>
      }
      <button type="button" class="in-gallery-expand" [attr.aria-label]="'View all ' + images().length + ' photos of ' + alt()" (click)="expand($event)">
        <i class="bi bi-images"></i>{{ images().length > 1 ? (index() + 1) + '/' + images().length : '' }}
      </button>
    } @else {
      <ng-content />
    }
  `,
})
export class ImageGalleryComponent {
  private readonly lightbox = inject(LightboxService);
  readonly images = input<string[]>([]);
  readonly alt = input('');
  readonly lazy = input(false);
  /** Resets to the first photo whenever the image list changes. */
  protected readonly index = linkedSignal({ source: this.images, computation: () => 0 });
  /** At most five dots, sliding with the current photo. */
  protected readonly dots = computed(() => {
    const count = this.images().length;
    const start = Math.min(Math.max(this.index() - 2, 0), Math.max(count - 5, 0));
    return Array.from({ length: Math.min(count, 5) }, (_, i) => start + i);
  });
  private touchX: number | null = null;

  protected step(event: Event, delta: number): void {
    this.stop(event);
    this.move(delta);
  }

  protected expand(event: Event): void {
    this.stop(event);
    this.lightbox.open(this.images(), this.alt(), this.index());
  }

  protected touchStart(event: TouchEvent): void {
    this.touchX = event.changedTouches[0]?.clientX ?? null;
  }

  protected touchEnd(event: TouchEvent): void {
    const end = event.changedTouches[0]?.clientX;
    if (this.touchX !== null && end !== undefined && Math.abs(end - this.touchX) > 40) {
      this.move(end < this.touchX ? 1 : -1);
    }
    this.touchX = null;
  }

  private move(delta: number): void {
    const count = this.images().length;
    if (count > 1) this.index.update((i) => (i + delta + count) % count);
  }

  /** Controls sit inside clickable cards and links; keep them from selecting or navigating. */
  private stop(event: Event): void {
    event.preventDefault();
    event.stopPropagation();
  }
}

@Component({
  selector: 'app-lightbox',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '(document:keydown)': 'keydown($event)' },
  template: `
    @if (lightbox.current(); as req) {
      <div class="in-lightbox" role="dialog" aria-modal="true" [attr.aria-label]="req.alt + ' photos'" (click)="lightbox.close()">
        <div class="in-lightbox-bar" (click)="$event.stopPropagation()">
          <span>{{ req.alt }} · {{ req.index + 1 }} / {{ req.images.length }}</span>
          <button type="button" aria-label="Close photos" (click)="lightbox.close()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="in-lightbox-stage" (touchstart)="touchX = $event.changedTouches[0]?.clientX ?? null" (touchend)="swipe($event)">
          <img [src]="req.images[req.index]" [alt]="req.alt + ' photo ' + (req.index + 1)" (click)="$event.stopPropagation()" />
          @if (req.images.length > 1) {
            <button type="button" class="in-gallery-nav prev" aria-label="Previous photo" (click)="$event.stopPropagation(); lightbox.step(-1)"><i class="bi bi-chevron-left"></i></button>
            <button type="button" class="in-gallery-nav next" aria-label="Next photo" (click)="$event.stopPropagation(); lightbox.step(1)"><i class="bi bi-chevron-right"></i></button>
          }
        </div>
        @if (req.images.length > 1) {
          <div class="in-lightbox-thumbs" (click)="$event.stopPropagation()">
            @for (url of req.images; track $index) {
              <button type="button" [class.active]="$index === req.index" [attr.aria-label]="'Show photo ' + ($index + 1)" (click)="lightbox.go($index)"><img [src]="url" alt="" loading="lazy" /></button>
            }
          </div>
        }
      </div>
    }
  `,
})
export class LightboxComponent {
  protected readonly lightbox = inject(LightboxService);
  protected touchX: number | null = null;

  protected keydown(event: KeyboardEvent): void {
    if (!this.lightbox.current()) return;
    if (event.key === 'Escape') this.lightbox.close();
    else if (event.key === 'ArrowLeft') this.lightbox.step(-1);
    else if (event.key === 'ArrowRight') this.lightbox.step(1);
  }

  protected swipe(event: TouchEvent): void {
    const end = event.changedTouches[0]?.clientX;
    if (this.touchX !== null && end !== undefined && Math.abs(end - this.touchX) > 40) this.lightbox.step(end < this.touchX ? 1 : -1);
    this.touchX = null;
  }
}
