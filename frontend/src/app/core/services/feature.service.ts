import { Injectable, inject } from '@angular/core';
import { SessionService } from '../auth/session.service';

/** Feature flags (small options inside modules), distinct from modules. */
@Injectable({ providedIn: 'root' })
export class FeatureService {
  private readonly session = inject(SessionService);

  isEnabled(featureKey: string): boolean {
    return this.session.hasFeature(featureKey);
  }
}
