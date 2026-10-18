import { TestBed } from '@angular/core/testing';
import { StarRatingComponent } from './star-rating.component';

describe('StarRatingComponent', () => {
  function render(value: number, count: number | null = null): HTMLElement {
    const fixture = TestBed.createComponent(StarRatingComponent);
    fixture.componentRef.setInput('value', value);
    fixture.componentRef.setInput('count', count);
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  it('rounds to full and half stars', () => {
    const el = render(3.6, 12);
    expect(el.querySelectorAll('.bi-star-fill').length).toBe(3);
    expect(el.querySelectorAll('.bi-star-half').length).toBe(1);
    expect(el.querySelectorAll('.bi-star').length).toBe(1);
    expect(el.textContent).toContain('3.6');
    expect(el.textContent).toContain('(12)');
  });

  it('describes the rating for screen readers', () => {
    expect(render(5, 1).querySelector('[role="img"]')?.getAttribute('aria-label')).toBe('Rated 5.0 out of 5 from 1 review');
  });
});
