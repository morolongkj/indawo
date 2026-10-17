import { ChangeDetectionStrategy, Component, ElementRef, OnDestroy, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ToastService } from '../core/services/toast.service';
import { errorMessage } from '../shared/utils/form-errors';
import { EventsService, IndawoEvent, ScanResponse } from './events.service';

interface Detector { detect(source: CanvasImageSource): Promise<{ rawValue: string }[]>; }
declare const BarcodeDetector: { new (options: { formats: string[] }): Detector } | undefined;

const RESULT_STYLE: Record<string, { label: string; tone: string; icon: string }> = {
  valid: { label: 'VALID', tone: '#2f7d5b', icon: 'bi-check-circle-fill' },
  already_used: { label: 'ALREADY USED', tone: '#b7791f', icon: 'bi-exclamation-triangle-fill' },
  invalid: { label: 'INVALID', tone: '#b42318', icon: 'bi-x-octagon-fill' },
  cancelled: { label: 'CANCELLED', tone: '#b42318', icon: 'bi-slash-circle-fill' },
  wrong_event: { label: 'WRONG EVENT', tone: '#b42318', icon: 'bi-signpost-split-fill' },
  not_paid: { label: 'NOT PAID', tone: '#b7791f', icon: 'bi-hourglass-split' },
};

/**
 * Mobile door scanner. Uses the native BarcodeDetector when available and
 * falls back to jsQR (loaded on demand) for browsers such as iOS Safari.
 * The server performs the atomic check-in; this page only reads codes.
 */
@Component({
  selector: 'app-scanner-page',
  imports: [FormsModule, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styles: `
    :host { display: block; max-width: 560px; margin-inline: auto; }
    .viewport { position: relative; aspect-ratio: 1; background: #0f1f33; border-radius: 1rem; overflow: hidden; }
    video { width: 100%; height: 100%; object-fit: cover; }
    .frame { position: absolute; inset: 18%; border: 3px solid rgba(255,255,255,.85); border-radius: 1rem; box-shadow: 0 0 0 999px rgba(0,0,0,.25); }
    .result { border-radius: 1rem; color: #fff; padding: 1.25rem; text-align: center; margin-top: 1rem; }
    .result .label { font-size: 1.8rem; font-weight: 800; letter-spacing: .04em; }
    .stats { display: grid; grid-template-columns: repeat(3, 1fr); text-align: center; gap: .5rem; }
    .stats strong { display: block; font-size: 1.4rem; }
  `,
  template: `
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h1 class="h4 mb-0">Ticket scanner</h1><a routerLink="/tickets" class="small">Orders</a>
    </div>
    <select class="form-select form-select-lg mb-3" [ngModel]="eventId()" (ngModelChange)="pick($event)" aria-label="Event to scan">
      <option value="" disabled>Choose the event at this door</option>
      @for (e of events(); track e.id) { <option [value]="e.id">{{ e.name }} · {{ e.starts_at.slice(0, 10) }}</option> }
    </select>
    @if (eventId()) {
      <div class="viewport mb-2">
        <video #video playsinline muted></video>
        <div class="frame"></div>
        @if (!cameraOn()) {
          <div class="position-absolute top-50 start-50 translate-middle text-center text-white">
            <button class="btn btn-light btn-lg" (click)="startCamera()"><i class="bi bi-camera me-2"></i>Start camera</button>
            @if (cameraError()) { <div class="small mt-2">{{ cameraError() }}</div> }
          </div>
        }
      </div>
      <form class="input-group input-group-lg" (ngSubmit)="submit(manual); manual = ''">
        <input class="form-control" name="manual" [(ngModel)]="manual" placeholder="Or type the ticket number" autocomplete="off" aria-label="Ticket number" />
        <button class="btn btn-primary" [disabled]="!manual || busy()">Check</button>
      </form>
      <input class="form-control form-control-sm mt-2" [(ngModel)]="gate" placeholder="Gate / door (optional)" aria-label="Gate" />
      @if (last(); as r) {
        <div class="result" [style.background]="style(r.result).tone" role="status" aria-live="assertive">
          <i class="bi fs-1" [class]="style(r.result).icon"></i>
          <div class="label">{{ style(r.result).label }}</div>
          <div>{{ r.message }}</div>
          @if (r.ticket) { <div class="mt-2 fw-semibold">{{ r.ticket.attendee_name }} · {{ r.ticket.ticket_type }}</div><div class="small opacity-75">{{ r.ticket.ticket_number }}</div> }
        </div>
        <div class="stats card card-body mt-3"><div><strong>{{ r.stats.checked_in }}</strong><span class="small text-muted-2">Checked in</span></div><div><strong>{{ r.stats.remaining }}</strong><span class="small text-muted-2">Still to arrive</span></div><div><strong>{{ r.stats.issued }}</strong><span class="small text-muted-2">Issued</span></div></div>
      }
    }
  `,
})
export class ScannerPage implements OnDestroy {
  private readonly service = inject(EventsService);
  private readonly toast = inject(ToastService);
  private readonly video = viewChild<ElementRef<HTMLVideoElement>>('video');
  protected readonly events = signal<IndawoEvent[]>([]);
  protected readonly eventId = signal('');
  protected readonly cameraOn = signal(false);
  protected readonly cameraError = signal('');
  protected readonly busy = signal(false);
  protected readonly last = signal<ScanResponse | null>(null);
  protected manual = '';
  protected gate = '';
  private stream: MediaStream | null = null;
  private timer: ReturnType<typeof setTimeout> | null = null;
  private recent = new Map<string, number>();
  private decode: ((canvas: HTMLCanvasElement) => Promise<string | null>) | null = null;

  constructor() {
    this.service.scannableEvents().subscribe({ next: (events) => this.events.set(events), error: (err) => this.toast.error(errorMessage(err)) });
  }

  protected style(result: string) { return RESULT_STYLE[result] ?? RESULT_STYLE['invalid']; }

  protected pick(id: string): void { this.eventId.set(id); this.last.set(null); }

  protected async startCamera(): Promise<void> {
    this.cameraError.set('');
    try {
      this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
      const video = this.video()!.nativeElement;
      video.srcObject = this.stream;
      await video.play();
      this.decode = await this.decoder();
      this.cameraOn.set(true);
      this.loop();
    } catch {
      this.cameraError.set('Camera unavailable. Allow camera access or type the ticket number.');
    }
  }

  protected submit(code: string): void {
    const value = code.trim();
    if (!value || !this.eventId() || this.busy()) return;
    const now = Date.now();
    if ((this.recent.get(value) ?? 0) > now - 3000) return; // same code seen twice in one camera burst
    this.recent.set(value, now);
    this.busy.set(true);
    this.service.scan(this.eventId(), value, this.gate || undefined).subscribe({
      next: (r) => { this.busy.set(false); this.last.set(r); navigator.vibrate?.(r.result === 'valid' ? 80 : [60, 60, 60]); },
      error: (err) => { this.busy.set(false); this.toast.error(errorMessage(err)); },
    });
  }

  private loop(): void {
    const video = this.video()?.nativeElement;
    if (!video || !this.cameraOn() || !this.decode) return;
    const canvas = document.createElement('canvas');
    const tick = async () => {
      if (!this.cameraOn()) return;
      if (video.readyState >= 2 && !this.busy()) {
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d', { willReadFrequently: true })?.drawImage(video, 0, 0);
        const value = await this.decode!(canvas).catch(() => null);
        if (value) this.submit(value);
      }
      this.timer = setTimeout(tick, 250);
    };
    tick();
  }

  private async decoder(): Promise<(canvas: HTMLCanvasElement) => Promise<string | null>> {
    if (typeof BarcodeDetector !== 'undefined') {
      const detector = new BarcodeDetector({ formats: ['qr_code'] });
      return async (canvas) => (await detector.detect(canvas))[0]?.rawValue ?? null;
    }
    const jsQR = (await import('jsqr')).default;
    return async (canvas) => {
      const ctx = canvas.getContext('2d', { willReadFrequently: true });
      if (!ctx || !canvas.width) return null;
      const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
      return jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' })?.data ?? null;
    };
  }

  ngOnDestroy(): void {
    this.cameraOn.set(false);
    if (this.timer) clearTimeout(this.timer);
    this.stream?.getTracks().forEach((t) => t.stop());
  }
}
