<?php
declare(strict_types=1);

/**
 * Terjemahan otomatis teks (headline, bagian case study). $html = true: tag HTML dipertahankan (hanya DeepL; MyMemory
 * tidak andal untuk HTML/teks panjang sehingga bagian rich yang gagal diterjemahkan jatuh ke bahasa Indonesia). Kegagalan TIDAK pernah melempar: mengembalikan null
 * dan pemanggil memutuskan fallback (API publik jatuh ke bahasa Indonesia).
 *   - DEEPL_API_KEY diisi -> DeepL (kunci berakhiran ":fx" memakai api-free.deepl.com)
 *   - kosong              -> MyMemory (tanpa kunci; kuota anonim terbatas, cukup untuk headline)
 */
final class Translator
{
    private const TIMEOUT = 6;
    private const DEEPL = ['id' => 'ID', 'en' => 'EN-US'];

    /** Pengganti untuk tes: fn(string $text, string $from, string $to): ?string */
    public static ?\Closure $override = null;

    public static function translate(string $text, string $from = 'id', string $to = 'en', bool $html = false): ?string
    {
        $src = trim($text);
        if ($src === '' || $from === $to || !isset(self::DEEPL[$from], self::DEEPL[$to])) {
            return null;
        }
        try {
            if (self::$override) {
                $out = (self::$override)($src, $from, $to);
            } else {
                $key = trim((string) ($_ENV['DEEPL_API_KEY'] ?? ''));
                $out = $key !== '' ? self::deepl($src, $from, $to, $key, $html) : self::myMemory($src, $from, $to);
            }
        } catch (Throwable $e) {
            error_log('[translate] ' . $e->getMessage());
            return null;
        }
        $out = is_string($out) ? trim($out) : '';
        return $out === '' ? null : $out;
    }

    private static function deepl(string $text, string $from, string $to, string $key, bool $html = false): ?string
    {
        $host = str_ends_with($key, ':fx') ? 'api-free.deepl.com' : 'api.deepl.com';
        $res = self::http("https://$host/v2/translate", 'POST', ['Authorization: DeepL-Auth-Key ' . $key, 'Content-Type: application/json'],
            json_encode(['text' => [$text], 'source_lang' => self::DEEPL[$from], 'target_lang' => self::DEEPL[$to]] + ($html ? ['tag_handling' => 'html'] : [])));
        return is_array($res) && isset($res['translations'][0]['text']) ? (string) $res['translations'][0]['text'] : null;
    }

    private static function myMemory(string $text, string $from, string $to): ?string
    {
        $res = self::http('https://api.mymemory.translated.net/get?q=' . rawurlencode($text) . "&langpair=$from|$to", 'GET');
        if (!is_array($res) || (int) ($res['responseStatus'] ?? 0) !== 200) {
            return null;
        }
        $out = $res['responseData']['translatedText'] ?? null;
        // MyMemory menjawab 200 dengan teks peringatan kuota di dalam translatedText
        return is_string($out) && !preg_match('/MYMEMORY WARNING/i', $out) ? $out : null;
    }

    private static function http(string $url, string $method, array $headers = [], ?string $body = null): mixed
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => self::TIMEOUT, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return $raw !== false && $code >= 200 && $code < 300 ? json_decode((string) $raw, true) : null;
    }
}
