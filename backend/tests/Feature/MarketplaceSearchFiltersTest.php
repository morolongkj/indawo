<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

/** Booking.com-style filters, facet counts, sorting and server-side paging. */
final class MarketplaceSearchFiltersTest extends TestCase
{
    public function testVenueFiltersFacetsSortingAndPaging(): void
    {
        $tenant = $this->listedTenant('Filter Venues');
        $token = $tenant['token'];
        $branch = $this->expect($this->api('get', 'branches', $token), 200)['data'][0]['id'];
        $types = $this->expect($this->api('get', 'resource-types', $token), 200)['data'];
        $hourly = current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === 'hourly'));
        $projector = $this->amenity($token, 'Projector');
        $parking = $this->amenity($token, 'Parking');
        foreach ([['Hall A', 100, [$projector, $parking], false], ['Hall B', 300, [$projector], true], ['Room C', 50, [], false]] as $i => [$name, $price, $amenities, $approval]) {
            $this->expect($this->api('post', 'resources', $token, [
                'branch_id' => $branch, 'resource_type_id' => $hourly['id'], 'name' => $name, 'code' => 'V' . $i, 'booking_mode' => 'hourly',
                'price' => $price, 'currency' => 'LSL', 'publicly_bookable' => true, 'requires_approval' => $approval, 'amenity_ids' => $amenities,
            ]), 201);
        }
        $this->expect($this->api('put', 'booking-settings', $token, ['public_policy' => 'instant_confirmation', 'default_hold_minutes' => 60]), 200);

        $all = $this->search('intent=venues&per_page=12');
        $this->assertSame(3, $all['total']);
        $this->assertSame(1, $all['last_page']);
        $this->assertSame(['value' => 'Projector', 'count' => 2], $all['facets']['amenities'][0]);
        $this->assertSame(2, $all['facets']['popular']['instant']);
        $this->assertSame(['min' => 50.0, 'max' => 300.0], array_map('floatval', $all['facets']['price']));

        $this->assertSame(['Hall A'], $this->names('intent=venues&amenities=Projector,Parking'));
        $this->assertSame(['Hall A', 'Hall B'], $this->names('intent=venues&price_min=80&price_max=400&sort=price_asc'));
        $this->assertSame(['Hall B', 'Hall A', 'Room C'], $this->names('intent=venues&sort=price_desc'));
        $this->assertSame(['Room C', 'Hall A'], $this->names('intent=venues&instant=1&sort=price_asc'));
        $this->assertSame([], $this->names('intent=venues&types=Nonexistent'));
        // Facets come from the base result, so they stay put while filters narrow the list.
        $this->assertSame(3, array_sum(array_column($this->search('intent=venues&amenities=Parking')['facets']['types'], 'count')));
    }

    public function testPagesAreCutOnTheServer(): void
    {
        $tenant = $this->listedTenant('Paging Venues');
        $branch = $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'][0]['id'];
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $hourly = current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === 'hourly'));
        for ($i = 1; $i <= 14; $i++) {
            $this->expect($this->api('post', 'resources', $tenant['token'], [
                'branch_id' => $branch, 'resource_type_id' => $hourly['id'], 'name' => sprintf('Room %02d', $i), 'code' => 'P' . $i,
                'booking_mode' => 'hourly', 'price' => $i * 10, 'currency' => 'LSL', 'publicly_bookable' => true,
            ]), 201);
        }
        $page2 = $this->search('intent=venues&per_page=12&page=2&sort=price_asc');
        $this->assertSame(14, $page2['total']);
        $this->assertSame(2, $page2['last_page']);
        $this->assertSame(['Room 13', 'Room 14'], array_column($page2['items'], 'name'));
        // Out-of-range pages land on the last page.
        $this->assertSame(2, $this->search('intent=venues&per_page=12&page=9')['page']);
        $this->assertApiError($this->api('get', 'public/search?intent=venues&per_page=500'), 422);
    }

    public function testStayFiltersPickTheMatchingRatePlan(): void
    {
        $tenant = $this->listedTenant('Filter Lodge');
        $token = $tenant['token'];
        $branch = $this->expect($this->api('get', 'branches', $token), 200)['data'][0]['id'];
        $type = $this->expect($this->api('post', 'accommodation/room-types', $token, [
            'branch_id' => $branch, 'name' => 'Garden Room', 'code' => 'GDN', 'maximum_adults' => 2, 'maximum_children' => 0,
            'maximum_occupancy' => 2, 'base_rate' => 600, 'currency' => 'LSL', 'minimum_stay_nights' => 1, 'publicly_bookable' => true,
        ]), 201)['data'];
        $this->expect($this->api('post', 'accommodation/rooms', $token, ['branch_id' => $branch, 'room_type_id' => $type['id'], 'room_number' => '1', 'floor' => '1']), 201);
        $roomOnly = $this->expect($this->api('post', 'accommodation/rate-plans', $token, ['name' => 'Saver', 'code' => 'SV', 'meal_plan' => 'room_only', 'refundable' => false, 'active' => true]), 201)['data'];
        $bb = $this->expect($this->api('post', 'accommodation/rate-plans', $token, ['name' => 'Bed & Breakfast', 'code' => 'BB', 'meal_plan' => 'breakfast', 'refundable' => true, 'active' => true]), 201)['data'];
        $this->expect($this->api('post', 'accommodation/rates', $token, ['room_type_id' => $type['id'], 'rate_plan_id' => $roomOnly['id'], 'name' => 'Saver', 'amount' => 500, 'rate_kind' => 'base', 'active' => true]), 201);
        $this->expect($this->api('post', 'accommodation/rates', $token, ['room_type_id' => $type['id'], 'rate_plan_id' => $bb['id'], 'name' => 'BB', 'amount' => 700, 'rate_kind' => 'base', 'active' => true]), 201);
        $dates = 'start=' . date('Y-m-d', strtotime('+30 days')) . '&end=' . date('Y-m-d', strtotime('+32 days')) . '&adults=2';

        $cheapest = $this->search("intent=stays&{$dates}")['items'][0];
        $this->assertSame('Saver', $cheapest['stay_pricing']['rate_plan']);
        $this->assertTrue($cheapest['offers']['breakfast']);

        $withBreakfast = $this->search("intent=stays&{$dates}&breakfast=1&free_cancellation=1");
        $this->assertSame(1, $withBreakfast['total']);
        $this->assertSame('Bed & Breakfast', $withBreakfast['items'][0]['stay_pricing']['rate_plan']);
        $this->assertTrue($withBreakfast['items'][0]['stay_pricing']['refundable']);
        $this->assertArrayNotHasKey('_quotes', $withBreakfast['items'][0]);
        $this->assertSame(1, $withBreakfast['facets']['popular']['breakfast']);
    }

    public function testEverythingAndEventFilters(): void
    {
        $tenant = $this->listedTenant('Filter Mixed');
        $token = $tenant['token'];
        $branch = $this->expect($this->api('get', 'branches', $token), 200)['data'][0]['id'];
        $types = $this->expect($this->api('get', 'resource-types', $token), 200)['data'];
        $hourly = current(array_filter($types, static fn ($t) => $t['default_booking_mode'] === 'hourly'));
        $this->expect($this->api('post', 'resources', $token, [
            'branch_id' => $branch, 'resource_type_id' => $hourly['id'], 'name' => 'Mixed Hall', 'code' => 'MX', 'booking_mode' => 'hourly',
            'price' => 200, 'currency' => 'LSL', 'publicly_bookable' => true,
        ]), 201);
        $day = static fn (int $d) => date('Y-m-d', strtotime("+{$d} days"));
        foreach ([['Paid Summit', 'conference', 350, 30], ['Open Day', 'festival', 0, 40]] as [$name, $type, $price, $offset]) {
            $event = $this->expect($this->api('post', 'events', $token, [
                'name' => $name, 'event_type' => $type, 'starts_at' => $day($offset) . ' 09:00', 'ends_at' => $day($offset) . ' 17:00', 'venue_name' => 'Main', 'city' => 'Maseru',
            ]), 201)['data'];
            $this->expect($this->api('post', "events/{$event['id']}/ticket-types", $token, ['name' => 'Entry', 'kind' => 'general', 'price' => $price, 'capacity' => 50, 'max_per_order' => 5]), 201);
            $this->expect($this->api('post', "events/{$event['id']}/open-registration", $token), 200);
        }

        // No category: everything, tagged by kind, with category counts.
        $all = $this->search('intent=');
        $this->assertSame('all', $all['intent']);
        $this->assertSame(3, $all['total']);
        $this->assertEqualsCanonicalizing(['venue', 'event', 'event'], array_column($all['items'], 'kind'));
        $this->assertSame([['value' => 'stays', 'count' => 0], ['value' => 'venues', 'count' => 1], ['value' => 'events', 'count' => 2]], $all['facets']['categories']);
        $this->assertSame(['Open Day', 'Mixed Hall', 'Paid Summit'], array_column($this->search('intent=all&sort=price_asc')['items'], 'name'));
        $this->assertSame(['Paid Summit', 'Open Day', 'Mixed Hall'], array_column($this->search('intent=all&sort=date')['items'], 'name'));

        // Events: type facet, free entry, ticket budget, date range.
        $events = $this->search('intent=events');
        $this->assertSame(1, $events['facets']['popular']['free']);
        $this->assertEqualsCanonicalizing(['conference', 'festival'], array_column($events['facets']['event_types'], 'value'));
        $this->assertSame(['Open Day'], array_column($this->search('intent=events&free=1')['items'], 'name'));
        $this->assertSame(['Paid Summit'], array_column($this->search('intent=events&event_types=conference')['items'], 'name'));
        $this->assertSame(['Paid Summit'], array_column($this->search('intent=events&price_min=100')['items'], 'name'));
        $this->assertSame(['Open Day'], array_column($this->search('intent=events&date=' . $day(35) . '&date_to=' . $day(45))['items'], 'name'));
        $this->assertSame(350.0, (float) $this->search('intent=events&event_types=conference')['items'][0]['from_price']);
    }

    private function listedTenant(string $name): array
    {
        $tenant = $this->createTenant($name);
        $this->expect($this->api('put', 'marketplace/profile', $tenant['token'], ['marketplace_enabled' => true, 'public_profile_enabled' => true]), 200);

        return $tenant;
    }

    /** New organisations start with common amenities; reuse one or create it. */
    private function amenity(string $token, string $name): string
    {
        $existing = current(array_filter($this->expect($this->api('get', 'amenities', $token), 200)['data'], static fn ($a) => $a['name'] === $name));

        return $existing['id'] ?? $this->expect($this->api('post', 'amenities', $token, ['name' => $name]), 201)['data']['id'];
    }

    private function search(string $query): array
    {
        return $this->expect($this->api('get', 'public/search?' . $query), 200)['data'];
    }

    /** @return list<string> */
    private function names(string $query): array
    {
        return array_column($this->search($query)['items'], 'name');
    }
}
