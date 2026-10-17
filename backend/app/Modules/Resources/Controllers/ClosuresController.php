<?php

namespace App\Modules\Resources\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Resources\Models\ClosureModel;
use App\Modules\Resources\Services\ClosureService;
use CodeIgniter\HTTP\ResponseInterface;

final class ClosuresController extends ApiController
{
    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'permit_empty';

        return [
            'resource_id' => 'permit_empty|is_uuid',
            'branch_id'   => 'permit_empty|is_uuid',
            'type'        => 'permit_empty|in_list[' . implode(',', ClosureModel::TYPES) . ']',
            'title'       => "{$req}|string|max_length[150]",
            'starts_at'   => "{$req}|string|max_length[19]",
            'ends_at'     => "{$req}|string|max_length[19]",
            'quantity'    => 'permit_empty|is_natural_no_zero',
            'notes'       => 'permit_empty|string|max_length[2000]',
        ];
    }

    private function service(): ClosureService
    {
        return new ClosureService($this->context(), service('audit'));
    }

    public function index(): ResponseInterface
    {
        $filters = array_intersect_key($this->request->getGet() ?? [], array_flip(['resource_id', 'branch_id', 'type', 'from', 'to']));

        return $this->ok($this->service()->list($filters));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules(true))), 'Closure created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules(false))), 'Closure updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Closure deleted.');
    }
}
