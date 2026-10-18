<?php

namespace App\Modules\Catering\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Catering\Models\MealPackageModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Public: fixed-price meal packages customers can add to a package booking. */
final class PublicCateringController extends ApiController
{
    public function packages(): ResponseInterface
    {
        if (! service('featureService')->isEnabled('public_booking')) {
            throw new \App\Core\Exceptions\NotFoundException('Public booking is not available.');
        }
        $rows = (new MealPackageModel())->where('active', 1)->where('pricing_type !=', 'custom')->orderBy('meal_type')->orderBy('name')->findAll();

        return $this->ok(array_map(static fn ($p) => [
            'id' => $p['id'], 'name' => $p['name'], 'description' => $p['description'], 'meal_type' => $p['meal_type'],
            'pricing_type' => $p['pricing_type'], 'price' => (float) $p['price'], 'currency' => $p['currency'],
            'minimum_quantity' => (int) $p['minimum_quantity'],
        ], $rows));
    }
}
