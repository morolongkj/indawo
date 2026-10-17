import { AbstractControl, FormGroup } from '@angular/forms';
import { ApiError } from '../../core/models/api.models';

/** Push server-side validation errors (422) onto matching form controls. */
export function applyServerErrors(form: FormGroup, error: unknown): void {
  if (!(error instanceof ApiError)) {
    return;
  }
  for (const [field, message] of Object.entries(error.errors)) {
    const control = form.get(field);
    if (control) {
      control.setErrors({ ...(control.errors ?? {}), server: message });
      control.markAsTouched();
    }
  }
}

/** Human-readable first error for a control, or null. */
export function controlError(control: AbstractControl | null, label = 'This field'): string | null {
  if (!control || !control.errors || !(control.touched || control.dirty)) {
    return null;
  }
  const e = control.errors;
  if (e['server']) return e['server'];
  if (e['required']) return `${label} is required.`;
  if (e['email']) return 'Enter a valid email address.';
  if (e['minlength']) return `${label} must be at least ${e['minlength'].requiredLength} characters.`;
  if (e['maxlength']) return `${label} must be at most ${e['maxlength'].requiredLength} characters.`;
  if (e['pattern']) return `${label} has an invalid format.`;
  return `${label} is invalid.`;
}

export function errorMessage(error: unknown, fallback = 'Something went wrong.'): string {
  return error instanceof ApiError ? error.message : fallback;
}
