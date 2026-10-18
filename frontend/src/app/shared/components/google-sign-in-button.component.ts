import { ChangeDetectionStrategy, Component, ElementRef, effect, input, output, signal, viewChild } from '@angular/core';

interface GoogleId {
  initialize(config: { client_id: string; callback: (response: { credential: string }) => void; ux_mode?: 'popup'; auto_select?: boolean; cancel_on_tap_outside?: boolean }): void;
  renderButton(parent: HTMLElement, options: Record<string, unknown>): void;
}
declare global { interface Window { google?: { accounts: { id: GoogleId } } } }

const SCRIPT = 'https://accounts.google.com/gsi/client';
let loader: Promise<void> | null = null;

/** Loads Google Identity Services once per page. */
function loadGoogle(): Promise<void> {
  loader ??= new Promise<void>((resolve, reject) => {
    if (window.google?.accounts?.id) { resolve(); return; }
    const script = document.createElement('script');
    script.src = SCRIPT; script.async = true; script.defer = true;
    script.onload = () => resolve();
    script.onerror = () => { loader = null; reject(new Error('Google sign-in could not be loaded.')); };
    document.head.appendChild(script);
  });
  return loader;
}

/** Official "Sign in with Google" button; emits the ID token (credential) for the API to verify. */
@Component({
  selector: 'app-google-sign-in-button',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div #host class="d-flex justify-content-center" style="min-height: 44px"></div>
    @if (failed()) { <p class="small text-muted-2 text-center mb-0">Google sign-in is unavailable right now. Use your email instead.</p> }
  `,
})
export class GoogleSignInButtonComponent {
  readonly clientId = input.required<string>();
  readonly text = input<'signin_with' | 'continue_with' | 'signup_with'>('continue_with');
  readonly credential = output<string>();
  private readonly host = viewChild.required<ElementRef<HTMLElement>>('host');
  protected readonly failed = signal(false);

  constructor() {
    effect(() => {
      const clientId = this.clientId(); const text = this.text(); const host = this.host().nativeElement;
      loadGoogle().then(() => {
        const id = window.google!.accounts.id;
        id.initialize({ client_id: clientId, ux_mode: 'popup', auto_select: false, cancel_on_tap_outside: true, callback: (response) => this.credential.emit(response.credential) });
        host.replaceChildren();
        id.renderButton(host, { type: 'standard', theme: 'outline', size: 'large', shape: 'pill', text, logo_alignment: 'left', width: Math.min(host.clientWidth || 320, 400) });
      }).catch(() => this.failed.set(true));
    });
  }
}
