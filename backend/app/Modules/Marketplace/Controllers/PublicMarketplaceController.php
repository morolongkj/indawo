<?php

namespace App\Modules\Marketplace\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Marketplace\Services\MarketplaceDiscoveryService;
use CodeIgniter\HTTP\ResponseInterface;

final class PublicMarketplaceController extends ApiController
{
    private function service(): MarketplaceDiscoveryService { return new MarketplaceDiscoveryService($this->context()); }
    public function home(): ResponseInterface { return $this->ok($this->service()->home()); }
    public function search(): ResponseInterface
    {
        $query = $this->validated([
            'intent' => 'permit_empty|in_list[all,stays,venues,events]', 'location' => 'permit_empty|string|max_length[100]',
            'start' => 'permit_empty|string|max_length[25]', 'end' => 'permit_empty|string|max_length[25]',
            'guests' => 'permit_empty|is_natural', 'adults' => 'permit_empty|is_natural_no_zero',
            'children' => 'permit_empty|is_natural', 'rooms' => 'permit_empty|is_natural_no_zero',
            'category' => 'permit_empty|string|max_length[100]', 'page' => 'permit_empty|is_natural_no_zero',
            'date' => 'permit_empty|valid_date[Y-m-d]', 'event_type' => 'permit_empty|alpha_dash', 'venue_type' => 'permit_empty|string|max_length[100]',
            'near_lat' => 'permit_empty|decimal|greater_than_equal_to[-90]|less_than_equal_to[90]',
            'near_lng' => 'permit_empty|decimal|greater_than_equal_to[-180]|less_than_equal_to[180]',
            'radius_km' => 'permit_empty|decimal|greater_than[0]|less_than_equal_to[1000]',
            'min_rating' => 'permit_empty|in_list[1,2,3,4,5]',
            'sort' => 'permit_empty|in_list[recommended,rating,distance,price,price_asc,price_desc,date]',
            'event_types' => 'permit_empty|string|max_length[300]',
            'date_to' => 'permit_empty|valid_date[Y-m-d]',
            'free' => 'permit_empty|bool_like',
            'per_page' => 'permit_empty|in_list[12,24,48]',
            'types' => 'permit_empty|string|max_length[500]',
            'amenities' => 'permit_empty|string|max_length[500]',
            'price_min' => 'permit_empty|decimal|greater_than_equal_to[0]',
            'price_max' => 'permit_empty|decimal|greater_than_equal_to[0]',
            'free_cancellation' => 'permit_empty|bool_like',
            'breakfast' => 'permit_empty|bool_like',
            'instant' => 'permit_empty|bool_like',
        ], $this->request->getGet() ?? []);
        return $this->ok($this->service()->search($query));
    }

    /** Counts advert impressions (batched by the client per page view). */
    public function impressions(): ResponseInterface
    {
        $ids = array_slice(array_values(array_filter((array) ($this->input()['ids'] ?? []), static fn ($id) => is_string($id) && \App\Core\Support\Uuid::isValid($id))), 0, 20);
        if ($ids !== []) {
            db_connect()->table('adverts')->whereIn('id', $ids)->where('status', 'active')->set('impressions', 'impressions + 1', false)->update();
        }

        return $this->ok(null);
    }

    /** Records a click and redirects to the advert's stored target. */
    public function click(string $id): ResponseInterface
    {
        $advert = db_connect()->table('adverts')->select('id, target_url')->where('id', $id)->where('status', 'active')->get()->getRowArray();
        $target = $advert['target_url'] ?? null;
        if ($target === null || ! preg_match('#^(https?://|/)#i', $target) || str_starts_with($target, '//')) {
            throw new \App\Core\Exceptions\NotFoundException('Advert not found.');
        }
        db_connect()->table('adverts')->where('id', $id)->set('clicks', 'clicks + 1', false)->update();

        return $this->response->redirect($target);
    }
}
