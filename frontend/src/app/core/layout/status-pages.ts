import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { EmptyStateComponent } from '../../shared/components/empty-state.component';

@Component({
  selector: 'app-forbidden-page',
  imports: [RouterLink, EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `<div class="card"><app-empty-state icon="bi-shield-lock" title="You don't have access to this page" message="Ask your organisation admin if you need this permission."><a routerLink="/dashboard" class="btn btn-primary btn-sm">Back to dashboard</a></app-empty-state></div>`,
})
export class ForbiddenPage {}

@Component({
  selector: 'app-unavailable-page',
  imports: [RouterLink, EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `<div class="card"><app-empty-state icon="bi-puzzle" title="This module isn't enabled" message="An administrator can enable it under Settings → Modules, if your plan includes it."><a routerLink="/dashboard" class="btn btn-primary btn-sm">Back to dashboard</a></app-empty-state></div>`,
})
export class ModuleUnavailablePage {}

@Component({
  selector: 'app-not-found-page',
  imports: [RouterLink, EmptyStateComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `<div class="container py-5"><div class="card"><app-empty-state icon="bi-signpost-split" title="Page not found" message="The page you're looking for doesn't exist."><a routerLink="/" class="btn btn-primary btn-sm">Go home</a></app-empty-state></div></div>`,
})
export class NotFoundPage {}
