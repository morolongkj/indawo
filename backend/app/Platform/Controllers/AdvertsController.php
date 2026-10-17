<?php

namespace App\Platform\Controllers;

use App\Platform\Services\AdvertService;
use CodeIgniter\HTTP\ResponseInterface;

final class AdvertsController extends PlatformController
{
    private const RULES = [
        'tenant_id' => 'permit_empty|valid_uuid',
        'title' => 'required|string|max_length[191]',
        'description' => 'permit_empty|string|max_length[2000]',
        'target_url' => 'required|string|max_length[500]|regex_match[/^(https?:\/\/|\/[^\/])/i]',
        'placement' => 'required|in_list[' . 'HOME_HERO_SECONDARY,HOME_AFTER_FEATURED,HOME_MID_BANNER,HOME_SIDEBAR,HOME_BEFORE_FOOTER,SEARCH_TOP,SEARCH_INLINE,TENANT_PAGE_BANNER,EVENT_PAGE_BANNER' . ']',
        'advert_type' => 'required|in_list[banner,card,promoted_tenant]',
        'advertiser_name' => 'required|string|max_length[191]',
        'start_at' => 'permit_empty|string|max_length[30]',
        'end_at' => 'permit_empty|string|max_length[30]',
        'priority' => 'permit_empty|integer|greater_than_equal_to[0]',
        'status' => 'required|in_list[draft,scheduled,active,paused,expired]',
        'targeting' => 'permit_empty|is_array_value',
        'price' => 'permit_empty|decimal|greater_than_equal_to[0]',
        'currency' => 'permit_empty|alpha|exact_length[3]',
        'billing_reference' => 'permit_empty|string|max_length[100]',
        'payment_status' => 'permit_empty|in_list[unpaid,paid,waived]',
    ];

    public function index(): ResponseInterface
    {
        return $this->ok($this->service()->all());
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated(self::RULES), $this->request->getFile('image')), 'Advert created.');
    }

    public function update(string $id): ResponseInterface
    {
        $rules = self::RULES;
        foreach ($rules as $field => $rule) {
            $rules[$field] = str_replace('required|', 'permit_empty|', $rule);
        }

        return $this->ok($this->service()->update($id, $this->validated($rules)), 'Advert updated.');
    }

    public function uploadImage(string $id): ResponseInterface
    {
        $mobile = filter_var($this->request->getPost('mobile') ?? false, FILTER_VALIDATE_BOOLEAN);

        return $this->ok($this->service()->replaceImage($id, $this->request->getFile('image'), $mobile), 'Advert image updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Advert deleted.');
    }

    private function service(): AdvertService
    {
        return new AdvertService(service('audit'));
    }
}
