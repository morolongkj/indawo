import { Directive, TemplateRef, ViewContainerRef, effect, inject, input } from '@angular/core';
import { SessionService } from '../../core/auth/session.service';

/**
 * Renders content only when a module is enabled for the tenant.
 *   <app-card *appIfModule="'accommodation'" />
 */
@Directive({ selector: '[appIfModule]' })
export class IfModuleDirective {
  readonly appIfModule = input.required<string>();

  private readonly session = inject(SessionService);
  private readonly template = inject(TemplateRef);
  private readonly container = inject(ViewContainerRef);
  private shown = false;

  constructor() {
    effect(() => {
      const enabled = this.session.hasModule(this.appIfModule());
      if (enabled && !this.shown) {
        this.container.createEmbeddedView(this.template);
        this.shown = true;
      } else if (!enabled && this.shown) {
        this.container.clear();
        this.shown = false;
      }
    });
  }
}
