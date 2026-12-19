<?php
declare(strict_types=1);

/**
 * Perakit CV PDF (A4) dari data portofolio terbaru. Port dari generator API Node (pdfkit): FPDF, font inti Helvetica.
 * Font inti hanya mendukung Latin-1/Windows-1252; karakter di luar itu menjadi "?".
 *
 * $d = ['name','headline','summary','email','socials'(list url),'work'[],'education'[],'skills'[{category,names[]}],'languages'[{name,level,cefr}],'certs'[]]
 */
final class CvPdf
{
    /** Kompresi stream PDF (dimatikan di tes agar teks bisa dicari). */
    public static bool $compress = true;

    private const L = [
        'id' => [
            'present' => 'Sekarang', 'summary' => 'Ringkasan', 'experience' => 'Pengalaman', 'education' => 'Pendidikan', 'skills' => 'Keahlian',
            'languages' => 'Bahasa', 'certifications' => 'Sertifikasi', 'score' => 'Skor',
            'months' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            'cat' => ['backend' => 'Backend', 'frontend' => 'Frontend', 'mobile' => 'Mobile', 'ai_ml' => 'AI / ML', 'devops' => 'DevOps', 'method' => 'Metode'],
        ],
        'en' => [
            'present' => 'Present', 'summary' => 'Summary', 'experience' => 'Experience', 'education' => 'Education', 'skills' => 'Skills',
            'languages' => 'Languages', 'certifications' => 'Certifications', 'score' => 'Score',
            'months' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'cat' => ['backend' => 'Backend', 'frontend' => 'Frontend', 'mobile' => 'Mobile', 'ai_ml' => 'AI / ML', 'devops' => 'DevOps', 'method' => 'Methods'],
        ],
    ];
    private const MARGIN = 50;
    private const INK = [17, 24, 39];
    private const MUTED = [75, 85, 99];
    private const RULE = [209, 213, 219];

    private FPDF $pdf;
    private float $w;
    private array $t;
    private string $lang;

    public static function render(array $d, string $lang): string
    {
        return (new self())->build($d, $lang);
    }

    public static function monthYear(?string $iso, string $lang): string
    {
        return preg_match('/^(\d{4})-(\d{2})/', (string) $iso, $m) ? (self::L[$lang]['months'][(int) $m[2] - 1] ?? '') . ' ' . $m[1] : '';
    }

    /** Nama berkas unduhan: CV-Nama-Orang-ID.pdf */
    public static function filename(string $name, string $lang): string
    {
        $s = class_exists('Normalizer') ? (string) Normalizer::normalize($name, Normalizer::FORM_KD) : $name;
        $s = (string) preg_replace('/[^\w\s-]/', '', (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $s));
        $s = (string) preg_replace('/\s+/', '-', trim($s));
        return 'CV-' . ($s === '' ? 'CV' : $s) . '-' . strtoupper($lang) . '.pdf';
    }

    private function range(?string $start, ?string $end): string
    {
        return implode(' - ', array_filter([self::monthYear($start, $this->lang), $end ? self::monthYear($end, $this->lang) : $this->t['present']]));
    }

    private static function host(string $u): string
    {
        $p = parse_url($u);
        if (!is_array($p) || empty($p['host'])) {
            return $u;
        }
        return preg_replace('/^www\./', '', $p['host']) . rtrim((string) ($p['path'] ?? ''), '/');
    }

    private function enc(?string $s): string
    {
        return mb_convert_encoding((string) $s, 'Windows-1252', 'UTF-8');
    }

    private function color(array $rgb): void
    {
        $this->pdf->SetTextColor(...$rgb);
    }

    private function section(string $title): void
    {
        $p = $this->pdf;
        if ($p->GetY() > $p->GetPageHeight() - 130) {
            $p->AddPage();
        }
        $p->Ln(11);
        $p->SetFont('Helvetica', 'B', 11);
        $this->color(self::INK);
        $p->SetX(self::MARGIN);
        $p->Cell($this->w, 13, $this->enc(strtoupper($title)), 0, 1);
        $y = $p->GetY() + 2;
        $p->SetDrawColor(...self::RULE);
        $p->SetLineWidth(0.7);
        $p->Line(self::MARGIN, $y, self::MARGIN + $this->w, $y);
        $p->SetY($y + 6);
    }

    /** Judul kiri + keterangan kanan (mis. rentang tanggal) pada satu baris. */
    private function row(string $left, string $right, bool $bold = true): void
    {
        $p = $this->pdf;
        if ($p->GetY() > $p->GetPageHeight() - 90) {
            $p->AddPage();
        }
        $y = $p->GetY();
        $p->SetFont('Helvetica', $bold ? 'B' : '', 10.5);
        $this->color(self::INK);
        $rw = $right !== '' ? $p->GetStringWidth($this->enc($right)) + 12 + 9.5 : 0;
        $p->SetXY(self::MARGIN, $y);
        $p->MultiCell($this->w - $rw, 13.5, $this->enc($left));
        $after = $p->GetY();
        if ($right !== '') {
            $p->SetFont('Helvetica', '', 9.5);
            $this->color(self::MUTED);
            $p->SetXY(self::MARGIN, $y + 1);
            $p->Cell($this->w, 12, $this->enc($right), 0, 0, 'R');
        }
        $p->SetXY(self::MARGIN, $after);
    }

    private function para(?string $text, array $color = self::MUTED, float $size = 10): void
    {
        if ($text === null || $text === '') {
            return;
        }
        $p = $this->pdf;
        $p->SetFont('Helvetica', '', $size);
        $this->color($color);
        $p->SetX(self::MARGIN);
        $p->MultiCell($this->w, $size * 1.35, $this->enc($text));
    }

    private function build(array $d, string $lang): string
    {
        $this->lang = $lang;
        $this->t = self::L[$lang];
        $p = $this->pdf = new FPDF('P', 'pt', 'A4');
        $p->SetCompression(self::$compress);
        $p->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $p->SetAutoPageBreak(true, self::MARGIN);
        $p->SetTitle($this->enc('CV ' . $d['name']), false);
        $p->SetAuthor($this->enc($d['name']), false);
        $p->AddPage();
        $this->w = $p->GetPageWidth() - 2 * self::MARGIN;

        $p->SetFont('Helvetica', 'B', 22);
        $this->color(self::INK);
        $p->MultiCell($this->w, 27, $this->enc($d['name'] ?: 'CV'));
        if (!empty($d['headline'])) {
            $p->SetFont('Helvetica', '', 12);
            $this->color(self::MUTED);
            $p->MultiCell($this->w, 15, $this->enc($d['headline']));
        }
        $contact = implode('   |   ', array_filter([$d['email'] ?? null, ...array_map([self::class, 'host'], $d['socials'] ?? [])]));
        if ($contact !== '') {
            $p->Ln(4);
            $p->SetFont('Helvetica', '', 9.5);
            $this->color(self::MUTED);
            $p->MultiCell($this->w, 12, $this->enc($contact));
        }

        if (!empty($d['summary'])) {
            $this->section($this->t['summary']);
            $this->para($d['summary'], self::INK);
        }
        if ($d['work']) {
            $this->section($this->t['experience']);
            foreach ($d['work'] as $e) {
                $this->row((string) $e['organization'], $this->range($e['start_date'], $e['is_current'] ? null : $e['end_date']));
                if (!empty($e['location'])) { $this->para($e['location'], self::MUTED, 9.5); }
                foreach ($e['positions'] as $pos) {
                    if (!empty($pos['title'])) { $this->para($pos['title'] . '  (' . $this->range($pos['start_date'], $pos['end_date']) . ')', self::INK, 10); }
                }
                $this->para($e['summary']);
                foreach ($e['highlights'] as $h) { $this->para('-  ' . $h, self::MUTED, 9.5); }
                if ($e['technologies']) { $this->para(implode(', ', array_column($e['technologies'], 'name')), self::MUTED, 9); }
                $p->Ln(8);
            }
        }
        if ($d['education']) {
            $this->section($this->t['education']);
            foreach ($d['education'] as $e) {
                $this->row((string) $e['organization'], $this->range($e['start_date'], $e['is_current'] ? null : $e['end_date']));
                $this->para($e['degree_or_major'], self::INK);
                $this->para($e['summary']);
                $p->Ln(6);
            }
        }
        if ($d['skills']) {
            $this->section($this->t['skills']);
            foreach ($d['skills'] as $g) {
                $label = $this->enc(($this->t['cat'][$g['category']] ?? $g['label'] ?? $g['category']) . ': ');
                $p->SetX(self::MARGIN);
                $p->SetFont('Helvetica', 'B', 10);
                $this->color(self::INK);
                $p->Write(13.5, $label);
                $p->SetFont('Helvetica', '', 10);
                $this->color(self::MUTED);
                $p->Write(13.5, $this->enc(implode(', ', $g['names'])));
                $p->Ln(13.5);
            }
        }
        if ($d['languages']) {
            $this->section($this->t['languages']);
            $this->para(implode('   |   ', array_map(static fn ($l) => $l['name'] . ($l['cefr'] ? " ({$l['cefr']})" : ($l['level'] ? " ({$l['level']})" : '')), $d['languages'])), self::INK);
        }
        if ($d['certs']) {
            $this->section($this->t['certifications']);
            foreach ($d['certs'] as $c) {
                $extra = implode(' - ', array_filter([$c['issuer'], $c['score'] !== null ? $this->t['score'] . ' ' . $c['score'] . ($c['score_max'] ? '/' . $c['score_max'] : '') : null]));
                $this->row((string) $c['name'], self::monthYear($c['issued_at'], $lang), false);
                if ($extra !== '') { $this->para($extra, self::MUTED, 9.5); }
            }
        }
        return $p->Output('S');
    }
}
