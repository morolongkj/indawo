<?php

namespace App\Modules\Events\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Events\Services\EventService;
use CodeIgniter\HTTP\ResponseInterface;

final class PublicEventsController extends ApiController
{
    public function index(string $slug): ResponseInterface
    {
        return $this->ok(EventService::make()->publicList());
    }

    public function show(string $slug, string $eventSlug): ResponseInterface
    {
        return $this->ok(EventService::make()->publicDetail($eventSlug));
    }
}
