<?php
declare(strict_types=1);

/**
 * Sanitasi rich text berbasis allowlist (DOMDocument). Dipakai SAAT SIMPAN.
 * Tag di luar daftar dibuang (isi teksnya dipertahankan, kecuali script/style/dll yang dibuang total),
 * semua atribut dibuang kecuali href pada <a> (hanya http/https/mailto).
 */
final class HtmlSanitizer
{
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'a', 'blockquote', 'h2', 'h3', 'h4', 'code', 'pre'];
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template', 'svg', 'math', 'form', 'textarea', 'select', 'button', 'head', 'title', 'link', 'meta'];

    /** Teks biasa -> HTML aman: tiap blok (dipisah baris kosong) jadi <p>, baris tunggal jadi <br>. */
    public static function fromPlain(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            return '';
        }
        $out = [];
        foreach (preg_split('/\n{2,}/', $text) as $block) {
            $out[] = '<p>' . nl2br(htmlspecialchars(trim($block), ENT_QUOTES, 'UTF-8'), false) . '</p>';
        }
        return implode('', $out);
    }

    /** HTML -> teks biasa satu paragraf per blok (untuk kolom lama dan pratinjau). */
    public static function toPlain(string $html): string
    {
        $t = preg_replace('~</(p|li|h[1-6]|blockquote|pre|ul|ol)>|<br\s*/?>~i', "\n", $html) ?? $html;
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[ \t]+/u', ' ', $t) ?? $t;
        return trim(preg_replace("/\n\s*\n+/", "\n\n", preg_replace('/ *\n */', "\n", $t) ?? $t) ?? $t);
    }

    /** Nilai tersimpan yang mungkin teks biasa (data lama) -> HTML. Sudah berupa blok HTML dibiarkan. */
    public static function ensureHtml(?string $v): string
    {
        $v = trim((string) $v);
        return $v === '' ? '' : (preg_match('~<(p|ul|ol|h[2-4]|blockquote|pre|br)\b~i', $v) ? $v : self::fromPlain($v));
    }

    public static function clean(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__root');
        if (!$root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        self::walk($root);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out);
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }
            if (!($child instanceof DOMElement)) {
                continue; // teks aman (di-serialize ter-escape oleh saveHTML)
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);
                continue;
            }
            self::walk($child);
            if (!in_array($tag, self::ALLOWED, true)) {
                // unwrap: pindahkan anak ke posisi elemen, lalu buang elemen
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';
            foreach (iterator_to_array($child->attributes) as $attr) {
                $child->removeAttributeNode($attr);
            }
            if ($tag === 'a') {
                if (preg_match('~^(https?://|mailto:)~i', $href) && !preg_match('/[\x00-\x20]/', $href)) {
                    $child->setAttribute('href', $href);
                    $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    $child->setAttribute('target', '_blank');
                }
            }
        }
    }
}
