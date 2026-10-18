<?php

namespace App\Modules\Marketplace\Controllers;

use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Modules\Marketplace\Models\ReviewModel;
use App\Modules\Marketplace\Services\ReviewService;
use CodeIgniter\HTTP\ResponseInterface;

/** Reviews: staff moderation, customer portal submission and the public listing. */
final class ReviewsController extends ApiController
{
    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'status' => 'permit_empty|in_list[' . implode(',', ReviewModel::STATUSES) . ']',
            'rating' => 'permit_empty|in_list[1,2,3,4,5]',
        ], $this->request->getGet() ?? []);

        return $this->paginated(ReviewService::make()->paginate($this->listParams(), $filters), '', ['summary' => ReviewService::make()->summary()]);
    }

    public function moderate(string $id): ResponseInterface
    {
        $data = $this->validated(['status' => 'required|in_list[published,hidden]']);

        return $this->ok(ReviewService::make()->moderate($id, $data['status']), 'Review updated.');
    }

    public function respond(string $id): ResponseInterface
    {
        $data = $this->validated(['response' => 'permit_empty|string|max_length[2000]']);

        return $this->ok(ReviewService::make()->respond($id, $data['response'] ?? null), 'Reply saved.');
    }

    // portal

    public function portalIndex(): ResponseInterface
    {
        return $this->ok([
            'reviews' => ReviewService::make()->mine(PortalScope::customerId()),
            'reviewable' => ReviewService::make()->reviewable(PortalScope::customerId()),
        ]);
    }

    public function portalCreate(): ResponseInterface
    {
        $data = $this->validated([
            'booking_id' => 'required|is_uuid',
            'rating' => 'required|in_list[1,2,3,4,5]',
            'title' => 'permit_empty|string|max_length[150]',
            'body' => 'permit_empty|string|max_length[3000]',
        ]);
        PortalScope::assert(PortalScope::bookingIds(), $data['booking_id']);

        return $this->created(ReviewService::make()->submit(PortalScope::customerId(), $data), 'Thank you for your review.');
    }

    // public

    public function publicIndex(): ResponseInterface
    {
        return $this->paginated(ReviewService::make()->publicPage($this->listParams(10)), '', ['summary' => ReviewService::make()->summary()]);
    }
}
