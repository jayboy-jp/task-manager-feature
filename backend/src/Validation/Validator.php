<?php

declare(strict_types=1);

namespace App\Validation;

use App\Exception\BadRequestException;
use App\Exception\ValidationException;
use BackedEnum;

/**
 * Validates and normalises one JSON body or one query string.
 *
 * Every typed reader records its problems instead of throwing, so a single pass reports every invalid field
 * and the client can fix them all at once. Controllers read only the fields they allow-list, which is also
 * what protects against mass assignment: unknown input keys are never looked at.
 *
 * The two factories differ only in what throwIfInvalid() throws (422 for bodies, 400 invalid_query for query
 * strings) and in whether strings are accepted for booleans and integers (query strings carry nothing else).
 */
final class Validator
{
    private const DATE_MIN_YEAR = 1970;
    private const DATE_MAX_YEAR = 2100;
    private const EMAIL_MAX_LENGTH = 254;
    private const PASSWORD_MIN_LENGTH = 10;
    private const PASSWORD_MAX_LENGTH = 128;

    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @param array<array-key, mixed> $input */
    private function __construct(
        private readonly array $input,
        private readonly bool $isQuery,
    ) {
    }

    /** @param array<array-key, mixed> $input */
    public static function forBody(array $input): self
    {
        return new self($input, false);
    }

    /** @param array<array-key, mixed> $input */
    public static function forQuery(array $input): self
    {
        return new self($input, true);
    }

    /** True when the key is present, even with a null value. This is what gives PATCH its "only what was sent" semantics. */
    public function has(string $field): bool
    {
        return array_key_exists($field, $this->input);
    }

    /**
     * Trims, rejects control characters (tab, LF and CR stay legal so descriptions can be multi-line) and
     * counts characters, not bytes. With $nullable an empty value after trimming becomes null, otherwise it
     * is an error.
     */
    public function string(string $field, int $min = 1, int $max = 255, bool $required = true, bool $nullable = false): ?string
    {
        $raw = $this->read($field, $required, $nullable);
        if ($raw === null) {
            return null;
        }
        if (!is_string($raw)) {
            $this->fail($field, $this->label($field) . ' must be a string.');
            return null;
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $this->fail($field, $this->label($field) . ' must be valid UTF-8 text.');
            return null;
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $raw) === 1) {
            $this->fail($field, $this->label($field) . ' must not contain control characters.');
            return null;
        }

        $value = $this->trim($raw);
        if ($value === '') {
            if ($nullable) {
                return null;
            }
            $this->fail($field, $required ? $this->label($field) . ' is required.' : $this->label($field) . ' must not be blank.');
            return null;
        }

        return $this->checkLength($field, $value, $min, $max) ? $value : null;
    }

    /** Trimmed, lower-cased (so uniqueness and login are case-insensitive), at most 254 characters. */
    public function email(string $field, bool $required = true): ?string
    {
        $raw = $this->read($field, $required, false);
        if ($raw === null) {
            return null;
        }
        if (!is_string($raw)) {
            $this->fail($field, 'Must be a valid e-mail address.');
            return null;
        }

        $value = mb_strtolower($this->trim($raw));
        if ($value === '') {
            $this->fail($field, $required ? $this->label($field) . ' is required.' : $this->label($field) . ' must not be blank.');
            return null;
        }
        if (mb_strlen($value) > self::EMAIL_MAX_LENGTH) {
            $this->fail($field, $this->label($field) . ' must be at most ' . self::EMAIL_MAX_LENGTH . ' characters.');
            return null;
        }
        // FILTER_VALIDATE_EMAIL accepts "user@localhost"; a real address needs a dotted domain.
        $at = strrpos($value, '@');
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false || $at === false || !str_contains(substr($value, $at + 1), '.')) {
            $this->fail($field, 'Must be a valid e-mail address.');
            return null;
        }

        return $value;
    }

    /**
     * Never trimmed or otherwise altered (surrounding spaces are legitimate password characters).
     * 10 to 128 characters with at least one letter and one digit.
     */
    public function password(string $field, bool $required = true): ?string
    {
        $raw = $this->read($field, $required, false);
        if ($raw === null) {
            return null;
        }
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8') || preg_match('/\p{Cc}/u', $raw) === 1) {
            $this->fail($field, $this->label($field) . ' must be text without control characters.');
            return null;
        }
        if ($raw === '') {
            $this->fail($field, $this->label($field) . ' is required.');
            return null;
        }
        if (!$this->checkLength($field, $raw, self::PASSWORD_MIN_LENGTH, self::PASSWORD_MAX_LENGTH)) {
            return null;
        }
        if (preg_match('/\p{L}/u', $raw) !== 1 || preg_match('/\p{Nd}/u', $raw) !== 1) {
            $this->fail($field, $this->label($field) . ' must contain at least one letter and one digit.');
            return null;
        }

        return $raw;
    }

    /**
     * A password that is being checked, not chosen (sign-in, "current password"). Never trimmed, 1 to 128
     * characters, and the strength policy is NOT applied: an account created under an older policy must still
     * be able to sign in, and a policy message here would only teach an attacker the rules.
     */
    public function existingPassword(string $field): ?string
    {
        $raw = $this->read($field, true, false);
        if ($raw === null) {
            return null;
        }
        if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
            $this->fail($field, $this->label($field) . ' must be text.');
            return null;
        }
        if ($raw === '') {
            $this->fail($field, $this->label($field) . ' is required.');
            return null;
        }

        return $this->checkLength($field, $raw, 1, self::PASSWORD_MAX_LENGTH) ? $raw : null;
    }

    /** JSON integers, or (query strings only) decimal digit strings. Floats and "1.0" are rejected. */
    public function int(string $field, int $min = 1, ?int $max = null, bool $required = false, bool $nullable = false): ?int
    {
        $raw = $this->read($field, $required, $nullable);
        if ($raw === null) {
            return null;
        }

        $value = null;
        if (is_int($raw)) {
            $value = $raw;
        } elseif ($this->isQuery && is_string($raw) && preg_match('/^-?\d{1,18}$/', $raw) === 1) {
            $value = (int) $raw;
        }
        if ($value === null || $value < $min || ($max !== null && $value > $max)) {
            $this->fail($field, $max === null
                ? 'Must be an integer of at least ' . $min . '.'
                : 'Must be an integer between ' . $min . ' and ' . $max . '.');
            return null;
        }

        return $value;
    }

    /** JSON booleans, or (query strings only) "true", "false", "1" and "0". */
    public function bool(string $field, bool $required = false): ?bool
    {
        $raw = $this->read($field, $required, false);
        if ($raw === null) {
            return null;
        }
        if (is_bool($raw)) {
            return $raw;
        }
        if ($this->isQuery && is_string($raw)) {
            if ($raw === 'true' || $raw === '1') {
                return true;
            }
            if ($raw === 'false' || $raw === '0') {
                return false;
            }
        }

        $this->fail($field, 'Must be true or false.');
        return null;
    }

    /** A real calendar date as 'YYYY-MM-DD' within 1970-01-01..2100-12-31 (so 2026-02-30 is rejected). */
    public function date(string $field, bool $required = false, bool $nullable = true): ?string
    {
        $raw = $this->read($field, $required, $nullable);
        if ($raw === null) {
            return null;
        }

        $message = 'Must be a valid date in the format YYYY-MM-DD.';
        if (!is_string($raw) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->fail($field, $message);
            return null;
        }
        if ((int) $m[1] < self::DATE_MIN_YEAR || (int) $m[1] > self::DATE_MAX_YEAR) {
            $this->fail($field, 'Must be a date between 1970-01-01 and 2100-12-31.');
            return null;
        }

        return $raw;
    }

    /**
     * Exact (case-sensitive) match against the cases of a string-backed enum.
     *
     * @template T of BackedEnum
     * @param class-string<T> $enumClass
     * @return T|null
     */
    public function enum(string $field, string $enumClass, bool $required = false, bool $nullable = false): ?BackedEnum
    {
        $raw = $this->read($field, $required, $nullable);
        if ($raw === null) {
            return null;
        }

        $case = is_string($raw) ? $enumClass::tryFrom($raw) : null;
        if ($case === null) {
            $this->fail($field, 'Must be one of: ' . implode(', ', self::caseValues($enumClass)) . '.');
        }

        return $case;
    }

    /**
     * Reads "a,b,c" (or a JSON array of strings) as a list of enum cases, plus raw $extraValues such as
     * 'none' that are not cases of the enum. Duplicates collapse, empty items are ignored, a missing or
     * empty field gives an empty list.
     *
     * @template T of BackedEnum
     * @param class-string<T> $enumClass
     * @param list<string> $extraValues
     * @return list<T|string>
     */
    public function enumList(string $field, string $enumClass, array $extraValues = []): array
    {
        $raw = $this->read($field, false, false);
        if ($raw === null) {
            return [];
        }

        $items = is_string($raw) ? explode(',', $raw) : $raw;
        $result = [];
        $seen = [];
        $valid = true;
        foreach (is_array($items) ? $items : [null] as $item) {
            if (!is_string($item)) {
                $valid = false;
                continue;
            }
            $item = $this->trim($item);
            if ($item === '' || isset($seen[$item])) {
                continue;
            }
            $seen[$item] = true;
            if (in_array($item, $extraValues, true)) {
                $result[] = $item;
                continue;
            }
            $case = $enumClass::tryFrom($item);
            if ($case === null) {
                $valid = false;
                continue;
            }
            $result[] = $case;
        }

        if (!$valid) {
            $this->fail($field, 'Each value must be one of: ' . implode(', ', [...self::caseValues($enumClass), ...$extraValues]) . '.');
            return [];
        }

        return $result;
    }

    /** Records a custom error, for rules that span several fields or need the database. */
    public function fail(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @throws ValidationException 422 validation_failed for a body
     * @throws BadRequestException 400 invalid_query for a query string
     */
    public function throwIfInvalid(): void
    {
        if ($this->passes()) {
            return;
        }
        if ($this->isQuery) {
            throw new BadRequestException('invalid_query', 'One or more query parameters are invalid.', $this->errors);
        }

        throw new ValidationException($this->errors);
    }

    /**
     * Returns the raw value, or null when the field is absent or an allowed null. Records the error for a
     * missing required field and for a null that is not allowed.
     */
    private function read(string $field, bool $required, bool $nullable): mixed
    {
        if (!$this->has($field)) {
            if ($required) {
                $this->fail($field, $this->label($field) . ' is required.');
            }
            return null;
        }

        $value = $this->input[$field];
        if ($value === null && !$nullable) {
            $this->fail($field, $required ? $this->label($field) . ' is required.' : $this->label($field) . ' must not be null.');
        }

        return $value;
    }

    private function checkLength(string $field, string $value, int $min, int $max): bool
    {
        $length = mb_strlen($value);
        if ($length < $min) {
            $this->fail($field, $this->label($field) . ' must be at least ' . $min . ($min === 1 ? ' character.' : ' characters.'));
            return false;
        }
        if ($length > $max) {
            $this->fail($field, $this->label($field) . ' must be at most ' . $max . ($max === 1 ? ' character.' : ' characters.'));
            return false;
        }

        return true;
    }

    /** Trims Unicode whitespace as well as ASCII (a no-break space pasted from a web page is still padding). */
    private function trim(string $value): string
    {
        return (string) preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);
    }

    private function label(string $field): string
    {
        return ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * @param class-string<BackedEnum> $enumClass
     * @return list<string>
     */
    private static function caseValues(string $enumClass): array
    {
        return array_map(static fn (BackedEnum $case): string => (string) $case->value, $enumClass::cases());
    }
}
