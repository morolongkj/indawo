<?php

namespace App\Modules\Marketplace\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Modules\Bookings\Models\BookingItemModel;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Marketplace\Models\ReviewModel;

/**
 * Verified reviews. Only the customer of a completed booking can review it,
 * once, within REVIEW_WINDOW_DAYS. Reviews publish immediately unless the
 * organisation moderates them; staff can hide a review and reply publicly.
 * Reviewer names are shortened ("Thabo M.") and never expose contact details.
 */
final class ReviewService
{
    public const REVIEW_WINDOW_DAYS = 365;

    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), service('audit'));
    }

    // ---- customer portal -------------------------------------------------

    /** Completed bookings of the customer that can still be reviewed. */
    public function reviewable(string $customerId): array
    {
        $reviewed = array_column((new ReviewModel())->select('booking_id')->where('customer_id', $customerId)->findAll(), 'booking_id');
        $model = (new BookingModel())->where('customer_id', $customerId)->where('status', 'completed')
            ->where('ends_at >=', date('Y-m-d H:i:s', strtotime('-' . self::REVIEW_WINDOW_DAYS . ' days')));
        if ($reviewed !== []) {
            $model->whereNotIn('id', $reviewed);
        }

        return array_map(static fn ($b) => array_intersect_key($b, array_flip(['id', 'booking_number', 'title', 'starts_at', 'ends_at'])), $model->orderBy('ends_at', 'desc')->findAll(50));
    }

    public function mine(string $customerId): array
    {
        return array_map([$this, 'present'], (new ReviewModel())->where('customer_id', $customerId)->orderBy('created_at', 'desc')->findAll(100));
    }

    public function submit(string $customerId, array $data): array
    {
        $booking = (new BookingModel())->where('customer_id', $customerId)->find((string) $data['booking_id'])
            ?? throw new NotFoundException('Booking not found.');
        if ($booking['status'] !== 'completed') {
            throw new ConflictException('You can review a booking once it is completed.', [], 'REVIEW_NOT_ALLOWED');
        }
        if (strtotime((string) $booking['ends_at']) < strtotime('-' . self::REVIEW_WINDOW_DAYS . ' days')) {
            throw new ConflictException('This booking is too old to review.', [], 'REVIEW_NOT_ALLOWED');
        }
        if ((new ReviewModel())->where('booking_id', $booking['id'])->countAllResults() > 0) {
            throw new ConflictException('You have already reviewed this booking.', [], 'REVIEW_EXISTS');
        }
        $rating = (int) $data['rating'];
        if ($rating < 1 || $rating > 5) {
            throw new ValidationException('Choose a rating from 1 to 5.', ['rating' => 'Rating must be 1 to 5.']);
        }
        $customer = (new CustomerModel())->find($customerId) ?? throw new NotFoundException('Customer not found.');
        $moderated = (bool) (service('moduleService')->configuration($this->context->requireTenantId(), 'marketplace')['review_moderation'] ?? false);
        $item = (new BookingItemModel())->where('booking_id', $booking['id'])->orderBy('start_datetime')->first();
        $now = date('Y-m-d H:i:s');

        $id = (new ReviewModel())->create([
            'customer_id' => $customerId, 'booking_id' => $booking['id'], 'resource_id' => $item['resource_id'] ?? null,
            'rating' => $rating, 'title' => $this->clean($data['title'] ?? null, 150), 'body' => $this->clean($data['body'] ?? null, 3000),
            'reviewer_name' => self::shortName($customer['name']), 'status' => $moderated ? 'pending' : 'published',
            'published_at' => $moderated ? null : $now,
        ]);
        $this->audit->log('marketplace.review_submitted', 'marketplace_review', $id, null, ['booking_id' => $booking['id'], 'rating' => $rating], actorType: TenantContext::ACTOR_CUSTOMER, actor: ['id' => null, 'name' => $customer['name']]);

        return $this->present($this->load($id));
    }

    // ---- staff ------------------------------------------------------------

    public function paginate(array $params, array $filters = []): array
    {
        $model = new ReviewModel();
        if (! empty($filters['status'])) {
            $model->where('status', $filters['status']);
        }
        if (! empty($filters['rating'])) {
            $model->where('rating', (int) $filters['rating']);
        }
        $page = Paginator::paginate($model, $params, ['title', 'body', 'reviewer_name'], ['created_at', 'rating'], 'created_at');
        $bookings = array_column((new BookingModel())->whereIn('id', array_column($page['items'], 'booking_id') ?: [''])->findAll(), null, 'id');
        $page['items'] = array_map(fn ($r) => [...$this->present($r), 'booking' => isset($bookings[$r['booking_id']]) ? array_intersect_key($bookings[$r['booking_id']], array_flip(['id', 'booking_number', 'title'])) : null], $page['items']);

        return $page;
    }

    public function moderate(string $id, string $status): array
    {
        if (! in_array($status, ['published', 'hidden'], true)) {
            throw new ValidationException('Unknown review status.', ['status' => 'Use published or hidden.']);
        }
        $review = $this->load($id);
        (new ReviewModel())->update($id, ['status' => $status, 'published_at' => $status === 'published' ? ($review['published_at'] ?? date('Y-m-d H:i:s')) : $review['published_at']]);
        $this->audit->log('marketplace.review_' . $status, 'marketplace_review', $id, ['status' => $review['status']], ['status' => $status]);

        return $this->present($this->load($id));
    }

    public function respond(string $id, ?string $response): array
    {
        $review = $this->load($id);
        $text = $this->clean($response, 2000);
        (new ReviewModel())->update($id, ['response' => $text, 'responded_at' => $text === null ? null : date('Y-m-d H:i:s')]);
        $this->audit->log('marketplace.review_responded', 'marketplace_review', $id, ['response' => $review['response']], ['response' => $text]);

        return $this->present($this->load($id));
    }

    // ---- public -----------------------------------------------------------

    /** Published reviews and the rating summary for the current (public) tenant. */
    public function publicPage(array $params): array
    {
        $model = (new ReviewModel())->where('status', 'published');
        if ($params['sort'] === null) {
            $params = [...$params, 'sort' => 'published_at', 'direction' => 'desc'];
        }
        $page = Paginator::paginate($model, $params, [], ['published_at', 'rating'], 'published_at');
        $page['items'] = array_map(fn ($r) => $this->publicPresent($r), $page['items']);

        return $page;
    }

    /** @return array{average: float|null, count: int, distribution: array<int, int>} */
    public function summary(): array
    {
        $rows = db_connect()->table('marketplace_reviews')->select('rating, COUNT(*) AS total')
            ->where('tenant_id', $this->context->requireTenantId())->where('status', 'published')
            ->groupBy('rating')->get()->getResultArray();
        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $sum = 0;
        $count = 0;
        foreach ($rows as $row) {
            $distribution[(int) $row['rating']] = (int) $row['total'];
            $sum += (int) $row['rating'] * (int) $row['total'];
            $count += (int) $row['total'];
        }

        return ['average' => $count > 0 ? round($sum / $count, 1) : null, 'count' => $count, 'distribution' => $distribution];
    }

    /**
     * Per-resource rating averages for the current tenant (marketplace cards).
     *
     * @return array<string, array{average: float, count: int}>
     */
    public function resourceRatings(): array
    {
        $rows = db_connect()->table('marketplace_reviews')->select('resource_id, AVG(rating) AS average, COUNT(*) AS total')
            ->where('tenant_id', $this->context->requireTenantId())->where('status', 'published')->where('resource_id IS NOT NULL')
            ->groupBy('resource_id')->get()->getResultArray();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['resource_id']] = ['average' => round((float) $row['average'], 1), 'count' => (int) $row['total']];
        }

        return $out;
    }

    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'Guest';
        $last = count($parts) > 1 ? mb_strtoupper(mb_substr((string) end($parts), 0, 1)) . '.' : '';

        return mb_substr(trim($first . ' ' . $last), 0, 100) ?: 'Guest';
    }

    private function present(array $row): array
    {
        return [
            'id' => $row['id'], 'booking_id' => $row['booking_id'], 'resource_id' => $row['resource_id'], 'rating' => (int) $row['rating'],
            'title' => $row['title'], 'body' => $row['body'], 'reviewer_name' => $row['reviewer_name'], 'status' => $row['status'],
            'response' => $row['response'], 'responded_at' => $row['responded_at'], 'published_at' => $row['published_at'], 'created_at' => $row['created_at'],
        ];
    }

    private function publicPresent(array $row): array
    {
        return array_intersect_key($this->present($row), array_flip(['id', 'rating', 'title', 'body', 'reviewer_name', 'response', 'responded_at', 'published_at']));
    }

    private function clean(mixed $value, int $max): ?string
    {
        $text = trim(strip_tags((string) ($value ?? '')));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private function load(string $id): array
    {
        return (new ReviewModel())->find($id) ?? throw new NotFoundException('Review not found.');
    }
}
