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
 * token rotates on every use; the server honours a just-rotated token for a
 * short grace period so parallel tabs don't sign each other out. Storage is
 * abstracted so a Capacitor app can swap in secure native storage.
 */
@Injectable({ providedIn: 'root' })
export class TokenStorageService {
  private readonly key = 'indawo.session';
  private cache: StoredSession | null = null;

  private persisted = false;

  save(kind: SessionKind, pair: TokenPair): void {
    this.cache = {
      kind,
      accessToken: pair.access_token,
      refreshToken: pair.refresh_token,
      expiresAt: Date.now() + pair.expires_in * 1000,
    };
    try {
      localStorage.setItem(this.key, JSON.stringify(this.cache));
      this.persisted = true;
    } catch {
      /* storage unavailable (private mode) — keep in memory only */
      this.persisted = false;
    }
  }

  /**
   * Always reads through to localStorage so a token rotated (or a sign-out) in
   * another tab is picked up immediately instead of using a stale copy.
   */
  read(): StoredSession | null {
    try {
      const raw = localStorage.getItem(this.key);
      if (raw !== null || this.persisted || !this.cache) {
        this.cache = raw ? (JSON.parse(raw) as StoredSession) : null;
        this.persisted = raw !== null;
      }
    } catch {
      /* storage unavailable — fall back to the in-memory copy */
    }
    return this.cache;
  }

  clear(): void {
    this.cache = null;
    this.persisted = false;
    try {
      localStorage.removeItem(this.key);
    } catch {
      /* ignore */
    }
  }
}
