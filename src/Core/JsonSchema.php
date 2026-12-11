<?php
declare(strict_types=1);

namespace App\Core;

use JsonException;
use RuntimeException;

/**
 * Provjera podataka prema JSON Schemi (draft 2020-12, podskup ključnih riječi).
 * Podržano: type, required, properties, additionalProperties (false), minProperties,
 * minLength, maxLength, pattern, minimum, maximum, enum.
 * Vlastita implementacija kako projekt ne bi ovisio o vanjskim bibliotekama.
 */
final class JsonSchema
{
    /** @var array<string,string> putanja polja => poruka */
    private array $errors = [];

    public function __construct(private readonly array $schema)
    {
    }

    public static function fromFile(string $path): self
    {
        try {
            $schema = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("Neispravna shema: $path", 0, $e);
        }
        return new self($schema);
    }

    /** @return array<string,string> prazno ako su podaci valjani */
    public function validate(mixed $data): array
    {
        $this->errors = [];
        $this->check($this->schema, $data, '');
        return $this->errors;
    }

    private function check(array $s, mixed $value, string $path): void
    {
        $label = $path === '' ? 'Tijelo zahtjeva' : $path;

        if (isset($s['type'])) {
            $types = (array) $s['type'];
            if (!$this->matchesAnyType($value, $types)) {
                $this->fail($path, "$label mora biti tipa: " . implode(' ili ', $types) . '.');
                return;   // ostale provjere nemaju smisla za krivi tip
            }
        }

        if (isset($s['enum']) && !in_array($value, $s['enum'], true)) {
            $allowed = implode(', ', array_map(static fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE), $s['enum']));
            $this->fail($path, "$label mora biti jedna od vrijednosti: $allowed.");
        }

        if (is_string($value)) {
            $len = mb_strlen($value);
            if (isset($s['minLength']) && $len < $s['minLength']) {
                $this->fail($path, "$label mora imati najmanje {$s['minLength']} znakova.");
            }
            if (isset($s['maxLength']) && $len > $s['maxLength']) {
                $this->fail($path, "$label smije imati najviše {$s['maxLength']} znakova.");
            }
            if (isset($s['pattern']) && !preg_match('/' . str_replace('/', '\/', $s['pattern']) . '/u', $value)) {
                $this->fail($path, "$label nije u ispravnom obliku.");
            }
        }

        if (is_int($value) || is_float($value)) {
            if (isset($s['minimum']) && $value < $s['minimum']) {
                $this->fail($path, "$label mora biti najmanje {$s['minimum']}.");
            }
            if (isset($s['maximum']) && $value > $s['maximum']) {
                $this->fail($path, "$label smije biti najviše {$s['maximum']}.");
            }
        }

        if (is_array($value) && !array_is_list($value) || $value === []) {
            $this->checkObject($s, $value, $path);
        }
    }

    private function checkObject(array $s, array $obj, string $path): void
    {
        $prefix = $path === '' ? '' : $path . '.';

        if (isset($s['minProperties']) && count($obj) < $s['minProperties']) {
            $this->fail($path, 'Potrebno je poslati barem ' . $s['minProperties'] . ' polje.');
        }
        foreach ($s['required'] ?? [] as $field) {
            if (!array_key_exists($field, $obj)) {
                $this->fail($prefix . $field, "Polje $prefix$field je obavezno.");
            }
        }
        $props = $s['properties'] ?? [];
        foreach ($obj as $key => $value) {
            if (isset($props[$key])) {
                $this->check($props[$key], $value, $prefix . $key);
            } elseif (($s['additionalProperties'] ?? true) === false) {
                $this->fail($prefix . $key, "Polje $prefix$key nije dopušteno.");
            }
        }
    }

    private function matchesAnyType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'string'  => is_string($value),
                'integer' => is_int($value),
                'number'  => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null'    => $value === null,
                'array'   => is_array($value) && array_is_list($value),
                'object'  => is_array($value) && (!array_is_list($value) || $value === []),
                default   => false,
            };
            if ($ok) {
                return true;
            }
        }
        return false;
    }

    private function fail(string $path, string $message): void
    {
        $this->errors[$path === '' ? '_body' : $path] ??= $message;
    }
}
