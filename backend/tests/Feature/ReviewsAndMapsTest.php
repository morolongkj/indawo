<?php

namespace Tests\Feature;

use App\Core\Mail\Mailer;
use App\Modules\Marketplace\Services\MarketplaceDiscoveryService;
use App\Modules\Marketplace\Services\ReviewService;
use Tests\Support\TestCase;

final class ReviewsAndMapsTest extends TestCase
{
    public function testCompletedBookingCanBeReviewedOnceAndShowsPublicly(): void
    {
        [$tenant, $fixture] = $this->listedTenant('Review Lodge', -29.31, 27.48);
        $booking = $this->completedBooking($tenant, $fixture);
        $pending = $this->booking($tenant, $fixture, 14);
        $session = $this->portalSession($tenant, 'guest@review-lodge.test');

        $portal = $this->expect($this->api('get', 'portal/reviews', $session), 200)['data'];
        $this->assertSame([$booking['id']], array_column($portal['reviewable'], 'id'));

        $this->assertApiError($this->api('post', 'portal/reviews', $session, ['booking_id' => $pending['id'], 'rating' => 5]), 409, 'REVIEW_NOT_ALLOWED');
        $review = $this->expect($this->api('post', 'portal/reviews', $session, [
            'booking_id' => $booking['id'], 'rating' => 4, 'title' => 'Great hall', 'body' => '<b>Lovely</b> staff and a quiet room.',
        ]), 201)['data'];
        $this->assertSame('published', $review['status']);
        $this->assertSame('Thabo M.', $review['reviewer_name']);
        $this->assertSame('Lovely staff and a quiet room.', $review['body']);
        $this->assertApiError($this->api('post', 'portal/reviews', $session, ['booking_id' => $booking['id'], 'rating' => 2]), 409, 'REVIEW_EXISTS');

        $slug = $tenant['tenant']['slug'];
        $public = $this->json($this->api('get', "public/{$slug}/reviews"));
        $this->assertCount(1, $public['data']);
        $this->assertArrayNotHasKey('customer_id', $public['data'][0]);
        $this->assertSame(4.0, (float) $public['meta']['summary']['average']);
        $this->assertSame(1, $public['meta']['summary']['distribution'][4]);

        $this->expect($this->api('put', "marketplace/reviews/{$review['id']}/response", $tenant['token'], ['response' => 'Thank you for visiting!']), 200);
        $this->assertSame('Thank you for visiting!', $this->json($this->api('get', "public/{$slug}/reviews"))['data'][0]['response']);

        $this->expect($this->api('post', "marketplace/reviews/{$review['id']}/status", $tenant['token'], ['status' => 'hidden']), 200);
        $this->assertSame(0, $this->json($this->api('get', "public/{$slug}/reviews"))['meta']['summary']['count']);
    }

    public function testModeratedReviewsWaitForApproval(): void
    {
        [$tenant, $fixture] = $this->listedTenant('Moderated Lodge');
        $this->assertTrue($this->expect($this->api('put', 'marketplace/profile', $tenant['token'], ['review_moderation' => true]), 200)['data']['review_moderation']);
        $booking = $this->completedBooking($tenant, $fixture);
        $session = $this->portalSession($tenant, 'guest@moderated-lodge.test');

        $review = $this->expect($this->api('post', 'portal/reviews', $session, ['booking_id' => $booking['id'], 'rating' => 5]), 201)['data'];
        $this->assertSame('pending', $review['status']);
        $this->assertSame([], $this->json($this->api('get', "public/{$tenant['tenant']['slug']}/reviews"))['data']);

        $this->expect($this->api('post', "marketplace/reviews/{$review['id']}/status", $tenant['token'], ['status' => 'published']), 200);
        $this->assertCount(1, $this->json($this->api('get', "public/{$tenant['tenant']['slug']}/reviews"))['data']);
    }

    public function testMarketplaceSearchCarriesRatingsAndFiltersByDistance(): void
    {
        [$maseru, $fixture] = $this->listedTenant('Maseru Map Venue', -29.3167, 27.4833);
        [$leribe] = $this->listedTenant('Leribe Map Venue', -28.8718, 28.0450);
        $booking = $this->completedBooking($maseru, $fixture);
        $session = $this->portalSession($maseru, 'guest@maseru-map-venue.test');
        $this->expect($this->api('post', 'portal/reviews', $session, ['booking_id' => $booking['id'], 'rating' => 5]), 201);

        $all = $this->expect($this->api('get', 'public/search?intent=venues'), 200)['data']['items'];
        $mine = array_values(array_filter($all, static fn ($i) => $i['tenant']['id'] === $maseru['tenant']['id']));
        $this->assertSame(['lat' => -29.3167, 'lng' => 27.4833], $mine[0]['coordinates']);
        $this->assertSame(5.0, (float) $mine[0]['rating']['average']);
        $this->assertSame(1, $mine[0]['tenant']['rating']['count']);

        $near = $this->expect($this->api('get', 'public/search?intent=venues&near_lat=-29.31&near_lng=27.48&radius_km=20&sort=distance'), 200)['data']['items'];
        $tenants = array_unique(array_column(array_column($near, 'tenant'), 'id'));
        $this->assertContains($maseru['tenant']['id'], $tenants);
        $this->assertNotContains($leribe['tenant']['id'], $tenants);
        $this->assertLessThan(2, $near[0]['distance_km']);

        $profile = $this->expect($this->api('get', "public/{$maseru['tenant']['slug']}/profile"), 200)['data'];
        $this->assertSame(-29.3167, $profile['locations'][0]['lat']);

        $rated = $this->expect($this->api('get', 'public/search?intent=venues&min_rating=4'), 200)['data']['items'];
        $this->assertSame([$maseru['tenant']['id']], array_values(array_unique(array_column(array_column($rated, 'tenant'), 'id'))));
    }

    public function testHelpers(): void
    {
        $this->assertSame('Thabo M.', ReviewService::shortName('  Thabo   Mokoena '));
        $this->assertSame('Palesa', ReviewService::shortName('Palesa'));
        $this->assertEqualsWithDelta(73.7, MarketplaceDiscoveryService::distanceKm(-29.3167, 27.4833, -28.8718, 28.0450), 1.0);
    }

    private function listedTenant(string $name, ?float $lat = null, ?float $lng = null): array
    {
        $tenant = $this->createTenant($name);
        $this->expect($this->api('put', 'marketplace/profile', $tenant['token'], ['marketplace_enabled' => true, 'public_profile_enabled' => true]), 200);
        $branches = $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'];
        if ($lat !== null) {
            $this->expect($this->api('put', "branches/{$branches[0]['id']}", $tenant['token'], ['latitude' => $lat, 'longitude' => $lng, 'city' => 'Maseru']), 200);
        }
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === 'hourly'));
        $resource = $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $branches[0]['id'], 'resource_type_id' => $type['id'], 'name' => 'Main Hall', 'code' => 'HALL',
            'booking_mode' => 'hourly', 'price' => 100, 'currency' => 'LSL', 'publicly_bookable' => true, 'capacity' => 100,
        ]), 201)['data'];
        $email = 'guest@' . strtolower(str_replace(' ', '-', $name)) . '.test';
        $customer = $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'individual', 'name' => 'Thabo Mokoena', 'email' => $email]), 201)['data'];

        return [$tenant, ['branch_id' => $branches[0]['id'], 'resource_id' => $resource['id'], 'customer_id' => $customer['id']]];
    }

    private function booking(array $tenant, array $fixture, int $hour): array
    {
        $day = date('Y-m-d', strtotime('+5 days'));

        return $this->expect($this->api('post', 'bookings', $tenant['token'], [
            'customer_id' => $fixture['customer_id'], 'branch_id' => $fixture['branch_id'], 'title' => 'Workshop',
            'items' => [['resource_id' => $fixture['resource_id'], 'start' => sprintf('%s %02d:00:00', $day, $hour), 'end' => sprintf('%s %02d:00:00', $day, $hour + 1)]],
        ]), 201)['data'];
    }

    private function completedBooking(array $tenant, array $fixture): array
    {
        $booking = $this->booking($tenant, $fixture, 9);
        foreach (['submit', 'confirm', 'check-in', 'complete'] as $step) {
            $this->expect($this->api('post', "bookings/{$booking['id']}/{$step}", $tenant['token']), 200);
        }

        return $booking;
    }

    private function portalSession(array $tenant, string $email): string
    {
        Mailer::reset();
        $slug = $tenant['tenant']['slug'];
        $this->expect($this->api('post', "public/{$slug}/portal/request-link", null, ['email' => $email]), 200);
        preg_match('/token=([A-Za-z0-9_-]+)/', html_entity_decode(Mailer::captured()[0]['html'] ?? ''), $m);

        return $this->expect($this->api('post', "public/{$slug}/portal/session", null, ['token' => $m[1]]), 200)['data']['access_token'];
    }
}
