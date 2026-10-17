import { Injectable, inject } from '@angular/core';
import { SessionService } from '../auth/session.service';

/**
 * Frontend module checks: moduleService.isEnabled('ticketing').
 * UI convenience only — the backend independently rejects disabled modules.
 */
@Injectable({ providedIn: 'root' })
export class ModuleService {
  private readonly session = inject(SessionService);

  isEnabled(moduleKey: string): boolean {
    return this.session.hasModule(moduleKey);
  }

  allEnabled(moduleKeys: string[]): boolean {
    return moduleKeys.every((k) => this.isEnabled(k));
  }
}
