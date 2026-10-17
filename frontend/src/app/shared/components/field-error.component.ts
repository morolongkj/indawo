import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { AbstractControl } from '@angular/forms';
import { controlError } from '../utils/form-errors';

/** Shows the current validation message for a control. Re-evaluated on change detection. */
@Component({
  selector: 'app-field-error',
  changeDetection: ChangeDetectionStrategy.Default,
  template: `
    @if (message(); as msg) {
      <div class="invalid-feedback d-block">{{ msg }}</div>
    }
  `,
})
export class FieldErrorComponent {
  readonly control = input<AbstractControl | null>(null);
  readonly label = input('This field');

  protected message(): string | null {
    return controlError(this.control(), this.label());
  }
}
