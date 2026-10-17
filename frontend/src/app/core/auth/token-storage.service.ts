import { Injectable } from '@angular/core';
import { TokenPair } from '../models/api.models';

export type SessionKind = 'tenant' | 'platform';

interface StoredSession {
  kind: SessionKind;
  accessToken: string;
  refreshToken: string;
  expiresAt: number;
}

/**
 * Token persistence. The access token is short-lived (15 min); the refresh
 * token rotates on every use and is revoked server-side on reuse. Storage is
 * abstracted so a Capacitor app can swap in secure native storage.
 */
@Injectable({ providedIn: 'root' })
export class TokenStorageService {
  private readonly key = 'indawo.session';
  private cache: StoredSession | null = null;

  save(kind: SessionKind, pair: TokenPair): void {
    this.cache = {
      kind,
      accessToken: pair.access_token,
      refreshToken: pair.refresh_token,
      expiresAt: Date.now() + pair.expires_in * 1000,
    };
    try {
      localStorage.setItem(this.key, JSON.stringify(this.cache));
    } catch {
      /* storage unavailable (private mode) — keep in memory only */
    }
  }

  read(): StoredSession | null {
    if (this.cache) {
      return this.cache;
    }
    try {
      const raw = localStorage.getItem(this.key);
      this.cache = raw ? (JSON.parse(raw) as StoredSession) : null;
    } catch {
      this.cache = null;
    }
    return this.cache;
  }

  clear(): void {
    this.cache = null;
    try {
      localStorage.removeItem(this.key);
    } catch {
      /* ignore */
    }
  }
}
