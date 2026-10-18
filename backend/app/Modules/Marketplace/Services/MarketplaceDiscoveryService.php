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
use App\Modules\Marketplace\Services\ReviewService;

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
            'upcomingEvents' => array_slice($events, 0, 9),
            'promotedListings' => array_values(array_slice(array_filter($resources, static fn ($r) => ($r['promotion_priority'] ?? 0) > 0), 0, 8)),
            'categories' => array_values($categories),
            'locations' => array_map(static fn ($name, $count) => ['name' => $name, 'count' => $count], array_keys($locations), array_values($locations)),
            'adverts' => $this->adverts(),
        ];
    }

    public const PER_PAGE_OPTIONS = [12, 24, 48];
    private const BREAKFAST_PLANS = ['breakfast', 'half_board', 'full_board'];

    /**
     * Marketplace search for stays and venues, filtered, counted and paged on
     * the server:
     *
     *   base filters    location, dates (availability + live stay pricing), guests/rooms, near me
     *   facet filters   types, amenities, price_min/max (per night or base price), min_rating,
     *                   free_cancellation, breakfast, instant
     *   sort            recommended | price_asc | price_desc | rating | distance
     *   paging          page, per_page (12, 24 or 48)
     *
     * Facet counts are computed on the base result, so every option shows how
     * many places it would match before the facet filters are applied.
     */
    public function search(array $query): array
    {
        $intent = ($query['intent'] ?? '') ?: 'all';
        if ($intent === 'events') {
            return $this->searchEvents($query);
        }
        if ($intent === 'all') {
            return $this->searchAll($query);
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
        // Distance is a base filter (it changes the area); rating is a facet.
        $items = $this->applyGeoAndRating($items, [...$query, 'min_rating' => null]);

        $freeCancellation = filter_var($query['free_cancellation'] ?? false, FILTER_VALIDATE_BOOL);
        $breakfast = filter_var($query['breakfast'] ?? false, FILTER_VALIDATE_BOOL);
        if (! empty($query['start']) && ! empty($query['end'])) {
            $items = $this->priceForDates($items, $query, $intent, $rooms, $adults, $children);
        }
        foreach ($items as &$item) {
            $item['display_price'] = (float) ($item['stay_pricing']['nightly_rate'] ?? $item['price']);
        }
        unset($item);

        $facets = $this->facets($items);
        $items = $this->applyFacetFilters($items, $query, $freeCancellation, $breakfast);
        $items = $this->sortItems($items, $query);

        return [...$this->page($items, $query), 'intent' => $intent, 'facets' => $facets, 'adverts' => $this->searchAdverts()];
    }

    /**
     * Dates given: keep places available for the whole window and, for stays,
     * attach the cheapest live quote (stay_pricing) with its rate plan's
     * cancellation and meal terms.
     */
    private function priceForDates(array $items, array $query, string $intent, int $rooms, int $adults, int $children): array
    {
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
                    $plansById = array_column($plans, null, 'id');
                    $quotes = [];
                    $pricing = new AccommodationPricingService();
                    foreach ($plans as $plan) {
                        try {
                            $quotes[] = $pricing->quote($type['id'], $plan['id'], $query['start'], $query['end'], $rooms, $adults, $children);
                        } catch (\Throwable) {
                            continue;
                        }
                    }
                    if ($quotes === []) return null;
                    usort($quotes, static fn ($a, $b) => $a['total'] <=> $b['total']);
                    $best = $quotes[0];
                    $offers = [
                        'free_cancellation' => array_filter($quotes, static fn ($q) => (bool) $plansById[$q['rate_plan_id']]['refundable']) !== [],
                        'breakfast' => array_filter($quotes, static fn ($q) => in_array($plansById[$q['rate_plan_id']]['meal_plan'], self::BREAKFAST_PLANS, true)) !== [],
                    ];
                    $cheapest = static fn (callable $keep) => current(array_filter($quotes, $keep)) ?: null;

                    return [...$item, 'offers' => $offers, 'stay_pricing' => self::stayPricing($best, $plansById, $rooms, $adults, $children),
                        // Cheapest qualifying quotes, so the "free cancellation" / "breakfast" filters can show those prices.
                        '_quotes' => [
                            'free_cancellation' => ($q = $cheapest(static fn ($q) => (bool) $plansById[$q['rate_plan_id']]['refundable'])) ? self::stayPricing($q, $plansById, $rooms, $adults, $children) : null,
                            'breakfast' => ($q = $cheapest(static fn ($q) => in_array($plansById[$q['rate_plan_id']]['meal_plan'], self::BREAKFAST_PLANS, true))) ? self::stayPricing($q, $plansById, $rooms, $adults, $children) : null,
                            'both' => ($q = $cheapest(static fn ($q) => (bool) $plansById[$q['rate_plan_id']]['refundable'] && in_array($plansById[$q['rate_plan_id']]['meal_plan'], self::BREAKFAST_PLANS, true))) ? self::stayPricing($q, $plansById, $rooms, $adults, $children) : null,
                        ]];
                } catch (\Throwable) { return null; }
            });
            if ($resolved !== null) $dated[] = $resolved;
        }

        return $dated;
    }

    private static function perPage(array $query): int
    {
        $requested = (int) ($query['per_page'] ?? 24);

        return in_array($requested, self::PER_PAGE_OPTIONS, true) ? $requested : 24;
    }

    private static function stayPricing(array $quote, array $plansById, int $rooms, int $adults, int $children): array
    {
        $plan = $plansById[$quote['rate_plan_id']] ?? [];

        return [
            'total' => $quote['total'], 'nightly_rate' => round($quote['room_total'] / ($quote['nights'] * $rooms), 2),
            'nights' => $quote['nights'], 'rooms' => $rooms, 'adults' => $adults, 'children' => $children,
            'rate_plan_id' => $quote['rate_plan_id'], 'rate_plan' => $quote['rate_plan'], 'currency' => $quote['currency'],
            'refundable' => (bool) ($plan['refundable'] ?? false), 'meal_plan' => $plan['meal_plan'] ?? null,
        ];
    }

    /** Option counts for the filter sidebar, from the base result. */
    private function facets(array $items): array
    {
        $types = [];
        $amenities = [];
        $ratings = [5 => 0, 4 => 0, 3 => 0];
        $popular = ['free_cancellation' => 0, 'breakfast' => 0, 'instant' => 0];
        $prices = [];
        foreach ($items as $item) {
            $type = trim((string) ($item['type']['name'] ?? ''));
            if ($type !== '') $types[$type] = ($types[$type] ?? 0) + 1;
            foreach (array_unique(array_filter(array_map(static fn ($a) => trim((string) ($a['name'] ?? '')), $item['amenities'] ?? []))) as $amenity) {
                $amenities[$amenity] = ($amenities[$amenity] ?? 0) + 1;
            }
            $rating = (float) (($item['rating'] ?? $item['tenant']['rating'] ?? null)['average'] ?? 0);
            foreach (array_keys($ratings) as $min) {
                if ($rating >= $min) $ratings[$min]++;
            }
            $popular['free_cancellation'] += (int) (bool) ($item['offers']['free_cancellation'] ?? false);
            $popular['breakfast'] += (int) (bool) ($item['offers']['breakfast'] ?? false);
            $popular['instant'] += (int) (bool) ($item['instant_booking'] ?? false);
            $prices[] = $item['display_price'];
        }
        arsort($types);
        arsort($amenities);
        $list = static fn (array $counts) => array_map(static fn ($value, $count) => ['value' => $value, 'count' => $count], array_keys($counts), array_values($counts));

        return [
            'types' => $list($types),
            'amenities' => $list($amenities),
            'ratings' => array_map(static fn ($min, $count) => ['value' => $min, 'count' => $count], array_keys($ratings), array_values($ratings)),
            'popular' => $popular,
            'price' => ['min' => $prices === [] ? null : floor(min($prices)), 'max' => $prices === [] ? null : ceil(max($prices))],
        ];
    }

    private function applyFacetFilters(array $items, array $query, bool $freeCancellation, bool $breakfast): array
    {
        $list = static fn (string $key) => array_values(array_filter(array_map(static fn ($v) => strtolower(trim($v)), explode(',', (string) ($query[$key] ?? '')))));
        $types = $list('types');
        $amenities = $list('amenities');
        $min = isset($query['price_min']) && $query['price_min'] !== '' ? (float) $query['price_min'] : null;
        $max = isset($query['price_max']) && $query['price_max'] !== '' ? (float) $query['price_max'] : null;
        $instant = filter_var($query['instant'] ?? false, FILTER_VALIDATE_BOOL);
        $out = [];
        foreach ($items as $item) {
            // With dates, show the cheapest rate that meets the chosen terms.
            if (isset($item['_quotes']) && ($freeCancellation || $breakfast)) {
                $match = $item['_quotes'][$freeCancellation && $breakfast ? 'both' : ($freeCancellation ? 'free_cancellation' : 'breakfast')];
                if ($match === null) continue;
                $item['stay_pricing'] = $match;
                $item['display_price'] = (float) $match['nightly_rate'];
            } elseif (($freeCancellation && ! ($item['offers']['free_cancellation'] ?? false)) || ($breakfast && ! ($item['offers']['breakfast'] ?? false))) {
                continue;
            }
            unset($item['_quotes']);
            if ($types !== [] && ! in_array(strtolower((string) ($item['type']['name'] ?? '')), $types, true)) continue;
            if ($amenities !== []) {
                $has = array_map(static fn ($a) => strtolower(trim((string) ($a['name'] ?? ''))), $item['amenities'] ?? []);
                if (array_diff($amenities, $has) !== []) continue;
            }
            if ($min !== null && $item['display_price'] < $min) continue;
            if ($max !== null && $item['display_price'] > $max) continue;
            if ($instant && ! ($item['instant_booking'] ?? false)) continue;
            $out[] = $item;
        }

        return $this->applyGeoAndRating($out, ['min_rating' => $query['min_rating'] ?? null]);
    }

    /**
     * Event search over published public events: location, a date or date
     * range, event types, budget (cheapest ticket) and free entry, with
     * facet counts and server-side paging. Sort: date (default) or price.
     */
    private function searchEvents(array $query): array
    {
        $events = $this->baseEvents($query);
        $facets = $this->eventFacets($events);
        $events = $this->filterEvents($events, $query);
        $events = $this->sortEvents($events, (string) ($query['sort'] ?? ''));

        return [...$this->page($events, $query), 'intent' => 'events', 'facets' => $facets, 'adverts' => $this->searchAdverts()];
    }

    /**
     * Everything at once (no category chosen): stays, venues and events in one
     * list, each item tagged with its `kind`. Category counts let the page
     * offer "Stays (10) · Venues (16) · Events (3)".
     */
    private function searchAll(array $query): array
    {
        $resources = array_merge(...array_column($this->catalog(), 'resources'));
        $location = strtolower(trim((string) ($query['location'] ?? '')));
        $resources = array_values(array_filter($resources, static fn ($r) => $location === '' || str_contains(strtolower($r['location'] . ' ' . $r['tenant']['name']), $location)));
        $resources = $this->applyGeoAndRating($resources, [...$query, 'min_rating' => null]);
        if (! empty($query['start']) && ! empty($query['end'])) {
            $priced = [];
            foreach (['stays', 'venues'] as $intent) {
                $subset = array_values(array_filter($resources, static fn ($r) => $r['intent'] === $intent));
                $priced = [...$priced, ...$this->priceForDates($subset, $query, $intent, 1, max(1, (int) ($query['adults'] ?? 1)), 0)];
            }
            $resources = $priced;
        }
        foreach ($resources as &$item) {
            $item['display_price'] = (float) ($item['stay_pricing']['nightly_rate'] ?? $item['price']);
            $item['kind'] = $item['intent'] === 'stays' ? 'stay' : 'venue';
            unset($item['_quotes']);
        }
        unset($item);
        // Events only take part in a "near me" search through their city, so skip them there.
        $events = isset($query['near_lat']) && $query['near_lat'] !== '' ? [] : array_map(
            static fn ($e) => [...$e, 'kind' => 'event', 'display_price' => $e['from_price']],
            $this->baseEvents([...$query, 'date' => $query['start'] ?? null, 'date_to' => $query['end'] ?? null]),
        );

        $all = [...$resources, ...$events];
        $facets = [
            'categories' => [
                ['value' => 'stays', 'count' => count(array_filter($resources, static fn ($r) => $r['kind'] === 'stay'))],
                ['value' => 'venues', 'count' => count(array_filter($resources, static fn ($r) => $r['kind'] === 'venue'))],
                ['value' => 'events', 'count' => count($events)],
            ],
            ...$this->sharedFacets($all),
        ];

        $min = isset($query['price_min']) && $query['price_min'] !== '' ? (float) $query['price_min'] : null;
        $max = isset($query['price_max']) && $query['price_max'] !== '' ? (float) $query['price_max'] : null;
        $minRating = (int) ($query['min_rating'] ?? 0);
        $instant = filter_var($query['instant'] ?? false, FILTER_VALIDATE_BOOL);
        $all = array_values(array_filter($all, static function ($item) use ($min, $max, $minRating, $instant) {
            $price = $item['display_price'];
            if ($min !== null && ($price === null || $price < $min)) return false;
            if ($max !== null && ($price === null || $price > $max)) return false;
            if ($minRating > 0 && (float) (($item['rating'] ?? $item['tenant']['rating'] ?? null)['average'] ?? 0) < $minRating) return false;
            // Instant confirmation applies to places; events are booked by buying tickets.
            if ($instant && $item['kind'] !== 'event' && ! ($item['instant_booking'] ?? false)) return false;
            return true;
        }));

        $sort = (string) ($query['sort'] ?? 'recommended');
        if ($sort === 'date') {
            usort($all, static fn ($a, $b) => [$a['kind'] !== 'event', $a['starts_at'] ?? ''] <=> [$b['kind'] !== 'event', $b['starts_at'] ?? '']);
        } elseif ($sort === 'recommended') {
            $all = $this->interleave($this->sortItems(array_values(array_filter($all, static fn ($i) => $i['kind'] !== 'event')), $query), $this->sortEvents(array_values(array_filter($all, static fn ($i) => $i['kind'] === 'event')), ''));
        } else {
            $all = $this->sortItems($all, $query);
        }

        return [...$this->page($all, $query), 'intent' => 'all', 'facets' => $facets, 'adverts' => $this->searchAdverts()];
    }

    /** Published events matching location and a date or date range (start..end overlap). */
    private function baseEvents(array $query): array
    {
        $events = array_merge(...array_map(static fn ($c) => $c['events'] ?? [], $this->catalog()));
        $location = strtolower(trim((string) ($query['location'] ?? '')));
        $from = substr((string) ($query['date'] ?? $query['start'] ?? ''), 0, 10);
        $to = substr((string) ($query['date_to'] ?? ''), 0, 10) ?: $from;

        return array_values(array_filter($events, static function ($e) use ($location, $from, $to): bool {
            if ($location !== '' && ! str_contains(strtolower(($e['city'] ?? '') . ' ' . ($e['venue_name'] ?? '') . ' ' . $e['tenant']['name']), $location)) {
                return false;
            }
            return $from === '' || (substr($e['starts_at'], 0, 10) <= $to && substr($e['ends_at'], 0, 10) >= $from);
        }));
    }

    private function eventFacets(array $events): array
    {
        $types = [];
        foreach ($events as $event) {
            $types[$event['event_type']] = ($types[$event['event_type']] ?? 0) + 1;
        }
        arsort($types);
        $priced = array_values(array_filter(array_column($events, 'from_price'), static fn ($p) => $p !== null));

        return [
            'event_types' => array_map(static fn ($value, $count) => ['value' => $value, 'count' => $count], array_keys($types), array_values($types)),
            'popular' => ['free' => count(array_filter($priced, static fn ($p) => (float) $p === 0.0))],
            'price' => ['min' => $priced === [] ? null : floor(min($priced)), 'max' => $priced === [] ? null : ceil(max($priced))],
        ];
    }

    private function filterEvents(array $events, array $query): array
    {
        $types = array_values(array_filter(array_map(static fn ($v) => strtolower(trim($v)), explode(',', (string) ($query['event_types'] ?? $query['event_type'] ?? '')))));
        $min = isset($query['price_min']) && $query['price_min'] !== '' ? (float) $query['price_min'] : null;
        $max = isset($query['price_max']) && $query['price_max'] !== '' ? (float) $query['price_max'] : null;
        $free = filter_var($query['free'] ?? false, FILTER_VALIDATE_BOOL);

        return array_values(array_filter($events, static function ($e) use ($types, $min, $max, $free): bool {
            if ($types !== [] && ! in_array(strtolower($e['event_type']), $types, true)) return false;
            if ($free && (float) ($e['from_price'] ?? -1) !== 0.0) return false;
            if ($min !== null && ($e['from_price'] === null || $e['from_price'] < $min)) return false;
            if ($max !== null && ($e['from_price'] === null || $e['from_price'] > $max)) return false;
            return true;
        }));
    }

    private function sortEvents(array $events, string $sort): array
    {
        usort($events, match ($sort) {
            'price_asc' => static fn ($a, $b) => [$a['from_price'] ?? INF, $a['starts_at']] <=> [$b['from_price'] ?? INF, $b['starts_at']],
            'price_desc' => static fn ($a, $b) => [$b['from_price'] ?? -1, $a['starts_at']] <=> [$a['from_price'] ?? -1, $b['starts_at']],
            default => static fn ($a, $b) => [$b['promotion_priority'], $a['starts_at']] <=> [$a['promotion_priority'], $b['starts_at']],
        });

        return $events;
    }

    /** Facets shared by the "everything" view: price range, rating counts, instant confirmation. */
    private function sharedFacets(array $items): array
    {
        $ratings = [5 => 0, 4 => 0, 3 => 0];
        $prices = [];
        $instant = 0;
        foreach ($items as $item) {
            $rating = (float) (($item['rating'] ?? $item['tenant']['rating'] ?? null)['average'] ?? 0);
            foreach (array_keys($ratings) as $min) {
                if ($rating >= $min) $ratings[$min]++;
            }
            if ($item['display_price'] !== null) $prices[] = (float) $item['display_price'];
            $instant += (int) (bool) ($item['instant_booking'] ?? false);
        }

        return [
            'ratings' => array_map(static fn ($min, $count) => ['value' => $min, 'count' => $count], array_keys($ratings), array_values($ratings)),
            'popular' => ['instant' => $instant],
            'price' => ['min' => $prices === [] ? null : floor(min($prices)), 'max' => $prices === [] ? null : ceil(max($prices))],
        ];
    }

    /** Places first, with an event after every three, so "everything" shows a real mix. */
    private function interleave(array $places, array $events): array
    {
        $out = [];
        foreach ($places as $i => $place) {
            $out[] = $place;
            if (($i + 1) % 3 === 0 && $events !== []) $out[] = array_shift($events);
        }

        return [...$out, ...$events];
    }

    /** @return array{items: list<array>, total: int, page: int, per_page: int, last_page: int} */
    private function page(array $items, array $query): array
    {
        $perPage = self::perPage($query);
        $total = count($items);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($query['page'] ?? 1)), $lastPage);

        return ['items' => array_slice($items, ($page - 1) * $perPage, $perPage), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => $lastPage];
    }

    /** Built once per request: searches may need places and events from the same catalogue. */
    private ?array $catalogCache = null;

    private function catalog(): array
    {
        return $this->catalogCache ??= $this->buildCatalog();
    }

    private function buildCatalog(): array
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
                $branchById = array_column($branches, null, 'id');
                $reviews = ReviewService::make();
                $resourceRatings = $reviews->resourceRatings();
                $tenantRating = $reviews->summary();
                $resources = (new ResourceService($this->context, service('audit')))->publicCatalog();
                $summary = ['id' => $tenant['id'], 'name' => $tenant['name'], 'slug' => $tenant['slug'], 'logo_url' => service('storage')->publicUrl($tenant['logo_path']), 'marketplace_ref' => MarketplaceReferral::issue($tenant['id'])];
                $now = date('Y-m-d H:i:s');
                $promotions = (new MarketplacePromotionModel())->where('status', 'active')
                    ->groupStart()->where('starts_at', null)->orWhere('starts_at <=', $now)->groupEnd()
                    ->groupStart()->where('ends_at', null)->orWhere('ends_at >=', $now)->groupEnd()->findAll();
                $events = [];
                if (service('moduleService')->isEnabled('events')) {
                    $events = array_map(static fn ($e) => [...$e, 'tenant' => $summary], (new EventService($this->context, service('audit')))->publicList(50));
                    // Cheapest on-sale ticket per event ("from" price; 0 = free entry).
                    $prices = [];
                    if ($events !== [] && service('moduleService')->isEnabled('ticketing')) {
                        foreach ((new \App\Modules\Ticketing\Models\TicketTypeModel())->whereIn('event_id', array_column($events, 'id'))->where('status', 'active')->findAll() as $type) {
                            $prices[$type['event_id']] = min($prices[$type['event_id']] ?? INF, (float) $type['price']);
                        }
                    }
                    $events = array_map(static fn ($e) => [...$e, 'from_price' => isset($prices[$e['id']]) ? $prices[$e['id']] : null, 'currency' => $tenant['currency']], $events);
                }
                $summary['rating'] = $tenantRating['count'] > 0 ? ['average' => $tenantRating['average'], 'count' => $tenantRating['count']] : null;
                // Booking terms for the "Popular filters": instant confirmation (public policy)
                // and what the organisation's rate plans offer (refined per stay when dates are given).
                $instantPolicy = (service('moduleService')->configuration($tenant['id'], 'bookings')['public_policy'] ?? null) === 'instant_confirmation';
                $stayOffers = ['free_cancellation' => false, 'breakfast' => false];
                if (service('moduleService')->isEnabled('accommodation', $tenant['id'])) {
                    $plans = (new RatePlanModel())->where('active', 1)->findAll(100);
                    $stayOffers = [
                        'free_cancellation' => array_filter($plans, static fn ($p) => (bool) $p['refundable']) !== [],
                        'breakfast' => array_filter($plans, static fn ($p) => in_array($p['meal_plan'], self::BREAKFAST_PLANS, true)) !== [],
                    ];
                }
                $resources = array_map(function ($resource) use ($summary, $branchCities, $branchById, $resourceRatings, $instantPolicy, $stayOffers) {
                    $mode = $resource['booking_mode'];
                    $isStay = $mode === 'nightly';
                    return [...$resource, 'intent' => $isStay ? 'stays' : 'venues', 'tenant' => $summary,
                        // Public stays follow the policy alone; spaces flagged "requires approval" never confirm instantly.
                        'instant_booking' => $instantPolicy && ($resource['accommodation_inventory'] || ! $resource['requires_approval']),
                        'offers' => $isStay ? $stayOffers : ['free_cancellation' => false, 'breakfast' => false],
                        'location' => (string) ($branchCities[$resource['branch']['id'] ?? ''] ?? $resource['branch']['name'] ?? ''),
                        'coordinates' => self::coordinates($branchById[$resource['branch']['id'] ?? ''] ?? null),
                        'rating' => $resourceRatings[$resource['id']] ?? null];
                }, $resources);
                $boost = static fn (string $type, ?string $field = null, ?string $id = null): int => max([0, ...array_map(
                    static fn ($p) => (int) $p['priority'] + 1,
                    array_filter($promotions, static fn ($p) => $p['promotion_type'] === $type && ($field === null || $p[$field] === $id)),
                )]);
                $resources = array_map(static fn ($r) => [...$r, 'promotion_priority' => max($boost('featured_resource', 'resource_id', $r['id']), $boost('homepage_spotlight', 'resource_id', $r['id'])), 'search_boost' => $boost('search_boost')], $resources);
                $events = array_map(static fn ($e) => [...$e, 'promotion_priority' => $boost('featured_event', 'event_id', $e['id'])], $events);

                return ['tenant' => $tenant, 'profile' => $profile, 'branches' => $branches, 'resources' => $resources, 'events' => $events, 'rating' => $summary['rating'],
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
            'logo_url' => service('storage')->publicUrl($tenant['logo_path']),
            'cover_image_url' => service('storage')->publicUrl($profile['cover_image_path']) ?? service('storage')->publicUrl($tenant['branding']['hero_image_path'] ?? null) ?? ($tenant['branding']['banner_url'] ?? null),
            'location' => trim(implode(', ', array_filter([$branch['city'] ?? null, $tenant['country'] ?? null]))),
            'starting_price' => $prices === [] ? null : min($prices), 'currency' => $tenant['currency'],
            'is_featured' => (bool) $profile['is_featured'] || ($entry['tenant_promotion'] ?? 0) > 0, 'is_promoted' => $promotionActive,
            'promotion_priority' => $promotionActive ? max((int) $profile['promotion_priority'], (int) ($entry['tenant_promotion'] ?? 0)) : 0,
            'marketplace_ref' => MarketplaceReferral::issue($tenant['id']),
            'rating' => $entry['rating'] ?? null,
            'coordinates' => self::coordinates($branch),
        ];
    }

    /** @return array{lat: float, lng: float}|null */
    private static function coordinates(?array $branch): ?array
    {
        if ($branch === null || $branch['latitude'] === null || $branch['longitude'] === null || $branch['latitude'] === '' || $branch['longitude'] === '') {
            return null;
        }

        return ['lat' => (float) $branch['latitude'], 'lng' => (float) $branch['longitude']];
    }

    /** Great-circle distance in kilometres. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Optional "near" (lat/lng within radius_km, adds distance_km) and min_rating filters. */
    private function applyGeoAndRating(array $items, array $query): array
    {
        $near = isset($query['near_lat'], $query['near_lng']) && $query['near_lat'] !== '' && $query['near_lng'] !== '';
        $radius = (float) ($query['radius_km'] ?? 50);
        $minRating = (int) ($query['min_rating'] ?? 0);
        $out = [];
        foreach ($items as $item) {
            $rating = $item['rating'] ?? $item['tenant']['rating'] ?? null;
            if ($minRating > 0 && ($rating === null || $rating['average'] < $minRating)) {
                continue;
            }
            if ($near) {
                if (($item['coordinates'] ?? null) === null) {
                    continue;
                }
                $item['distance_km'] = round(self::distanceKm((float) $query['near_lat'], (float) $query['near_lng'], $item['coordinates']['lat'], $item['coordinates']['lng']), 1);
                if ($item['distance_km'] > $radius) {
                    continue;
                }
            }
            $out[] = $item;
        }

        return $out;
    }

    private function sortItems(array $items, array $query): array
    {
        $sort = $query['sort'] ?? 'recommended';
        if ($sort === 'distance' && ! isset($query['near_lat'])) {
            $sort = 'recommended';
        }
        $boost = static fn ($i) => ($i['search_boost'] ?? 0) + ($i['promotion_priority'] ?? 0);
        $rating = static fn ($i) => (float) (($i['rating'] ?? $i['tenant']['rating'] ?? null)['average'] ?? 0);
        $price = static fn ($i) => (float) ($i['display_price'] ?? $i['stay_pricing']['nightly_rate'] ?? $i['price'] ?? 0);
        usort($items, match ($sort) {
            'rating' => static fn ($a, $b) => [$rating($b), $boost($b)] <=> [$rating($a), $boost($a)],
            'distance' => static fn ($a, $b) => [$a['distance_km'] ?? INF, $boost($b)] <=> [$b['distance_km'] ?? INF, $boost($a)],
            'price', 'price_asc' => static fn ($a, $b) => [$price($a), $boost($b)] <=> [$price($b), $boost($a)],
            'price_desc' => static fn ($a, $b) => [$price($b), $boost($b)] <=> [$price($a), $boost($a)],
            default => static fn ($a, $b) => [$boost($b)] <=> [$boost($a)],
        });

        return $items;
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
                'image_url' => service('storage')->publicUrl($row['image_path']), 'mobile_image_url' => service('storage')->publicUrl($row['mobile_image_path']),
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
