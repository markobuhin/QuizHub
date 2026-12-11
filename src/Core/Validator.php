<?php
declare(strict_types=1);

namespace App\Core;

/** Validacija na poslužitelju. Za svako polje pamti se samo prva greška. */
final class Validator
{
    private array $errors = [];

    public function __construct(private readonly array $data)
    {
    }

    public function required(string $field, string $label): self
    {
        if (trim((string) ($this->data[$field] ?? '')) === '') {
            $this->add($field, "$label je obavezno polje.");
        }
        return $this;
    }

    public function length(string $field, string $label, int $min, int $max): self
    {
        $len = mb_strlen((string) ($this->data[$field] ?? ''));
        if ($len < $min || $len > $max) {
            $this->add($field, "$label mora imati između $min i $max znakova.");
        }
        return $this;
    }

    public function email(string $field, string $label): self
    {
        if (!filter_var($this->data[$field] ?? '', FILTER_VALIDATE_EMAIL)) {
            $this->add($field, "$label nije ispravna e-mail adresa.");
        }
        return $this;
    }

    public function regex(string $field, string $pattern, string $message): self
    {
        if (!preg_match($pattern, (string) ($this->data[$field] ?? ''))) {
            $this->add($field, $message);
        }
        return $this;
    }

    /** Lozinka: najmanje 8 znakova, barem jedno slovo i jedna znamenka. */
    public function password(string $field, string $label): self
    {
        $value = (string) ($this->data[$field] ?? '');
        if (mb_strlen($value) < 8 || !preg_match('/[A-Za-z]/', $value) || !preg_match('/\d/', $value)) {
            $this->add($field, "$label mora imati najmanje 8 znakova, barem jedno slovo i jednu znamenku.");
        }
        return $this;
    }

    public function same(string $field, string $other, string $message): self
    {
        if (($this->data[$field] ?? null) !== ($this->data[$other] ?? null)) {
            $this->add($field, $message);
        }
        return $this;
    }

    public function add(string $field, string $message): self
    {
        $this->errors[$field] ??= $message;
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
