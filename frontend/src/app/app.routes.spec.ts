import { UrlSegment, UrlSegmentGroup } from '@angular/router';
import { publicOrganisationMatcher } from './app.routes';

describe('application route matching', () => {
  it('does not treat the accommodation workspace as a public organisation slug', () => {
    expect(
      publicOrganisationMatcher(
        [new UrlSegment('accommodation', {})],
        new UrlSegmentGroup([], {}),
        {},
      ),
    ).toBeNull();
  });

  it('still accepts a genuine public organisation slug', () => {
    const segment = new UrlSegment('mountain-lodge', {});
    expect(publicOrganisationMatcher([segment], new UrlSegmentGroup([], {}), {})?.consumed).toEqual(
      [segment],
    );
  });
});
