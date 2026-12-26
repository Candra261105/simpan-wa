<?php

namespace App\Models\Builders;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builder khusus Chat yang transparan terhadap kolom PII terenkripsi:
 * - contact_number: nilai pencarian dienkripsi deterministik agar cocok dengan kolom.
 * - message: kesamaan/!= diarahkan ke message_hash (HMAC-SHA256).
 */
class ChatBuilder extends Builder
{
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (is_array($column)) {
            return parent::where(function ($q) use ($column) {
                foreach ($column as $key => $item) {
                    if (is_int($key) && is_array($item)) {
                        $q->where(...$item);
                    } else {
                        $q->where($key, '=', $item);
                    }
                }
            }, null, null, $boolean);
        }
        [$column, $operator, $value] = $this->translatePii($column, $operator, $value, func_num_args());

        return parent::where($column, $operator, $value, $boolean);
    }

    public function orWhere($column, $operator = null, $value = null)
    {
        [$column, $operator, $value] = $this->translatePii($column, $operator, $value, func_num_args());

        return parent::orWhere($column, $operator, $value);
    }

    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        if ($values instanceof Arrayable) {
            $values = $values->toArray();
        }
        if (is_string($column) && $column === 'contact_number' && is_array($values)) {
            $values = array_map(fn ($v) => is_string($v) ? DeterministicEncrypted::encryptValue($v) : $v, $values);
        } elseif (is_string($column) && $column === 'message' && is_array($values)) {
            $column = 'message_hash';
            $values = array_map(fn ($v) => is_string($v) ? EncryptedPii::hashValue($v) : $v, $values);
        }

        return parent::whereIn($column, $values, $boolean, $not);
    }

    public function orWhereIn($column, $values)
    {
        return $this->whereIn($column, $values, 'or');
    }

    /**
     * @return array{0: mixed, 1: mixed, 2: mixed}
     */
    private function translatePii(mixed $column, mixed $operator, mixed $value, int $argc): array
    {
        if (! is_string($column)) {
            return [$column, $operator, $value];
        }

        // Bentuk where('kolom', $nilai) → operator '='
        if ($argc === 2) {
            $value = $operator;
            $operator = '=';
        }

        if (! is_string($operator) || ! is_scalar($value)) {
            return [$column, $operator, $value];
        }

        $op = strtolower(trim($operator));

        if ($column === 'contact_number' && in_array($op, ['=', '!=', '<>'], true)) {
            $value = DeterministicEncrypted::encryptValue((string) $value);
        } elseif ($column === 'contact_number' && in_array($op, ['like', 'not like'], true)) {
            // Ciphertext tidak bisa dicari dengan LIKE; jangan pernah mencocokkan ciphertext mentah.
            $value = "\0__never_match__";
        } elseif ($column === 'message' && in_array($op, ['=', '!=', '<>'], true)) {
            $column = 'message_hash';
            $value = EncryptedPii::hashValue((string) $value);
        } elseif (in_array($column, ['message', 'contact_name', 'transcription', 'ai_summary'], true)
            && in_array($op, ['like', 'not like'], true)) {
            // Kolom terenkripsi non-deterministik tidak bisa dicari via SQL LIKE.
            $value = "\0__never_match__";
        }

        return [$column, $operator, $value];
    }
}
