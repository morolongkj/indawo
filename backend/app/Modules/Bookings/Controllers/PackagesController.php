<?php

namespace App\Modules\Bookings\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Bookings\Models\BookingPackageModel;
use App\Modules\Bookings\Services\PackageService;
use CodeIgniter\HTTP\ResponseInterface;

final class PackagesController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->ok(PackageService::make()->all());
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok(PackageService::make()->find($id));
    }

    public function save(?string $id = null): ResponseInterface
    {
        $required = $id === null ? 'required' : 'permit_empty';
        $data = $this->validated([
            'name' => $required . '|string|max_length[150]', 'description' => 'permit_empty|string|max_length[5000]',
            'package_type' => 'permit_empty|in_list[' . implode(',', BookingPackageModel::TYPES) . ']',
            'pricing_type' => $required . '|in_list[' . implode(',', BookingPackageModel::PRICING_TYPES) . ']',
            'price' => $required . '|decimal|greater_than_equal_to[0]', 'minimum_quantity' => 'permit_empty|is_natural_no_zero',
            'is_public' => 'permit_empty|bool_like', 'active' => 'permit_empty|bool_like', 'components' => 'permit_empty|is_array_value',
        ]);
        $package = PackageService::make()->save($data, $id);

        return $id === null ? $this->created($package, 'Package created.') : $this->ok($package, 'Package updated.');
    }
}
