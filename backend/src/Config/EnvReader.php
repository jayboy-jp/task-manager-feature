<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Typed access to an environment map. Every failure is a ConfigurationException that names the variable
 * (never its value, which may be a secret).
 */
final readonly class EnvReader
{
    /** @param array<string, mixed> $env */
    public function __construct(private array $env)
    {
    }

    public function string(string $name, string $default = ''): string
    {
        $value = $this->env[$name] ?? null;

        return is_string($value) ? trim($value) : $default;
    }

    /** An unset or empty variable means null. */
    public function optionalString(string $name): ?string
    {
        $value = $this->string($name);

        return $value === '' ? null : $value;
    }

    public function int(string $name, int $default, int $min = 0, int $max = PHP_INT_MAX): int
    {
        $raw = $this->string($name);
        if ($raw === '') {
            return $default;
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            throw new ConfigurationException(sprintf('%s must be an integer between %d and %d.', $name, $min, $max));
        }

        return $value;
    }

    public function bool(string $name, bool $default): bool
    {
        $raw = strtolower($this->string($name));

        return match ($raw) {
            '' => $default,
            'true', '1', 'yes', 'on' => true,
            'false', '0', 'no', 'off' => false,
            default => throw new ConfigurationException(sprintf('%s must be true or false.', $name)),
        };
    }

    /**
     * @param list<string> $allowed
     * @return string one of $allowed (compared case-insensitively, returned lower-case)
     */
    public function choice(string $name, string $default, array $allowed): string
    {
        $value = strtolower($this->string($name, $default));
        if ($value === '') {
            $value = $default;
        }
        if (!in_array($value, $allowed, true)) {
            throw new ConfigurationException(sprintf('%s must be one of: %s.', $name, implode(', ', $allowed)));
        }

        return $value;
    }

    /** @return list<string> comma-separated list, blanks dropped */
    public function list(string $name): array
    {
        $items = array_map('trim', explode(',', $this->string($name)));

        return array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
    }
}
