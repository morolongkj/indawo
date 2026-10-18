import { ChangeDetectionStrategy, Component, ElementRef, OnDestroy, ViewEncapsulation, effect, input, output, signal, viewChild } from '@angular/core';
import type * as Leaflet from 'leaflet';
import { Coordinates } from './marketplace.service';

export interface MapPin { id: string; title: string; subtitle: string; url: string; coordinates: Coordinates; rating?: number | null; }

/**
 * OpenStreetMap results map (Leaflet, loaded on first use). Pins are circle
 * markers, so no marker images need bundling. Leaflet's stylesheet is
 * attached with this component (unencapsulated) so it only loads with the map.
 */
@Component({
  selector: 'app-results-map',
  changeDetection: ChangeDetectionStrategy.OnPush,
  encapsulation: ViewEncapsulation.None,
  styleUrls: ['../../../node_modules/leaflet/dist/leaflet.css'],
  template: `
    <div class="results-map border rounded overflow-hidden position-relative" style="height: min(70vh, 560px)">
      <div #host class="w-100 h-100" role="region" aria-label="Map of results"></div>
      @if (failed()) { <div class="position-absolute top-50 start-50 translate-middle text-muted-2 small">The map could not be loaded.</div> }
    </div>
    @if (missing() > 0) { <p class="small text-muted-2 mt-2 mb-0">{{ missing() }} result{{ missing() === 1 ? '' : 's' }} without a map location {{ missing() === 1 ? 'is' : 'are' }} only shown in the list.</p> }
  `,
})
export class ResultsMapComponent implements OnDestroy {
  readonly pins = input.required<MapPin[]>();
  readonly missing = input(0);
  readonly center = input<Coordinates | null>(null);
  readonly selected = output<string>();

  private readonly host = viewChild.required<ElementRef<HTMLElement>>('host');
  protected readonly failed = signal(false);
  private map: Leaflet.Map | null = null;
  private layer: Leaflet.LayerGroup | null = null;
  private leaflet: typeof Leaflet | null = null;

  constructor() {
    effect(() => { const pins = this.pins(); const center = this.center(); void this.render(pins, center); });
  }

  private async render(pins: MapPin[], center: Coordinates | null): Promise<void> {
    try {
      this.leaflet ??= await import('leaflet');
    } catch {
      this.failed.set(true);
      return;
    }
    const L = this.leaflet;
    if (!this.map) {
      this.map = L.map(this.host().nativeElement, { scrollWheelZoom: false }).setView([-29.31, 27.48], 7);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
      }).addTo(this.map);
      this.layer = L.layerGroup().addTo(this.map);
    }
    this.layer!.clearLayers();
    const points: Leaflet.LatLngExpression[] = [];
    for (const pin of pins) {
      const point: Leaflet.LatLngTuple = [pin.coordinates.lat, pin.coordinates.lng];
      points.push(point);
      const popup = document.createElement('div');
      const link = document.createElement('a');
      link.href = pin.url; link.textContent = pin.title; link.className = 'fw-semibold';
      if (/^https?:/.test(pin.url)) { link.target = '_blank'; link.rel = 'noopener'; }
      else link.addEventListener('click', (event) => { event.preventDefault(); this.selected.emit(pin.id); });
      const sub = document.createElement('div');
      sub.className = 'small text-muted';
      sub.textContent = pin.subtitle + (pin.rating ? ` · ★ ${pin.rating.toFixed(1)}` : '');
      popup.append(link, sub);
      L.circleMarker(point, { radius: 9, color: '#ffffff', weight: 2, fillColor: '#1f3a5f', fillOpacity: 0.95 })
        .bindPopup(popup).bindTooltip(pin.title).addTo(this.layer!);
    }
    if (center) {
      L.circleMarker([center.lat, center.lng], { radius: 6, color: '#0d6efd', weight: 3, fillOpacity: 0.3 }).bindTooltip('You are here').addTo(this.layer!);
      points.push([center.lat, center.lng]);
    }
    if (points.length === 1) this.map.setView(points[0], 13);
    else if (points.length > 1) this.map.fitBounds(L.latLngBounds(points), { padding: [32, 32], maxZoom: 14 });
    setTimeout(() => this.map?.invalidateSize(), 0);
  }

  ngOnDestroy(): void { this.map?.remove(); this.map = null; }
}
