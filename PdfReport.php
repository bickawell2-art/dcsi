<?php
/**
 * Générateur de documents PDF 1.4 autonome en PHP pur (sans dépendance externe).
 * Conçu pour les rapports institutionnels DCSI (A4 Portrait, polices Type1 WinAnsiEncoding,
 * gestion multi-pages automatique avec en-têtes de tableaux répétés et numérotation Page X / Y).
 */
class PdfReport
{
    /** Largeur A4 en points (210 mm) */
    private float $pageWidth = 595.28;
    /** Hauteur A4 en points (297 mm) */
    private float $pageHeight = 841.89;
    /** Marges en points */
    private float $marginLeft = 34.0;
    private float $marginRight = 34.0;
    private float $marginTop = 34.0;
    private float $marginBottom = 42.0;

    /** Position verticale courante (de haut en bas) */
    private float $y = 34.0;

    /** Flux de contenu par page (index 0 = page 1) */
    private array $pages = [];
    private int $currentPage = -1;

    private string $title = 'Rapport DCSI';
    private string $author = 'DCSI';
    private string $footerLeft = 'DCSI - Service Informatique';

    /** Largeurs AFM Helvetica (en 1/1000 em) indexées par code ASCII/WinAnsi */
    private static array $helveticaWidths = [
        32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556,
        64 => 1015, 65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556,
        96 => 333, 97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556,
        104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556, 111 => 556,
        112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556, 118 => 500, 119 => 722,
        120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260, 125 => 334, 126 => 584,
        128 => 556, 130 => 222, 131 => 556, 132 => 333, 133 => 1000, 134 => 556, 135 => 556,
        136 => 333, 137 => 1000, 138 => 667, 139 => 333, 140 => 1000, 142 => 611, 145 => 222,
        146 => 222, 147 => 333, 148 => 333, 149 => 350, 150 => 556, 151 => 1000, 152 => 333,
        153 => 1000, 154 => 500, 155 => 333, 156 => 944, 158 => 500, 159 => 667,
        160 => 278, 171 => 556, 176 => 400, 187 => 556,
        192 => 667, 193 => 667, 194 => 667, 195 => 667, 196 => 667, 197 => 667, 198 => 1000, 199 => 722,
        200 => 667, 201 => 667, 202 => 667, 203 => 667, 204 => 278, 205 => 278, 206 => 278, 207 => 278,
        209 => 722, 210 => 778, 211 => 778, 212 => 778, 213 => 778, 214 => 778, 217 => 722, 218 => 722,
        219 => 722, 220 => 722, 221 => 667,
        224 => 556, 225 => 556, 226 => 556, 227 => 556, 228 => 556, 229 => 556, 230 => 889, 231 => 500,
        232 => 556, 233 => 556, 234 => 556, 235 => 556, 236 => 278, 237 => 278, 238 => 278, 239 => 278,
        241 => 556, 242 => 556, 243 => 556, 244 => 556, 245 => 556, 246 => 556, 249 => 556, 250 => 556,
        251 => 556, 252 => 556, 253 => 500, 255 => 500,
    ];

    public function __construct(string $title = 'Rapport DCSI', string $author = 'DCSI', string $footerLeft = '')
    {
        $this->title  = $title;
        $this->author = $author;
        if ($footerLeft !== '') {
            $this->footerLeft = $footerLeft;
        }
        $this->addPage();
    }

    public function getContentWidth(): float
    {
        return $this->pageWidth - $this->marginLeft - $this->marginRight;
    }

    public function getMarginLeft(): float
    {
        return $this->marginLeft;
    }

    public function getY(): float
    {
        return $this->y;
    }

    public function setY(float $y): void
    {
        $this->y = $y;
    }

    public function addY(float $dy): void
    {
        $this->y += $dy;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y = $this->marginTop;
    }

    /**
     * Vérifie si la hauteur demandée tient sur la page courante, sinon passe à la page suivante.
     * Retourne true si un saut de page a eu lieu.
     */
    public function ensureSpace(float $heightNeeded): bool
    {
        $maxBottom = $this->pageHeight - $this->marginBottom;
        if ($this->y + $heightNeeded > $maxBottom) {
            $this->addPage();
            return true;
        }
        return false;
    }

    private function appendStream(string $cmd): void
    {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    private function toPdfY(float $topY): float
    {
        return $this->pageHeight - $topY;
    }

    /**
     * Convertit une chaîne UTF-8 en encodage Windows-1252 pour les polices PDF Type1.
     */
    private function toWinAnsi(string $text): string
    {
        // Remplacements préalables des caractères Unicode courants hors CP1252
        $replacements = [
            "\xC2\xA0" => ' ',
            '→' => '->',
            '←' => '<-',
            '≥' => '>=',
            '≤' => '<=',
            '•' => '-',
            '▪' => '-',
            '✓' => '[OK]',
            '✅' => '[OK]',
            '🔗' => '',
            '📋' => '',
            '📊' => '',
            '⚠' => '(!)',
            "\r\n" => "\n",
            "\r" => "\n",
        ];
        $text = strtr($text, $replacements);

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }
        if (function_exists('mb_convert_encoding')) {
            return @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        }

        return $this->fallbackUtf8ToCp1252($text);
    }

    private function fallbackUtf8ToCp1252(string $text): string
    {
        static $map = [
            '€' => "\x80", '‚' => "\x82", 'ƒ' => "\x83", '„' => "\x84", '…' => "\x85",
            '†' => "\x86", '‡' => "\x87", 'ˆ' => "\x88", '‰' => "\x89", 'Š' => "\x8A",
            '‹' => "\x8B", 'Œ' => "\x8C", 'Ž' => "\x8E", '‘' => "\x91", '’' => "\x92",
            '“' => "\x93", '”' => "\x94", '•' => "\x95", '–' => "\x96", '—' => "\x97",
            '˜' => "\x98", '™' => "\x99", 'š' => "\x9A", '›' => "\x9B", 'œ' => "\x9C",
            'ž' => "\x9E", 'Ÿ' => "\x9F",
        ];
        $text = strtr($text, $map);
        $out = '';
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($text[$i]);
            if ($c < 0x80) {
                $out .= $text[$i];
            } elseif (($c & 0xE0) === 0xC0 && $i + 1 < $len) {
                $c2 = ord($text[$i + 1]);
                $cp = (($c & 0x1F) << 6) | ($c2 & 0x3F);
                $out .= ($cp <= 255) ? chr($cp) : '?';
                $i++;
            } elseif (($c & 0xF0) === 0xE0 && $i + 2 < $len) {
                $i += 2;
                $out .= '?';
            } elseif (($c & 0xF8) === 0xF0 && $i + 3 < $len) {
                $i += 3;
                $out .= '?';
            }
        }
        return $out;
    }

    private function escapePdfString(string $winAnsi): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $winAnsi);
    }

    /**
     * Estime la largeur d'une chaîne UTF-8 dans une police et taille données.
     */
    public function measureTextWidth(string $text, float $fontSize, string $font = 'F1'): float
    {
        $win = $this->toWinAnsi($text);
        $len = strlen($win);
        $sum = 0;
        for ($i = 0; $i < $len; $i++) {
            $code = ord($win[$i]);
            $sum += self::$helveticaWidths[$code] ?? 556;
        }
        $factor = ($font === 'F2') ? 1.055 : 1.0;
        return ($sum / 1000.0) * $fontSize * $factor;
    }

    /**
     * Découpe une chaîne UTF-8 en plusieurs lignes pour tenir dans $maxWidth.
     */
    public function wrapText(string $text, float $maxWidth, float $fontSize, string $font = 'F1'): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', str_replace(["\r\n", "\r", "\n"], ' ', $text)));
        if ($text === '') {
            return [''];
        }
        if ($maxWidth <= 8) {
            return [$text];
        }

        $words = explode(' ', $text);
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = ($current === '') ? $word : ($current . ' ' . $word);
            if ($this->measureTextWidth($candidate, $fontSize, $font) <= $maxWidth) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
            }

            // Si un mot seul dépasse la largeur de colonne, découper caractère par caractère
            if ($this->measureTextWidth($word, $fontSize, $font) > $maxWidth) {
                $chunk = '';
                $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY);
                if (!is_array($chars)) {
                    $chars = str_split($word);
                }
                foreach ($chars as $ch) {
                    if ($this->measureTextWidth($chunk . $ch, $fontSize, $font) <= $maxWidth) {
                        $chunk .= $ch;
                    } else {
                        if ($chunk !== '') {
                            $lines[] = $chunk;
                        }
                        $chunk = $ch;
                    }
                }
                $current = $chunk;
            } else {
                $current = $word;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines ?: [''];
    }

    public function drawRect(float $x, float $y, float $w, float $h, ?array $fillRgb = null, ?array $strokeRgb = null, float $lineWidth = 0.6): void
    {
        $pdfY = $this->pageHeight - ($y + $h);
        $cmd = "q\n";
        if ($fillRgb !== null) {
            $cmd .= sprintf("%.3F %.3F %.3F rg\n", $fillRgb[0] / 255, $fillRgb[1] / 255, $fillRgb[2] / 255);
        }
        if ($strokeRgb !== null) {
            $cmd .= sprintf("%.2F w\n", $lineWidth);
            $cmd .= sprintf("%.3F %.3F %.3F RG\n", $strokeRgb[0] / 255, $strokeRgb[1] / 255, $strokeRgb[2] / 255);
        }
        $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
        $cmd .= sprintf("%.2F %.2F %.2F %.2F re %s\nQ", $x, $pdfY, $w, $h, $op);
        $this->appendStream($cmd);
    }

    public function drawLine(float $x1, float $y1, float $x2, float $y2, array $rgb = [213, 221, 216], float $lineWidth = 0.6): void
    {
        $cmd = sprintf(
            "q %.2F w %.3F %.3F %.3F RG %.2F %.2F m %.2F %.2F l S Q",
            $lineWidth,
            $rgb[0] / 255,
            $rgb[1] / 255,
            $rgb[2] / 255,
            $x1,
            $this->toPdfY($y1),
            $x2,
            $this->toPdfY($y2)
        );
        $this->appendStream($cmd);
    }

    public function drawText(
        float $x,
        float $y,
        string $text,
        float $fontSize = 9.5,
        string $font = 'F1',
        array $rgb = [27, 42, 36],
        string $align = 'L',
        float $boxWidth = 0.0
    ): void {
        if ($text === '') {
            return;
        }
        $drawX = $x;
        if ($boxWidth > 0 && ($align === 'R' || $align === 'C')) {
            $tw = $this->measureTextWidth($text, $fontSize, $font);
            if ($align === 'R') {
                $drawX = $x + max(0, $boxWidth - $tw);
            } else {
                $drawX = $x + max(0, ($boxWidth - $tw) / 2.0);
            }
        }
        $baselineY = $this->toPdfY($y + $fontSize * 0.80);
        $encoded = $this->escapePdfString($this->toWinAnsi($text));
        $cmd = sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET",
            $font,
            $fontSize,
            $rgb[0] / 255,
            $rgb[1] / 255,
            $rgb[2] / 255,
            $drawX,
            $baselineY,
            $encoded
        );
        $this->appendStream($cmd);
    }

    /**
     * Dessine l'en-tête institutionnel DCSI sur la première page.
     */
    public function drawReportHeader(string $titre, string $sousTitre, array $metaLines): void
    {
        $x = $this->marginLeft;
        $w = $this->getContentWidth();

        // Bandeau vert foncé DCSI
        $bannerH = 54.0;
        $this->drawRect($x, $this->y, $w, $bannerH, [8, 77, 50], null);
        // Filet jaune institutionnel en haut du bandeau
        $this->drawRect($x, $this->y, $w, 4.0, [242, 194, 0], null);

        $this->drawText($x + 14, $this->y + 12, $titre, 14.5, 'F2', [255, 255, 255]);
        $this->drawText($x + 14, $this->y + 32, $sousTitre, 9.0, 'F1', [227, 243, 234]);
        $this->y += $bannerH + 8;

        // Encadré des paramètres / filtres appliqués
        $lineH = 12.5;
        $boxH = 12.0 + count($metaLines) * $lineH;
        $this->drawRect($x, $this->y, $w, $boxH, [245, 247, 246], [213, 221, 216], 0.7);
        $this->drawRect($x, $this->y, 3.5, $boxH, [11, 107, 69], null);

        $curY = $this->y + 6;
        foreach ($metaLines as $line) {
            $this->drawText($x + 11, $curY, $line, 8.5, 'F1', [27, 42, 36]);
            $curY += $lineH;
        }
        $this->y += $boxH + 14;
    }

    /**
     * Titre de section avec filet vert et jaune.
     */
    public function drawSectionTitle(string $title, ?string $subtitle = null): void
    {
        $needed = $subtitle ? 36.0 : 24.0;
        $this->ensureSpace($needed + 40.0); // éviter un titre orphelin en bas de page

        $x = $this->marginLeft;
        $w = $this->getContentWidth();

        $this->drawRect($x, $this->y + 1, 28, 3.0, [242, 194, 0], null);
        $this->y += 6;
        $this->drawText($x, $this->y, $title, 11.5, 'F2', [8, 77, 50]);
        $this->y += 15;
        if ($subtitle !== null && $subtitle !== '') {
            $this->drawText($x, $this->y, $subtitle, 8.3, 'F3', [81, 96, 90]);
            $this->y += 12;
        }
        $this->drawLine($x, $this->y, $x + $w, $this->y, [11, 107, 69], 0.9);
        $this->y += 7;
    }

    /**
     * Dessine une rangée de cartes KPI (4 colonnes).
     */
    public function drawKpiCards(array $cards): void
    {
        $count = count($cards);
        if ($count === 0) {
            return;
        }
        $gap = 8.0;
        $totalW = $this->getContentWidth();
        $cardW = ($totalW - $gap * ($count - 1)) / $count;
        $cardH = 50.0;

        $this->ensureSpace($cardH + 10);

        foreach ($cards as $i => $c) {
            $cx = $this->marginLeft + $i * ($cardW + $gap);
            $cy = $this->y;
            $accent = $c['accent'] ?? [11, 107, 69];

            $this->drawRect($cx, $cy, $cardW, $cardH, [255, 255, 255], [213, 221, 216], 0.7);
            $this->drawRect($cx, $cy, 3.5, $cardH, $accent, null);

            $this->drawText($cx + 9, $cy + 7, (string)$c['label'], 7.3, 'F2', [81, 96, 90]);
            $this->drawText($cx + 9, $cy + 19, (string)$c['value'], 14.0, 'F2', [8, 77, 50]);
            if (!empty($c['sub'])) {
                $this->drawText($cx + 9, $cy + 36, (string)$c['sub'], 7.4, 'F1', [81, 96, 90]);
            }
        }
        $this->y += $cardH + 12;
    }

    /**
     * Dessine un encadré d'alerte ou de synthèse (ex: panne #1 vs moins fréquente).
     */
    public function drawHighlightBox(string $leftTitle, string $leftText, string $rightTitle, string $rightText): void
    {
        $gap = 10.0;
        $w = ($this->getContentWidth() - $gap) / 2.0;
        $h = 38.0;
        $this->ensureSpace($h + 8);

        $x1 = $this->marginLeft;
        $x2 = $x1 + $w + $gap;
        $y = $this->y;

        // Gauche : panne la plus fréquente
        $this->drawRect($x1, $y, $w, $h, [251, 233, 231], [179, 38, 30], 0.6);
        $this->drawText($x1 + 8, $y + 6, $leftTitle, 7.6, 'F2', [140, 29, 24]);
        $this->drawText($x1 + 8, $y + 19, $leftText, 9.2, 'F2', [27, 42, 36]);

        // Droite : panne la moins fréquente
        $this->drawRect($x2, $y, $w, $h, [230, 238, 248], [31, 78, 140], 0.6);
        $this->drawText($x2 + 8, $y + 6, $rightTitle, 7.6, 'F2', [31, 78, 140]);
        $this->drawText($x2 + 8, $y + 19, $rightText, 9.2, 'F2', [27, 42, 36]);

        $this->y += $h + 12;
    }

    /**
     * Dessine un tableau paginé automatiquement avec wrapping et barre de progression optionnelle.
     *
     * Colonnes : [['key' => '...', 'label' => '...', 'width' => float, 'align' => 'L|C|R', 'bold' => bool, 'bar_key' => '...']]
     */
    public function drawTable(array $columns, array $rows, array $options = []): void
    {
        $fontSize    = $options['font_size'] ?? 8.2;
        $headerSize  = $options['header_size'] ?? 7.8;
        $lineH       = $fontSize + 2.8;
        $padX        = 5.0;
        $padY        = 4.5;
        $headerH     = 20.0;
        $emptyMsg    = $options['empty_message'] ?? 'Aucune donnée disponible sur ce périmètre.';

        $tableW = 0.0;
        foreach ($columns as $col) {
            $tableW += $col['width'];
        }
        $startX = $this->marginLeft;

        if (empty($rows)) {
            $this->ensureSpace(26.0);
            $this->drawRect($startX, $this->y, $tableW, 22.0, [250, 251, 251], [213, 221, 216], 0.5);
            $this->drawText($startX + 8, $this->y + 7, $emptyMsg, 8.5, 'F3', [81, 96, 90]);
            $this->y += 28.0;
            return;
        }

        $drawHeader = function () use ($columns, $startX, $tableW, $headerH, $headerSize, $padX): void {
            $this->drawRect($startX, $this->y, $tableW, $headerH, [235, 244, 240], [213, 221, 216], 0.5);
            $this->drawLine($startX, $this->y + $headerH, $startX + $tableW, $this->y + $headerH, [11, 107, 69], 1.2);
            $cx = $startX;
            foreach ($columns as $col) {
                $align = $col['align'] ?? 'L';
                $innerW = max(4.0, $col['width'] - 2 * $padX);
                $this->drawText($cx + $padX, $this->y + 6, (string)$col['label'], $headerSize, 'F2', [8, 77, 50], $align, $innerW);
                $cx += $col['width'];
            }
            $this->y += $headerH;
        };

        $this->ensureSpace($headerH + 22.0);
        $drawHeader();

        foreach ($rows as $rowIndex => $row) {
            // Préparer les lignes wrappées pour chaque cellule
            $cellLines = [];
            $maxLines = 1;
            foreach ($columns as $cIdx => $col) {
                $val = (string)($row[$col['key']] ?? '');
                $font = !empty($col['bold']) ? 'F2' : 'F1';
                $innerW = max(6.0, $col['width'] - 2 * $padX);
                $lines = $this->wrapText($val, $innerW, $fontSize, $font);
                // S'il y a une barre de fréquence dans cette cellule, prévoir 1 ligne extra dessous
                if (!empty($col['bar_key'])) {
                    $cellLines[$cIdx] = ['lines' => $lines, 'bar' => (float)($row[$col['bar_key']] ?? 0.0)];
                    $neededLines = count($lines) + 1;
                } else {
                    $cellLines[$cIdx] = ['lines' => $lines, 'bar' => null];
                    $neededLines = count($lines);
                }
                if ($neededLines > $maxLines) {
                    $maxLines = $neededLines;
                }
            }

            $rowH = ($maxLines * $lineH) + (2 * $padY);
            if ($this->ensureSpace($rowH)) {
                $drawHeader();
            }

            $bg = ($rowIndex % 2 === 1) ? [248, 250, 249] : [255, 255, 255];
            $this->drawRect($startX, $this->y, $tableW, $rowH, $bg, null);
            $this->drawLine($startX, $this->y + $rowH, $startX + $tableW, $this->y + $rowH, [213, 221, 216], 0.4);

            $cx = $startX;
            foreach ($columns as $cIdx => $col) {
                $font   = !empty($col['bold']) ? 'F2' : 'F1';
                $color  = $col['color'] ?? [27, 42, 36];
                $align  = $col['align'] ?? 'L';
                $innerW = max(4.0, $col['width'] - 2 * $padX);
                $info   = $cellLines[$cIdx];

                $textY = $this->y + $padY;
                foreach ($info['lines'] as $lineText) {
                    $this->drawText($cx + $padX, $textY, $lineText, $fontSize, $font, $color, $align, $innerW);
                    $textY += $lineH;
                }

                if ($info['bar'] !== null) {
                    $pct = max(0.0, min(100.0, $info['bar']));
                    $barY = $textY + 1.0;
                    $barH = 5.0;
                    $this->drawRect($cx + $padX, $barY, $innerW, $barH, [229, 235, 232], null);
                    if ($pct > 0) {
                        $fillW = max(2.0, ($innerW * $pct) / 100.0);
                        $this->drawRect($cx + $padX, $barY, $fillW, $barH, [11, 107, 69], null);
                    }
                }

                $cx += $col['width'];
            }

            // Bordures latérales légères du tableau
            $this->drawLine($startX, $this->y, $startX, $this->y + $rowH, [213, 221, 216], 0.5);
            $this->drawLine($startX + $tableW, $this->y, $startX + $tableW, $this->y + $rowH, [213, 221, 216], 0.5);

            $this->y += $rowH;
        }

        $this->y += 12.0;
    }

    /**
     * Génère le binaire PDF complet (avec pied de page Page X / Y sur chaque page).
     */
    public function render(): string
    {
        $totalPages = count($this->pages);
        $footerY = $this->pageHeight - 24.0;
        $lineY = $this->pageHeight - 29.0;
        $xLeft = $this->marginLeft;
        $w = $this->getContentWidth();

        // Ajouter le pied de page à chaque page
        for ($i = 0; $i < $totalPages; $i++) {
            $this->currentPage = $i;
            $this->drawLine($xLeft, $lineY, $xLeft + $w, $lineY, [213, 221, 216], 0.5);
            $this->drawText($xLeft, $footerY, $this->footerLeft, 7.8, 'F1', [81, 96, 90], 'L', $w * 0.7);
            $pageStr = 'Page ' . ($i + 1) . ' / ' . $totalPages;
            $this->drawText($xLeft + $w * 0.7, $footerY, $pageStr, 7.8, 'F2', [81, 96, 90], 'R', $w * 0.3);
        }

        $objects = [];
        $addObj = static function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects); // 1-based object ID
        };

        // 1: Catalog, 2: Pages (placeholders)
        $catalogId = $addObj('');
        $pagesId   = $addObj('');

        // Polices Type1 standard avec WinAnsiEncoding pour support complet des accents français
        $font1Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $font2Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $font3Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>');

        $resources = "<< /Font << /F1 $font1Id 0 R /F2 $font2Id 0 R /F3 $font3Id 0 R >> >>";

        $pageIds = [];
        $useGz = function_exists('gzcompress');

        foreach ($this->pages as $stream) {
            if ($useGz) {
                $compressed = gzcompress($stream, 6);
                $contentId = $addObj(
                    "<< /Length " . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream"
                );
            } else {
                $contentId = $addObj(
                    "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream"
                );
            }

            $pageId = $addObj(
                sprintf(
                    "<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>",
                    $pagesId,
                    $this->pageWidth,
                    $this->pageHeight,
                    $resources,
                    $contentId
                )
            );
            $pageIds[] = $pageId;
        }

        $kidsStr = implode(' ', array_map(static fn(int $id): string => "$id 0 R", $pageIds));
        $objects[$pagesId - 1] = "<< /Type /Pages /Kids [$kidsStr] /Count " . count($pageIds) . " >>";
        $objects[$catalogId - 1] = "<< /Type /Catalog /Pages $pagesId 0 R >>";

        $infoTitle  = $this->escapePdfString($this->toWinAnsi($this->title));
        $infoAuthor = $this->escapePdfString($this->toWinAnsi($this->author));
        $infoDate   = 'D:' . date('YmdHis');
        $infoId     = $addObj(
            "<< /Title ($infoTitle) /Author ($infoAuthor) /Creator (DCSI PHP PdfReport) /CreationDate ($infoDate) >>"
        );

        // Assemblage final et table xref
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $idx => $body) {
            $objNum = $idx + 1;
            $offsets[$objNum] = strlen($pdf);
            $pdf .= "$objNum 0 obj\n$body\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size $count /Root $catalogId 0 R /Info $infoId 0 R >>\n";
        $pdf .= "startxref\n$xrefOffset\n%%EOF";

        return $pdf;
    }

    /**
     * Envoie les en-têtes HTTP de téléchargement PDF et le contenu binaire.
     */
    public function download(string $filename): void
    {
        $binary = $this->render();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');

        echo $binary;
        exit;
    }
}
