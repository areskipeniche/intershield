<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Models;

use CodeIgniter\Model;

class UserMetadataModel extends Model
{
    protected $table         = 'user_metadata';
    protected $primaryKey    = 'id';
    protected $allowedFields = ['user_id', 'meta_key', 'meta_value'];
    protected $useTimestamps = true;
    protected $returnType    = 'array';

    /** @return array<string, string|null> */
    public function valuesFor(int|string $userId): array
    {
        $rows = $this->where('user_id', $userId)->findAll();
        $values = [];
        foreach ($rows as $row) {
            $values[$row['meta_key']] = $row['meta_value'];
        }
        return $values;
    }

    /** @param array<string, mixed> $values */
    public function syncFor(int|string $userId, array $values): void
    {
        foreach ($values as $key => $value) {
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,99}$/', (string) $key)) {
                continue;
            }
            $existing = $this->where(['user_id' => $userId, 'meta_key' => $key])->first();
            $payload = ['user_id' => $userId, 'meta_key' => $key, 'meta_value' => is_scalar($value) ? (string) $value : null];
            if ($existing === null) $this->insert($payload); else $this->update($existing['id'], $payload);
        }
    }
}
