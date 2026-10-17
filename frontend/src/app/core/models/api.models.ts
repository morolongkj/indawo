/** Standard envelope returned by every Indawo API endpoint. */
export interface ApiEnvelope<T> {
  success: boolean;
  message: string;
  data: T;
  errors: Record<string, string> | unknown[];
  code?: string;
  meta?: { pagination?: Pagination };
}

export interface Pagination {
  page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface Page<T> {
  items: T[];
  pagination: Pagination;
}

export interface ListQuery {
  page?: number;
  per_page?: number;
  search?: string;
  sort?: string;
  direction?: 'asc' | 'desc';
  [filter: string]: string | number | boolean | undefined | null;
}

/** Normalised API error thrown by ApiService. */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly code: string,
    readonly errors: Record<string, string> = {},
  ) {
    super(message);
  }

  fieldError(field: string): string | null {
    return this.errors[field] ?? null;
  }
}

export interface TokenPair {
  access_token: string;
  refresh_token: string;
  expires_in: number;
  refresh_expires_in: number;
  token_type: 'Bearer';
}
