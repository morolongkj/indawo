<?php

namespace App\Core\Models;

use App\Core\Support\Uuid;
use CodeIgniter\Model;

/**
 * Base model for every Indawo table: UUID primary keys, timestamps,
 * array results and JSON column handling.
 */
abstract class BaseModel extends Model
{
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $dateFormat       = 'datetime';
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';
    protected $protectFields    = true;

    /** Columns stored as JSON text, decoded to arrays on read. */
    protected array $jsonFields = [];

    protected $beforeInsert = ['assignUuid', 'encodeJson'];
    protected $beforeUpdate = ['encodeJson'];
    protected $afterFind    = ['decodeJson'];

    /** Columns that may be set on insert but never changed afterwards. */
    protected array $immutableFields = ['id'];

    protected function doProtectFieldsForInsert(array $row): array
    {
        $keep = array_intersect_key($row, array_flip($this->immutableFields));

        return $keep + parent::doProtectFields($row);
    }

    protected function doProtectFields(array $row): array
    {
        return parent::doProtectFields(array_diff_key($row, array_flip($this->immutableFields)));
    }

    protected function assignUuid(array $data): array
    {
        if ($this->primaryKey === 'id' && empty($data['data']['id'])) {
            $data['data']['id'] = Uuid::v7();
        }

        return $data;
    }

    protected function encodeJson(array $data): array
    {
        foreach ($this->jsonFields as $field) {
            if (array_key_exists($field, $data['data'] ?? []) && is_array($data['data'][$field])) {
                $data['data'][$field] = json_encode($data['data'][$field], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }

        return $data;
    }

    protected function decodeJson(array $data): array
    {
        if ($this->jsonFields === [] || empty($data['data'])) {
            return $data;
        }

        $decode = function (array $row): array {
            foreach ($this->jsonFields as $field) {
                if (isset($row[$field]) && is_string($row[$field])) {
                    $row[$field] = json_decode($row[$field], true) ?? [];
                }
            }

            return $row;
        };

        if ($data['singleton'] ?? false) {
            $data['data'] = is_array($data['data']) ? $decode($data['data']) : $data['data'];
        } else {
            $data['data'] = array_map($decode, $data['data']);
        }

        return $data;
    }

    /**
     * Insert and return the new row's id (UUID).
     */
    public function create(array $row): string
    {
        if (empty($row['id'])) {
            $row['id'] = Uuid::v7();
        }
        $this->insert($row);

        return $row['id'];
    }
}
