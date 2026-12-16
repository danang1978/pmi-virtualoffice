<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleString) {
            $val = $data[$field] ?? null;
            $strVal = is_string($val) ? trim($val) : $val;
            foreach (explode('|', $ruleString) as $rule) {
                if ($rule === 'required' && ($strVal === null || $strVal === '' || $strVal === [])) {
                    $errors[$field][] = "Kolom {$field} wajib diisi.";
                } elseif ($rule === 'email' && !empty($strVal) && !filter_var($strVal, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field][] = "Format email pada {$field} tidak valid.";
                } elseif (str_starts_with($rule, 'min:') && is_string($strVal)) {
                    $min = (int) substr($rule, 4);
                    if (mb_strlen($strVal) < $min) {
                        $errors[$field][] = "Kolom {$field} minimal {$min} karakter.";
                    }
                } elseif (str_starts_with($rule, 'max:') && is_string($strVal)) {
                    $max = (int) substr($rule, 4);
                    if (mb_strlen($strVal) > $max) {
                        $errors[$field][] = "Kolom {$field} maksimal {$max} karakter.";
                    }
                } elseif (str_starts_with($rule, 'in:') && !empty($strVal)) {
                    $allowed = explode(',', substr($rule, 3));
                    if (!in_array((string) $strVal, $allowed, true)) {
                        $errors[$field][] = "Nilai {$field} tidak valid.";
                    }
                }
            }
        }
        return $errors;
    }
}
