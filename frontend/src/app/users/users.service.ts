import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../core/services/api.service';
import { ListQuery, Page } from '../core/models/api.models';

export interface StaffUser {
  id: string;
  tenant_id: string;
  name: string;
  email: string;
  phone: string | null;
  job_title: string | null;
  status: 'active' | 'disabled';
  all_branches: boolean;
  last_login_at: string | null;
  created_at: string;
  role_ids: string[];
  roles: { id: string; name: string }[];
  branch_ids: string[];
}

export interface UserInput {
  name?: string;
  email?: string;
  phone?: string | null;
  job_title?: string | null;
  password?: string;
  status?: 'active' | 'disabled';
  role_ids?: string[];
  all_branches?: boolean;
  branch_ids?: string[];
}

export interface Role {
  id: string;
  name: string;
  slug: string;
  description: string | null;
  is_system: boolean;
  is_locked: boolean;
  permissions: string[];
  users_count: number;
}

export interface PermissionGroup {
  module_key: string;
  module_name: string;
  permissions: { key: string; description: string }[];
}

@Injectable({ providedIn: 'root' })
export class UsersService {
  private readonly api = inject(ApiService);

  list(query: ListQuery = {}): Observable<Page<StaffUser>> {
    return this.api.page<StaffUser>('users', query);
  }

  create(input: UserInput): Observable<StaffUser> {
    return this.api.post<StaffUser>('users', input);
  }

  update(id: string, input: UserInput): Observable<StaffUser> {
    return this.api.put<StaffUser>(`users/${id}`, input);
  }

  delete(id: string): Observable<null> {
    return this.api.delete(`users/${id}`);
  }
}

@Injectable({ providedIn: 'root' })
export class RolesService {
  private readonly api = inject(ApiService);

  list(): Observable<Role[]> {
    return this.api.get<Role[]>('roles');
  }

  create(input: { name: string; description?: string; permissions: string[] }): Observable<Role> {
    return this.api.post<Role>('roles', input);
  }

  update(id: string, input: { name?: string; description?: string; permissions?: string[] }): Observable<Role> {
    return this.api.put<Role>(`roles/${id}`, input);
  }

  delete(id: string): Observable<null> {
    return this.api.delete(`roles/${id}`);
  }

  permissionCatalog(): Observable<PermissionGroup[]> {
    return this.api.get<PermissionGroup[]>('permissions');
  }
}
