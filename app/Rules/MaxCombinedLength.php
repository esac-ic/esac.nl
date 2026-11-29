<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The fields joined with spaces (empty ones left out, like User::getName() and getAddress() do)
 * may be at most $max characters, e.g. first name + preposition + last name for e-Boekhouden.
 */
class MaxCombinedLength implements ValidationRule, DataAwareRule
{
    private array $data = [];

    /** @param string[] $fields */
    public function __construct(private readonly array $fields, private readonly int $max, private readonly string $label)
    {
    }

    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $combined = implode(' ', array_filter(array_map(
            fn (string $field) => trim((string) ($this->data[$field] ?? '')),
            $this->fields,
        ), fn (string $part) => $part !== ''));

        if (mb_strlen($combined) > $this->max) {
            $fail("The full {$this->label} may be at most {$this->max} characters, it is " . mb_strlen($combined) . '.');
        }
    }
}
