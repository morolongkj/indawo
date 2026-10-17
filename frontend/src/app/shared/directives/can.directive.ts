import { Directive, TemplateRef, ViewContainerRef, effect, inject, input } from '@angular/core';
import { SessionService } from '../../core/auth/session.service';

/**
 * Renders content only when the user holds the permission (or any of them).
 *   <button *appCan="'branch.create'">New branch</button>
 */
@Directive({ selector: '[appCan]' })
export class CanDirective {
  readonly appCan = input.required<string | string[]>();

  private readonly session = inject(SessionService);
  private readonly template = inject(TemplateRef);
  private readonly container = inject(ViewContainerRef);
  private shown = false;

  constructor() {
    effect(() => {
      const required = this.appCan();
      const list = Array.isArray(required) ? required : [required];
      const allowed = list.some((p) => this.session.hasPermission(p));
      if (allowed && !this.shown) {
        this.container.createEmbeddedView(this.template);
        this.shown = true;
      } else if (!allowed && this.shown) {
        this.container.clear();
        this.shown = false;
      }
    });
  }
}
