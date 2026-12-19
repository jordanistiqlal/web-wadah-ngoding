<?php
declare(strict_types=1);

/**
 * Validator skema kecil (port dari API Node: lib/validate.js). Spec per field:
 *   ['type' => 'string|int|number|bool|date|url|email|enum|array|object|map', 'required', 'nullable', 'min', 'max', 'values', 'items', 'shape', 'pattern', 'patternMessage']
 * Field kosong (null / '') -> null (artinya "dikosongkan"); field tidak dikirim -> tidak ada di hasil.
 */
final class Validate
{
    public static function string(array $o = []): array { return ['type' => 'string'] + $o; }
    public static function int(array $o = []): array { return ['type' => 'int'] + $o; }
    public static function number(array $o = []): array { return ['type' => 'number'] + $o; }
    public static function bool(array $o = []): array { return ['type' => 'bool'] + $o; }
    public static function date(array $o = []): array { return ['type' => 'date'] + $o; }
    public static function url(array $o = []): array { return ['type' => 'url'] + $o; }
    public static function email(array $o = []): array { return ['type' => 'email'] + $o; }
    public static function enum(array $values, array $o = []): array { return ['type' => 'enum', 'values' => $values] + $o; }
    public static function array(array $items, array $o = []): array { return ['type' => 'array', 'items' => $items] + $o; }
    public static function object(array $shape, array $o = []): array { return ['type' => 'object', 'shape' => $shape] + $o; }
    public static function map(array $values, array $o = []): array { return ['type' => 'map', 'values' => $values] + $o; }

    /**
     * Validasi body. Objek (stdClass) diperlakukan sebagai array asosiatif.
     * @param callable(array,array&):void|null $cross galat lintas-field: ($value, &$errors)
     * @return array nilai tervalidasi
     * @throws ServiceException type=validation dengan fields
     */
    public static function run(array $shape, mixed $input, ?callable $cross = null): array
    {
        $input = json_decode((string) json_encode($input), true);
        $errors = [];
        if (!is_array($input) || ($input !== [] && array_is_list($input))) {
            $value = [];
            $errors['_body'] = 'body harus berupa objek JSON';
        } else {
            $value = self::shape($shape, $input, '', $errors);
        }
        if ($cross) {
            $cross($value, $errors);
        }
        if ($errors) {
            throw new ServiceException('validation', 'Validasi gagal.', 422, $errors);
        }
        return $value;
    }

    private static function undef(): object
    {
        static $u = null;
        return $u ??= new stdClass();
    }

    private static function shape(array $shape, array $input, string $path, array &$errors): array
    {
        $out = [];
        foreach ($shape as $key => $spec) {
            $p = $path === '' ? $key : "$path.$key";
            $v = self::check($spec, array_key_exists($key, $input) ? $input[$key] : self::undef(), $p, $errors);
            if ($v !== self::undef()) {
                $out[$key] = $v;
            }
        }
        return $out;
    }

    private static function isObject(mixed $v): bool
    {
        return is_array($v) && ($v === [] || !array_is_list($v));
    }

    public static function validDate(mixed $s): bool
    {
        return is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public static function validUrl(string $s): bool
    {
        if (preg_match('/\s/', $s)) {
            return false;
        }
        $u = parse_url($s);
        return is_array($u) && in_array(strtolower((string) ($u['scheme'] ?? '')), ['http', 'https'], true) && ($u['host'] ?? '') !== '';
    }

    private static function check(array $spec, mixed $value, string $path, array &$errors): mixed
    {
        $U = self::undef();
        if ($value === $U || $value === null || $value === '') {
            if (!empty($spec['required']) && !($value === null && !empty($spec['nullable']))) {
                $errors[$path] = 'wajib diisi';
                return $U;
            }
            return $value === $U ? $U : null;
        }
        $fail = static function (string $msg) use (&$errors, $path, $U) {
            $errors[$path] = $msg;
            return $U;
        };
        $min = $spec['min'] ?? null;
        $max = $spec['max'] ?? null;
        switch ($spec['type']) {
            case 'string':
                if (!is_string($value)) {
                    return $fail('harus berupa teks');
                }
                $v = ($spec['trim'] ?? true) === false ? $value : (string) preg_replace('/^\s+|\s+$/u', '', $value);
                $len = mb_strlen($v);
                if ($min !== null && $len < $min) { return $fail("minimal $min karakter"); }
                if ($max !== null && $len > $max) { return $fail("maksimal $max karakter"); }
                if (isset($spec['pattern']) && !preg_match($spec['pattern'], $v)) { return $fail($spec['patternMessage'] ?? 'format tidak valid'); }
                return $v;
            case 'enum':
                return in_array($value, $spec['values'], true) ? $value : $fail('harus salah satu dari: ' . implode(', ', $spec['values']));
            case 'int':
                if (!is_int($value)) { return $fail('harus bilangan bulat'); }
                if ($min !== null && $value < $min) { return $fail("minimal $min"); }
                if ($max !== null && $value > $max) { return $fail("maksimal $max"); }
                return $value;
            case 'number':
                if (!is_int($value) && !is_float($value)) { return $fail('harus berupa angka'); }
                if ($min !== null && $value < $min) { return $fail("minimal $min"); }
                if ($max !== null && $value > $max) { return $fail("maksimal $max"); }
                return $value;
            case 'bool':
                if (is_bool($value)) { return $value; }
                if ($value === 0 || $value === 1) { return (bool) $value; }
                return $fail('harus true atau false');
            case 'date':
                return self::validDate($value) ? $value : $fail('harus tanggal ISO YYYY-MM-DD yang valid');
            case 'url':
                if (!is_string($value) || !self::validUrl(trim($value))) { return $fail('harus URL http(s) yang valid'); }
                $v = trim($value);
                if ($max !== null && mb_strlen($v) > $max) { return $fail("maksimal $max karakter"); }
                return $v;
            case 'email':
                if (!is_string($value) || !preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', trim($value))) { return $fail('harus email yang valid'); }
                return trim($value);
            case 'array':
                if (!is_array($value) || !array_is_list($value)) { return $fail('harus berupa array'); }
                if ($min !== null && count($value) < $min) { return $fail("minimal $min item"); }
                if ($max !== null && count($value) > $max) { return $fail("maksimal $max item"); }
                $out = [];
                foreach ($value as $i => $item) {
                    $r = self::check($spec['items'], $item, "$path.$i", $errors);
                    $out[] = $r === $U ? null : $r;
                }
                return $out;
            case 'object':
                if (!self::isObject($value)) { return $fail('harus berupa objek'); }
                return self::shape($spec['shape'], $value, $path, $errors);
            case 'map':
                if (!self::isObject($value)) { return $fail('harus berupa objek'); }
                $out = [];
                foreach ($value as $k => $item) {
                    $r = self::check($spec['values'], $item, "$path.$k", $errors);
                    $out[$k] = $r === $U ? null : $r;
                }
                return $out;
        }
        throw new LogicException('tipe validator tidak dikenal: ' . $spec['type']);
    }
}
