import { PublicBookingPage } from './public-booking.page';

describe('PublicBookingPage.readableOn', () => {
  it('uses white text on dark brand colours', () => {
    expect(PublicBookingPage.readableOn('#1f3a5f')).toBe('#ffffff');
    expect(PublicBookingPage.readableOn('#000000')).toBe('#ffffff');
  });

  it('uses dark text on light brand colours', () => {
    expect(PublicBookingPage.readableOn('#f4d35e')).toBe('#14251f');
    expect(PublicBookingPage.readableOn('#ffffff')).toBe('#14251f');
    expect(PublicBookingPage.readableOn('#c8a96a')).toBe('#14251f');
  });

  it('falls back to white for invalid colours', () => {
    expect(PublicBookingPage.readableOn('not-a-colour')).toBe('#ffffff');
  });
});
