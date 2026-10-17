import { Injectable, inject } from '@angular/core';
import { SessionService } from '../auth/session.service';

/** Permission checks by key (never by role name). */
@Injectable({ providedIn: 'root' })
export class PermissionService {
  private readonly session = inject(SessionService);

  can(permission: string): boolean {
    return this.session.hasPermission(permission);
  }

  canAny(permissions: string[]): boolean {
    return permissions.some((p) => this.can(p));
  }
}
