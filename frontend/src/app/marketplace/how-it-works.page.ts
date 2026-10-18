import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { Meta, Title } from '@angular/platform-browser';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { PublicFooterComponent } from './public-footer.component';
import { PublicHeaderComponent } from './public-header.component';

type Audience = 'guests' | 'businesses';
interface Step { icon: string; title: string; text: string; points: string[]; }

/** /how-it-works — how booking on Indawo works for guests, and how businesses run on it. */
@Component({
  selector: 'app-how-it-works',
  imports: [RouterLink, PublicHeaderComponent, PublicFooterComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './how-it-works.page.html',
  styleUrl: './how-it-works.page.scss',
})
export class HowItWorksPage {
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  protected readonly audience = signal<Audience>(this.route.snapshot.queryParamMap.get('for') === 'businesses' ? 'businesses' : 'guests');

  protected readonly guestSteps: Step[] = [
    { icon: 'bi-compass', title: 'Discover', text: 'Search stays, venues and events across Lesotho and beyond.', points: ['Filter by destination, dates, guests and type', 'Switch to the map or search near you', 'Compare verified guest ratings'] },
    { icon: 'bi-calendar2-week', title: 'Check live availability', text: 'Pick your dates and see what is really free — no waiting for a reply.', points: ['Prices calculated instantly, nothing hidden', 'Rates per night, hour or day', 'Add extras like breakfast or transfers'] },
    { icon: 'bi-basket', title: 'Build your package', text: 'Planning a conference, wedding or retreat? Put everything in one request.', points: ['Halls, sports grounds and meeting rooms', 'Rooms for your guests', 'Catering from the venue’s menus'] },
    { icon: 'bi-send-check', title: 'Book directly', text: 'Send your request straight to the business — as yourself or for your organisation.', points: ['Instant confirmation where offered', 'Organisation bookings with tax details for invoices', 'Sending a request never charges you'] },
    { icon: 'bi-phone', title: 'Manage everything online', text: 'Your customer portal keeps every booking, invoice and ticket in one place.', points: ['Accept quotations and pay invoices', 'Upload proof of payment and download receipts', 'Show your ticket’s QR code at the door'] },
    { icon: 'bi-star', title: 'Share your experience', text: 'After your stay or event, leave a verified review to help others choose.', points: ['Only real guests can review', 'Businesses can reply publicly'] },
  ];

  protected readonly businessSteps: Step[] = [
    { icon: 'bi-shop-window', title: 'List your business', text: 'Create your account and start a free trial — no card needed.', points: ['Your own branded booking page', 'Logo, colours and header photo', 'Your own domain on supported plans'] },
    { icon: 'bi-grid-1x2', title: 'Switch on what you need', text: 'Indawo is modular: pay for the tools your business actually uses.', points: ['Rooms and accommodation', 'Venues, events and ticketing', 'Catering, housekeeping and operations'] },
    { icon: 'bi-sliders2', title: 'Set up your spaces and prices', text: 'Add rooms, halls and equipment once; Indawo handles availability.', points: ['Seasonal, weekday and promotional rates', 'Deposits, buffers and closures', 'Choose instant booking or approval'] },
    { icon: 'bi-inbox', title: 'Receive bookings everywhere', text: 'Take bookings from your page, the marketplace, phone and walk-ins in one calendar.', points: ['No double bookings', 'Recurring and package bookings', 'Quotations with version history'] },
    { icon: 'bi-people', title: 'Run the day', text: 'Every team works from the same up-to-date information.', points: ['Check-in, room allocation and housekeeping', 'Kitchen schedule and catering orders', 'Tasks created automatically for each booking'] },
    { icon: 'bi-cash-coin', title: 'Get paid and grow', text: 'Invoices, payments and reports — then let happy guests bring the next ones.', points: ['Deposits, receipts and refunds', 'Occupancy, revenue and event reports', 'Reviews, promotions and marketplace visibility'] },
  ];

  protected readonly faqs: { q: string; a: string; for: Audience }[] = [
    { for: 'guests', q: 'Does it cost anything to send a booking request?', a: 'No. Sending a request is free and never charges you. Depending on the business, your booking is confirmed straight away, or they confirm it, send a quotation or ask for a deposit first.' },
    { for: 'guests', q: 'How do I pay?', a: 'Each business chooses the payment methods it accepts, such as bank transfer (EFT) or cash. In your customer portal you can see the bank details, upload your proof of payment and download receipts.' },
    { for: 'guests', q: 'Can I book for my company or organisation?', a: 'Yes. When booking, choose “An organisation” and enter its name and tax or registration number. Invoices are then made out to the organisation, with you as the contact.' },
    { for: 'guests', q: 'How do I see or change my booking?', a: 'Use the link in your confirmation, or open the business’s customer portal and enter your email — we send you a secure sign-in link. You can view details, pay, and cancel requests that are not yet confirmed.' },
    { for: 'guests', q: 'Who do I contact with questions?', a: 'You book directly with the business, so contact them using the details on their booking page or in your portal.' },
    { for: 'businesses', q: 'How long is the free trial?', a: 'Every plan starts with a free trial (14 to 30 days, depending on the plan) with full access, so you can set up and take real bookings before you decide.' },
    { for: 'businesses', q: 'Do I have to appear in the marketplace?', a: 'No. Marketplace listing is optional. Your own booking page works on its own, and you can share its link anywhere — or serve it from your own domain.' },
    { for: 'businesses', q: 'Can my staff each have their own access?', a: 'Yes. Give each person a role (receptionist, housekeeper, finance officer and more) and limit them to their branches. Every role comes with its own downloadable user manual.' },
    { for: 'businesses', q: 'Is our data separate from other businesses?', a: 'Yes. Every organisation’s data is kept strictly separate, documents are stored privately, and every important action is recorded in an audit log.' },
  ];

  constructor() {
    inject(Title).setTitle('How it works · Indawo');
    inject(Meta).updateTag({ name: 'description', content: 'How booking stays, venues and events on Indawo works for guests, and how businesses run their bookings and operations on it.' });
  }

  protected setAudience(audience: Audience): void {
    this.audience.set(audience);
    void this.router.navigate([], { relativeTo: this.route, queryParams: { for: audience === 'businesses' ? 'businesses' : null }, replaceUrl: true });
  }
}
