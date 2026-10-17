<?php

namespace Tests\Feature;

use App\Models\TenantModel;
use App\Modules\Marketplace\Services\MarketplaceReferral;
use Tests\Support\Fixtures;
use Tests\Support\TestCase;

final class MonetisationTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private string $slug;
    private array $resource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('Market Venue');
        $this->slug = $this->tenant['tenant']['slug'];
        $this->resource = $this->makeResource($this->tenant, 'hourly', 1000);
        $this->expect($this->api('put', 'booking-settings', $this->tenant['token'], ['public_policy' => 'instant_confirmation', 'default_hold_minutes' => 60]), 200);
    }

    public function testMarketplaceReferralDrivesSourceAndCommissionLifecycle(): void
    {
        $ref = MarketplaceReferral::issue($this->tenant['tenant']['id']);
        $marketplace = $this->publicBooking(10, ['marketplace_ref' => $ref]);
        $forged = $this->publicBooking(12, ['marketplace_ref' => '9999999999.' . str_repeat('a', 32)]);
        $direct = $this->publicBooking(14);

        $sources = array_column($this->expect($this->api('get', 'bookings?per_page=10', $this->tenant['token']), 200)['data'], 'source', 'booking_number');
        $this->assertSame('marketplace', $sources[$marketplace['booking_number']]);
        $this->assertSame('public_booking_page', $sources[$forged['booking_number']]);
        $this->assertSame('public_booking_page', $sources[$direct['booking_number']]);

        // Default rules: marketplace 5%, public page 0% → exactly one commission.
        $platform = $this->platformToken();
        $commissions = $this->json($this->api('get', 'platform/commissions', $platform));
        $this->assertCount(1, $commissions['data']);
        $row = $commissions['data'][0];
        $this->assertSame('pending', $row['status']);
        $this->assertEquals(5.0, $row['commission_percentage']);
        $this->assertEquals(100.0, $row['commission_amount']); // 5% of 2 hours × M1000
        $this->assertSame('Market Venue', $row['tenant_name']);

        $this->assertApiError($this->api('post', 'platform/commissions/settle', $platform, ['ids' => [$row['id']], 'reference' => 'SET-1']), 409, 'COMMISSION_NOT_EARNED');
        $bookingId = $row['booking_id'];
        $this->expect($this->api('post', "bookings/{$bookingId}/start", $this->tenant['token']), 200);
        $this->expect($this->api('post', "bookings/{$bookingId}/complete", $this->tenant['token']), 200);
        $this->assertSame('earned', $this->json($this->api('get', 'platform/commissions', $platform))['data'][0]['status']);
        $this->expect($this->api('post', 'platform/commissions/settle', $platform, ['ids' => [$row['id']], 'reference' => 'SET-2026-10']), 200);
        $tenantView = $this->expect($this->api('get', 'marketplace/commissions', $this->tenant['token']), 200)['data'];
        $this->assertSame('settled', $tenantView[0]['status']);
        $this->assertSame('SET-2026-10', $tenantView[0]['settlement_reference']);
    }

    public function testCommissionRatesAreConfigurableAndCancellationReverses(): void
    {
        $platform = $this->platformToken();
        $this->expect($this->api('put', 'platform/settings', $platform, ['commission_rates' => ['public_booking_page' => 2.5, 'marketplace' => 8], 'commission_platform_fee' => 15]), 200);
        $this->assertApiError($this->api('put', 'platform/settings', $platform, ['commission_rates' => ['marketplace' => 90]]), 422);
        $direct = $this->publicBooking(20);
        $row = $this->json($this->api('get', 'platform/commissions', $platform))['data'][0];
        $this->assertEquals(2.5, $row['commission_percentage']);
        $this->assertEquals(50.0, $row['commission_amount']);
        $this->assertEquals(0.0, $row['platform_fee']);

        $booking = current(array_filter($this->expect($this->api('get', 'bookings', $this->tenant['token']), 200)['data'], static fn ($b) => $b['booking_number'] === $direct['booking_number']));
        $this->expect($this->api('post', "bookings/{$booking['id']}/cancel", $this->tenant['token'], ['reason' => 'Changed plans']), 200);
        $this->assertSame('reversed', $this->json($this->api('get', 'platform/commissions', $platform))['data'][0]['status']);

        // Internal bookings never carry commission.
        $customer = $this->makeCustomer($this->tenant);
        $internal = $this->makeBooking($this->tenant, $customer['id'], $this->resource['id'], 1, 30);
        $this->expect($this->api('post', "bookings/{$internal['id']}/confirm", $this->tenant['token']), 200);
        $this->assertCount(1, $this->json($this->api('get', 'platform/commissions', $platform))['data']);
    }

    public function testPromotionsAffectDiscoveryAndAdvertsTrackClicks(): void
    {
        $this->expect($this->api('put', 'marketplace/profile', $this->tenant['token'], ['marketplace_enabled' => true, 'public_profile_enabled' => true, 'headline' => 'Great venue']), 200);
        $platform = $this->platformToken();
        $this->assertApiError($this->api('post', 'platform/promotions', $platform, [
            'tenant_id' => $this->tenant['tenant']['id'], 'promotion_type' => 'featured_resource', 'resource_id' => $this->makeResource($this->createTenant('Other'), 'hourly', 10)['id'],
        ]), 422);
        $promotion = $this->expect($this->api('post', 'platform/promotions', $platform, [
            'tenant_id' => $this->tenant['tenant']['id'], 'promotion_type' => 'featured_resource', 'resource_id' => $this->resource['id'],
            'status' => 'active', 'priority' => 5, 'price' => 250, 'currency' => 'USD', 'billing_reference' => 'PROMO-1', 'payment_status' => 'paid',
        ]), 201)['data'];
        $this->assertSame('paid', $promotion['payment_status']);

        $home = $this->expect($this->api('get', 'public/home'), 200)['data'];
        $this->assertSame($this->resource['id'], $home['promotedListings'][0]['id']);
        $this->assertNotEmpty($home['featuredTenants'][0]['marketplace_ref']);
        $this->assertTrue(MarketplaceReferral::isValid($this->tenant['tenant']['id'], $home['featuredTenants'][0]['marketplace_ref']));

        $advert = db_connect()->table('adverts');
        $id = \App\Core\Support\Uuid::v7();
        $advert->insert(['id' => $id, 'title' => 'Ad', 'image_path' => 'uploads/ad.png', 'target_url' => 'https://example.test/offer', 'placement' => 'HOME_MID_BANNER',
            'advert_type' => 'banner', 'advertiser_name' => 'Sponsor', 'status' => 'active', 'priority' => 1, 'created_at' => date('Y-m-d H:i:s')]);
        $this->expect($this->api('post', 'public/adverts/impressions', null, ['ids' => [$id, 'not-a-uuid']]), 200);
        $click = $this->api('get', "public/adverts/{$id}/click");
        $click->assertRedirectTo('https://example.test/offer');
        $row = db_connect()->table('adverts')->where('id', $id)->get()->getRowArray();
        $this->assertSame(1, (int) $row['impressions']);
        $this->assertSame(1, (int) $row['clicks']);
    }

    public function testManualSubscriptionPaymentRenewsAndReactivates(): void
    {
        $platform = $this->platformToken();
        $tenantId = $this->tenant['tenant']['id'];
        (new TenantModel())->update($tenantId, ['status' => 'suspended']);
        $this->assertApiError($this->api('get', 'bookings', $this->tenant['token']), 403);
        // Suspended: public page hidden by default and bookings refused.
        $this->assertApiError($this->api('get', "public/{$this->slug}/booking-options"), 404);
        $this->expect($this->api('put', 'platform/settings', $platform, ['suspended_public_profile' => true]), 200);
        $this->expect($this->api('get', "public/{$this->slug}/booking-options"), 200);
        $this->assertApiError($this->api('post', "public/{$this->slug}/bookings", null, ['customer' => ['name' => 'x'], 'items' => []]), 404);

        $result = $this->expect($this->api('post', "platform/tenants/{$tenantId}/subscription-payments", $platform, ['amount' => 199, 'method' => 'bank_transfer', 'reference' => 'EFT-SUB-1']), 201)['data'];
        $this->assertSame('active', $result['tenant_status']);
        $this->expect($this->api('get', 'bookings', $this->tenant['token']), 200);
        $this->assertApiError($this->api('post', "platform/tenants/{$tenantId}/subscription-payments", $platform, ['amount' => 199, 'reference' => 'EFT-SUB-1']), 409, 'DUPLICATE_REFERENCE');
        $this->assertCount(1, $this->expect($this->api('get', "platform/tenants/{$tenantId}/subscription-payments", $platform), 200)['data']);

        $dashboard = $this->expect($this->api('get', 'platform/dashboard', $platform), 200)['data'];
        $this->assertArrayHasKey('mrr_estimate', $dashboard);
        $this->assertSame('USD', $dashboard['mrr_estimate'][0]['currency']);
        $this->assertArrayHasKey('active_promotions', $dashboard);
    }

    private function publicBooking(int $daysAhead, array $extra = []): array
    {
        $date = date('Y-m-d', strtotime("+{$daysAhead} days"));

        return $this->expect($this->api('post', "public/{$this->slug}/bookings", null, [
            'customer' => ['name' => 'Market Guest', 'email' => "guest{$daysAhead}@example.test", 'phone' => '555'],
            'items' => [['resource_id' => $this->resource['id'], 'start' => "{$date} 10:00:00", 'end' => "{$date} 12:00:00"]],
            ...$extra,
        ]), 201)['data'];
    }
}
