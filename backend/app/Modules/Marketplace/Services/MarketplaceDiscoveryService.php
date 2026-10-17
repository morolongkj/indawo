<?php

namespace App\Modules\Marketplace\Services;

use App\Core\Tenancy\TenantContext;
use App\Models\TenantModel;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Marketplace\Models\AdvertModel;
use App\Modules\Marketplace\Models\MarketplaceProfileModel;
use App\Modules\Accommodation\Models\RatePlanModel;
use App\Modules\Accommodation\Models\RoomTypeModel;
use App\Modules\Accommodation\Services\AccommodationPricingService;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\ResourceService;
use App\Modules\Events\Services\EventService;
use App\Modules\Marketplace\Models\MarketplacePromotionModel;

/** Read-only cross-tenant catalog. Every tenant is entered through an explicit trusted context. */
final class MarketplaceDiscoveryService
{
    public function __construct(private readonly TenantContext $context) {}

    public function home(): array
    {
        $catalog = $this->catalog();
        $resources = array_merge(...array_column($catalog, 'resources'));
        $byPromotion = static function (array $a, array $b): int { return ($b['promotion_priority'] ?? 0) <=> ($a['promotion_priority'] ?? 0); };
        usort($resources, $byPromotion);
        $venues = array_values(array_filter($resources, static fn ($r) => $r['intent'] === 'venues'));
        $stays = array_values(array_filter($resources, static fn ($r) => $r['intent'] === 'stays'));
        $events = array_merge(...array_map(static fn ($c) => $c['events'] ?? [], $catalog));
        usort($events, static fn ($a, $b) => [$b['promotion_priority'], $a['starts_at']] <=> [$a['promotion_priority'], $b['starts_at']]);
        $tenantSummaries = array_map(fn ($entry) => $this->tenantSummary($entry), $catalog);
        usort($tenantSummaries, static fn ($a, $b) => [$b['promotion_priority'], $b['is_featured']] <=> [$a['promotion_priority'], $a['is_featured']]);

        $categories = [];
        $locations = [];
        foreach ($resources as $resource) {
            $key = strtolower((string) ($resource['type']['name'] ?? 'Spaces'));
            $categories[$key] ??= ['key' => $key, 'name' => $resource['type']['name'] ?? 'Spaces', 'count' => 0, 'intent' => $resource['intent']];
            $categories[$key]['count']++;
            if ($resource['location'] !== '') $locations[$resource['location']] = ($locations[$resource['location']] ?? 0) + 1;
        }
        arsort($locations);

        return [
            'featuredTenants' => array_slice($tenantSummaries, 0, 8),
            'featuredResources' => array_slice($venues, 0, 8), 'popularStays' => array_slice($stays, 0, 8),
            'upcomingEvents' => array_slice($events, 0, 8),
            'promotedListings' => array_values(array_slice(array_filter($resources, static fn ($r) => ($r['promotion_priority'] ?? 0) > 0), 0, 8)),
            'categories' => array_values($categories),
            'locations' => array_map(static fn ($name, $count) => ['name' => $name, 'count' => $count], array_keys($locations), array_values($locations)),
            'adverts' => $this->adverts(),
        ];
    }

    public function search(array $query): array
    {
        $intent = $query['intent'] ?? 'venues';
        if ($intent === 'events') {
            return $this->searchEvents($query);
        }
        $items = array_merge(...array_column($this->catalog(), 'resources'));
        $venueType = strtolower(trim((string) ($query['venue_type'] ?? '')));
        if ($venueType !== '') {
            $query['category'] = $venueType;
        }
        $location = strtolower(trim((string) ($query['location'] ?? '')));
        $category = strtolower(trim((string) ($query['category'] ?? '')));
        $adults = max(1, (int) ($query['adults'] ?? $query['guests'] ?? 1));
        $children = max(0, (int) ($query['children'] ?? 0));
        $rooms = max(1, (int) ($query['rooms'] ?? 1));
        $guests = $intent === 'stays' ? $adults + $children : max(0, (int) ($query['guests'] ?? 0));
        $items = array_values(array_filter($items, function ($item) use ($intent, $location, $category, $guests, $rooms) {
            if ($item['intent'] !== $intent) return false;
            if ($location !== '' && !str_contains(strtolower($item['location'] . ' ' . $item['tenant']['name']), $location)) return false;
            if ($category !== '' && !str_contains(strtolower(($item['type']['name'] ?? '') . ' ' . ($item['type']['category'] ?? '')), $category)) return false;
            $capacity = $item['capacity'] === null ? null : (int) $item['capacity'] * ($intent === 'stays' ? $rooms : 1);
            return $guests === 0 || $capacity === null || $capacity >= $guests;
        }));

        if (! empty($query['start']) && ! empty($query['end'])) {
            $dated = [];
            foreach ($items as $item) {
                $tenant = (new TenantModel())->find($item['tenant']['id']);
                if ($tenant === null) continue;
                $resolved = $this->context->runAs($tenant, function () use ($item, $query, $intent, $rooms, $adults, $children) {
                    try {
                        $available = (new AvailabilityService($this->context, service('moduleService')))
                            ->check($item['id'], $query['start'], $query['end'], $intent === 'stays' ? $rooms : 1);
                        if (! $available->isAvailable()) return null;
                        if ($intent !== 'stays' || ! service('moduleService')->isEnabled('accommodation')) return $item;
                        $type = (new RoomTypeModel())->where('inventory_resource_id', $item['id'])->where('status', 'active')->first();
                        if ($type === null) return $item;
                        $config = service('moduleService')->configuration($this->context->requireTenantId(), 'accommodation');
                        if (! ($config['public_booking_enabled'] ?? true) || ! service('featureService')->isEnabled('public_booking')) return null;
                        $plans = (new RatePlanModel())->where('active', 1)->groupStart()->where('branch_id', null)->orWhere('branch_id', $type['branch_id'])->groupEnd()->findAll(100);
                        $best = null;
                        $pricing = new AccommodationPricingService();
                        foreach ($plans as $plan) {
                            try {
                                $quote = $pricing->quote($type['id'], $plan['id'], $query['start'], $query['end'], $rooms, $adults, $children);
                                if ($best === null || $quote['total'] < $best['total']) $best = $quote;
                            } catch (\Throwable) {
                                continue;
                            }
                        }
                        if ($best === null) return null;
                        return [...$item, 'stay_pricing' => [
                            'total' => $best['total'], 'nightly_rate' => round($best['room_total'] / ($best['nights'] * $rooms), 2),
                            'nights' => $best['nights'], 'rooms' => $rooms, 'adults' => $adults, 'children' => $children,
                            'rate_plan_id' => $best['rate_plan_id'], 'rate_plan' => $best['rate_plan'], 'currency' => $best['currency'],
                        ]];
                    } catch (\Throwable) { return null; }
                });
                if ($resolved !== null) $dated[] = $resolved;
            }
            $items = $dated;
        }
        usort($items, static fn ($a, $b) => [($b['search_boost'] ?? 0) + ($b['promotion_priority'] ?? 0)] <=> [($a['search_boost'] ?? 0) + ($a['promotion_priority'] ?? 0)]);
        $page = max(1, (int) ($query['page'] ?? 1)); $perPage = 24; $total = count($items);
        return ['items' => array_slice($items, ($page - 1) * $perPage, $perPage), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'intent' => $intent, 'adverts' => $this->searchAdverts()];
    }

    /** Event search: location, date and event type over published public events. */
    private function searchEvents(array $query): array
    {
        $events = array_merge(...array_map(static fn ($c) => $c['events'] ?? [], $this->catalog()));
        $location = strtolower(trim((string) ($query['location'] ?? '')));
        $type = strtolower(trim((string) ($query['event_type'] ?? $query['category'] ?? '')));
        $date = $query['date'] ?? $query['start'] ?? null;
        $events = array_values(array_filter($events, static function ($e) use ($location, $type, $date): bool {
            if ($location !== '' && ! str_contains(strtolower(($e['city'] ?? '') . ' ' . ($e['venue_name'] ?? '') . ' ' . $e['tenant']['name']), $location)) {
                return false;
            }
            if ($type !== '' && $e['event_type'] !== $type) {
                return false;
            }
            $day = is_string($date) ? substr($date, 0, 10) : null;

            return $day === null || $day === '' || (substr($e['starts_at'], 0, 10) <= $day && substr($e['ends_at'], 0, 10) >= $day);
        }));
        usort($events, static fn ($a, $b) => [$b['promotion_priority'], $a['starts_at']] <=> [$a['promotion_priority'], $b['starts_at']]);
        $page = max(1, (int) ($query['page'] ?? 1));

        return ['items' => array_slice($events, ($page - 1) * 24, 24), 'total' => count($events), 'page' => $page, 'per_page' => 24, 'intent' => 'events', 'adverts' => $this->searchAdverts()];
    }

    private function catalog(): array
    {
        $tenants = (new TenantModel())->whereIn('status', TenantModel::OPERATIONAL_STATUSES)->orderBy('name')->findAll(100);
        $catalog = [];
        foreach ($tenants as $tenant) {
            if (!service('moduleService')->isEnabled('marketplace', $tenant['id'])) continue;
            $entry = $this->context->runAs($tenant, function () use ($tenant) {
                $profile = (new MarketplaceProfileModel())->first();
                if ($profile === null || !(bool) $profile['marketplace_enabled']) return null;
                $branches = (new BranchModel())->where('is_active', 1)->orderBy('is_main', 'desc')->findAll();
                $branchCities = array_column($branches, 'city', 'id');
                $resources = (new ResourceService($this->context, service('audit')))->publicCatalog();
                $summary = ['id' => $tenant['id'], 'name' => $tenant['name'], 'slug' => $tenant['slug'], 'logo_url' => $tenant['logo_path'] ? base_url($tenant['logo_path']) : null, 'marketplace_ref' => MarketplaceReferral::issue($tenant['id'])];
                $now = date('Y-m-d H:i:s');
                $promotions = (new MarketplacePromotionModel())->where('status', 'active')
                    ->groupStart()->where('starts_at', null)->orWhere('starts_at <=', $now)->groupEnd()
                    ->groupStart()->where('ends_at', null)->orWhere('ends_at >=', $now)->groupEnd()->findAll();
                $events = [];
                if (service('moduleService')->isEnabled('events')) {
                    $events = array_map(static fn ($e) => [...$e, 'tenant' => $summary], (new EventService($this->context, service('audit')))->publicList(50));
                }
                $resources = array_map(function ($resource) use ($summary, $branchCities) {
                    $mode = $resource['booking_mode'];
                    return [...$resource, 'intent' => $mode === 'nightly' ? 'stays' : 'venues', 'tenant' => $summary,
                        'location' => (string) ($branchCities[$resource['branch']['id'] ?? ''] ?? $resource['branch']['name'] ?? '')];
                }, $resources);
                $boost = static fn (string $type, ?string $field = null, ?string $id = null): int => max([0, ...array_map(
                    static fn ($p) => (int) $p['priority'] + 1,
                    array_filter($promotions, static fn ($p) => $p['promotion_type'] === $type && ($field === null || $p[$field] === $id)),
                )]);
                $resources = array_map(static fn ($r) => [...$r, 'promotion_priority' => max($boost('featured_resource', 'resource_id', $r['id']), $boost('homepage_spotlight', 'resource_id', $r['id'])), 'search_boost' => $boost('search_boost')], $resources);
                $events = array_map(static fn ($e) => [...$e, 'promotion_priority' => $boost('featured_event', 'event_id', $e['id'])], $events);

                return ['tenant' => $tenant, 'profile' => $profile, 'branches' => $branches, 'resources' => $resources, 'events' => $events,
                    'tenant_promotion' => max($boost('featured_tenant'), $boost('homepage_spotlight', 'resource_id', null))];
            });
            if ($entry !== null) $catalog[] = $entry;
        }
        return $catalog;
    }

    private function tenantSummary(array $entry): array
    {
        $tenant = $entry['tenant']; $profile = $entry['profile']; $resources = $entry['resources'];
        $prices = array_column($resources, 'price');
        $branch = $entry['branches'][0] ?? null;
        $promotionActive = ($entry['tenant_promotion'] ?? 0) > 0 || (bool) $profile['is_promoted'] && ($profile['promotion_start'] === null || $profile['promotion_start'] <= date('Y-m-d H:i:s')) && ($profile['promotion_end'] === null || $profile['promotion_end'] >= date('Y-m-d H:i:s'));
        return [
            'id' => $tenant['id'], 'slug' => $tenant['slug'], 'name' => $tenant['name'],
            'headline' => $profile['headline'], 'description' => $profile['description'], 'business_types' => $profile['business_types'] ?: [],
            'logo_url' => $tenant['logo_path'] ? base_url($tenant['logo_path']) : null,
            'cover_image_url' => $profile['cover_image_path'] ? base_url($profile['cover_image_path']) : ($tenant['branding']['banner_url'] ?? null),
            'location' => trim(implode(', ', array_filter([$branch['city'] ?? null, $tenant['country'] ?? null]))),
            'starting_price' => $prices === [] ? null : min($prices), 'currency' => $tenant['currency'],
            'is_featured' => (bool) $profile['is_featured'] || ($entry['tenant_promotion'] ?? 0) > 0, 'is_promoted' => $promotionActive,
            'promotion_priority' => $promotionActive ? max((int) $profile['promotion_priority'], (int) ($entry['tenant_promotion'] ?? 0)) : 0,
            'marketplace_ref' => MarketplaceReferral::issue($tenant['id']),
        ];
    }

    private function adverts(): array
    {
        $now = date('Y-m-d H:i:s');
        $rows = (new AdvertModel())->where('status', 'active')->groupStart()->where('start_at', null)->orWhere('start_at <=', $now)->groupEnd()
            ->groupStart()->where('end_at', null)->orWhere('end_at >=', $now)->groupEnd()->orderBy('priority', 'desc')->findAll(30);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['placement']][] = [
                'id' => $row['id'], 'title' => $row['title'], 'description' => $row['description'], 'type' => $row['advert_type'],
                'image_url' => base_url($row['image_path']), 'mobile_image_url' => $row['mobile_image_path'] ? base_url($row['mobile_image_path']) : null,
                'target_url' => $row['target_url'], 'advertiser_name' => $row['advertiser_name'],
            ];
        }
        return $grouped;
    }

    private function searchAdverts(): array
    {
        $all = $this->adverts();

        return ['SEARCH_TOP' => $all['SEARCH_TOP'] ?? [], 'SEARCH_INLINE' => $all['SEARCH_INLINE'] ?? []];
    }
}
