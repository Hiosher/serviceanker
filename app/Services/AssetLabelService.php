<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ConfigurationItem;
use InvalidArgumentException;

/**
 * Service zur rein lokalen, DSGVO-konformen Generierung von QR-Codes,
 * Barcodes und druckfertigen Asset-Labels im SVG-Vektorformat.
 *
 * Verwendet keinerlei externe Cloud-APIs (z.B. Google Charts) zwecks Datenschutz,
 * Revisionssicherheit und voller Offline-Fähigkeit in Intranets.
 */
class AssetLabelService
{
    private const GF256_PRIMITIVE = 0x11d;

    /** @var array<int, int> */
    private static array $exp = [];
    /** @var array<int, int> */
    private static array $log = [];

    // Version definitions: [total_codewords, ec_codewords_per_block, num_blocks_g1, data_per_block_g1, num_blocks_g2, data_per_block_g2]
    private const VERSION_TABLE_M = [
        1  => [26, 10, 1, 16, 0, 0],
        2  => [44, 16, 1, 28, 0, 0],
        3  => [70, 26, 1, 44, 0, 0],
        4  => [100, 18, 2, 32, 0, 0],
        5  => [134, 24, 2, 43, 0, 0],
        6  => [172, 16, 4, 27, 0, 0],
        7  => [196, 18, 4, 31, 0, 0],
        8  => [242, 22, 2, 38, 2, 39],
        9  => [292, 22, 3, 36, 2, 37],
        10 => [346, 26, 4, 43, 1, 44],
    ];

    private const ALIGNMENT_COORDS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    // Code 128 bar patterns: indices 0 to 106. Each pattern is a sequence of 6 bar/space widths.
    private const CODE128_PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', // 0-9
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132', // 10-19
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', // 20-29
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313', // 30-39
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331', // 40-49
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111', // 50-59
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', // 60-69
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111', // 70-79
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', // 80-89
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141', // 90-99
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112' // 100-106 (106 is Stop)
    ];

    /**
     * Erzeugt die Ziel-URL für den mobilen Scan eines Configuration Items.
     */
    public function getScanUrl(ConfigurationItem $ci, string $baseUrl = ''): string
    {
        $identifier = $ci->assetTag !== null && trim($ci->assetTag) !== ''
            ? trim($ci->assetTag)
            : $ci->ciNumber;

        $baseUrl = rtrim($baseUrl, '/');
        return "{$baseUrl}/cmdb/scan/" . rawurlencode($identifier);
    }

    /**
     * Rendert einen nativen, standardkonformen QR-Code als SVG.
     */
    public function generateQrCodeSvg(string $data, int $moduleSize = 4, int $margin = 2): string
    {
        self::initGf();
        $matrix = self::encodeQrMatrix($data);
        $numModules = count($matrix);
        $totalWidth = ($numModules + (2 * $margin)) * $moduleSize;

        $path = '';
        for ($r = 0; $r < $numModules; $r++) {
            for ($c = 0; $c < $numModules; $c++) {
                if ($matrix[$r][$c]) {
                    $x = ($c + $margin) * $moduleSize;
                    $y = ($r + $margin) * $moduleSize;
                    $path .= "M{$x},{$y}h{$moduleSize}v{$moduleSize}h-{$moduleSize}z ";
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalWidth . ' ' . $totalWidth . '" width="' . $totalWidth . '" height="' . $totalWidth . '" shape-rendering="crispEdges">' .
            '<rect width="100%" height="100%" fill="#ffffff"/>' .
            '<path d="' . trim($path) . '" fill="#000000"/>' .
            '</svg>';
    }

    /**
     * Rendert einen linearen 1D-Barcode (Code 128B) als SVG.
     */
    public function generateBarcodeSvg(string $data, int $height = 40, int $barWidth = 2): string
    {
        $text = trim($data);
        if ($text === '') {
            $text = 'UNKNOWN';
        }

        // Code 128B: Start B = 104
        $values = [104];
        $checksum = 104;

        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $code = ord($text[$i]);
            // Supported ASCII 32..127 -> symbol value = code - 32
            $val = ($code >= 32 && $code <= 126) ? ($code - 32) : 0;
            $values[] = $val;
            $checksum += $val * ($i + 1);
        }

        $checkVal = $checksum % 103;
        $values[] = $checkVal;
        $values[] = 106; // Stop code

        // Assemble bar widths
        $patterns = '';
        foreach ($values as $val) {
            $patterns .= self::CODE128_PATTERNS[$val];
        }

        $totalModules = 0;
        for ($i = 0; $i < strlen($patterns); $i++) {
            $totalModules += (int) $patterns[$i];
        }

        $quietZone = 10 * $barWidth;
        $svgWidth = ($totalModules * $barWidth) + (2 * $quietZone);

        $rects = '';
        $x = $quietZone;
        $isBar = true;
        for ($i = 0; $i < strlen($patterns); $i++) {
            $w = ((int) $patterns[$i]) * $barWidth;
            if ($isBar) {
                $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '" fill="#000000"/>';
            }
            $x += $w;
            $isBar = !$isBar;
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' ' . $height . '" width="' . $svgWidth . '" height="' . $height . '">' .
            '<rect width="100%" height="100%" fill="#ffffff"/>' .
            $rects .
            '</svg>';
    }

    /**
     * Generiert ein druckfertiges, kombiniertes Asset-Etikett im SVG-Format.
     * Enthält CI-Name, CI-Nummer, Asset-Tag, QR-Code und optionalen Barcode.
     */
    public function generateAssetLabelSvg(ConfigurationItem $ci, string $baseUrl = ''): string
    {
        $scanUrl = $this->getScanUrl($ci, $baseUrl);
        $qrSvg = $this->generateQrCodeSvg($scanUrl, moduleSize: 3, margin: 1);

        // QR Code SVG inner path & dynamische viewBox extrahieren (verhindert Abschneiden bei URLs > 44 Zeichen, F-092)
        preg_match('/<svg[^>]*>(.*?)<\/svg>/is', $qrSvg, $matches);
        $qrInner = $matches[1] ?? '';
        preg_match('/viewBox="([^"]+)"/i', $qrSvg, $qrVbMatches);
        $qrViewBox = $qrVbMatches[1] ?? '0 0 96 96';

        // Barcode Wert: bevorzugt barcode_data, sonst asset_tag, sonst ci_number
        $barcodeVal = $ci->barcodeData ?: ($ci->assetTag ?: $ci->ciNumber);
        $barcodeSvg = $this->generateBarcodeSvg($barcodeVal, height: 26, barWidth: 1);
        preg_match('/<svg[^>]*>(.*?)<\/svg>/is', $barcodeSvg, $bcMatches);
        $bcInner = $bcMatches[1] ?? '';
        preg_match('/viewBox="([^"]+)"/i', $barcodeSvg, $bcVbMatches);
        $bcViewBox = $bcVbMatches[1] ?? '0 0 336 26';

        $labelWidth = 360;
        $labelHeight = 170;
        $typeX = $labelWidth - 12;
        $trimmedName = function_exists('mb_strimwidth')
            ? mb_strimwidth($ci->name, 0, 24, '...', 'UTF-8')
            : (string) preg_replace('/^(.{21}).{4,}$/su', '$1...', $ci->name);
        $ciName = htmlspecialchars($trimmedName, ENT_QUOTES, 'UTF-8');
        $ciNum = htmlspecialchars($ci->ciNumber, ENT_QUOTES, 'UTF-8');
        $assetTag = htmlspecialchars($ci->assetTag ?? 'KEIN TAG', ENT_QUOTES, 'UTF-8');
        $ciType = htmlspecialchars($ci->type->label(), ENT_QUOTES, 'UTF-8');
        $location = htmlspecialchars($ci->location ?? '—', ENT_QUOTES, 'UTF-8');

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {$labelWidth} {$labelHeight}" width="{$labelWidth}" height="{$labelHeight}" style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
    <!-- Hintergrund & Rahmen -->
    <rect x="0" y="0" width="{$labelWidth}" height="{$labelHeight}" rx="8" fill="#ffffff" stroke="#cbd5e1" stroke-width="2"/>
    <rect x="0" y="0" width="{$labelWidth}" height="28" rx="8" fill="#1e293b"/>
    <rect x="0" y="16" width="{$labelWidth}" height="12" fill="#1e293b"/>

    <!-- Header / Brand -->
    <text x="12" y="19" fill="#ffffff" font-size="12" font-weight="700" letter-spacing="0.5">SERVICEANKER ITAM</text>
    <text x="{$typeX}" y="19" text-anchor="end" fill="#94a3b8" font-size="10" font-weight="600">{$ciType}</text>

    <!-- QR Code Container (Links) -->
    <g transform="translate(12, 38)">
        <rect x="-2" y="-2" width="100" height="100" fill="#f8fafc" stroke="#e2e8f0" stroke-width="1" rx="4"/>
        <svg x="0" y="0" width="96" height="96" viewBox="{$qrViewBox}" preserveAspectRatio="xMidYMid meet">
            {$qrInner}
        </svg>
    </g>

    <!-- CI Stammdaten (Rechts) -->
    <text x="122" y="52" fill="#0f172a" font-size="14" font-weight="700">{$ciName}</text>
    
    <text x="122" y="70" fill="#64748b" font-size="10" font-weight="600">CI-NUMMER</text>
    <text x="122" y="85" fill="#0284c7" font-size="12" font-family="monospace" font-weight="700">{$ciNum}</text>

    <text x="122" y="103" fill="#64748b" font-size="10" font-weight="600">ASSET-TAG</text>
    <text x="122" y="118" fill="#0f172a" font-size="13" font-family="monospace" font-weight="700">{$assetTag}</text>

    <text x="122" y="134" fill="#64748b" font-size="9">Standort: {$location}</text>

    <!-- Barcode Footer (Zentriert) -->
    <g transform="translate(12, 138)">
        <svg x="0" y="0" width="336" height="26" viewBox="{$bcViewBox}" preserveAspectRatio="xMidYMid meet">
            {$bcInner}
        </svg>
    </g>
</svg>
SVG;
    }

    // =========================================================================
    // Private Hilfsmethoden für QR-Code ISO/IEC 18004
    // =========================================================================

    private static function initGf(): void
    {
        if (!empty(self::$exp)) {
            return;
        }
        self::$exp = array_fill(0, 512, 0);
        self::$log = array_fill(0, 256, 0);

        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$exp[$i] = $x;
            self::$log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= self::GF256_PRIMITIVE;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$exp[$i] = self::$exp[$i - 255];
        }
    }

    private static function gfMul(int $x, int $y): int
    {
        if ($x === 0 || $y === 0) {
            return 0;
        }
        return self::$exp[self::$log[$x] + self::$log[$y]];
    }

    /**
     * @return array<int, int>
     */
    private static function rsGeneratorPoly(int $ecLen): array
    {
        $poly = [1];
        for ($i = 0; $i < $ecLen; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j] ^= self::gfMul($poly[$j], self::$exp[$i]);
                $next[$j + 1] ^= $poly[$j];
            }
            $poly = $next;
        }
        return array_reverse($poly);
    }

    /**
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private static function rsEncode(array $data, int $ecLen): array
    {
        $gen = self::rsGeneratorPoly($ecLen);
        $remainder = array_fill(0, $ecLen, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ $remainder[0];
            array_shift($remainder);
            $remainder[] = 0;
            for ($i = 0; $i < $ecLen; $i++) {
                $remainder[$i] ^= self::gfMul($gen[$i + 1], $factor);
            }
        }

        return $remainder;
    }

    /**
     * @return array<int, array<int, bool>>
     */
    private static function encodeQrMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $dataLen = count($bytes);

        $version = 0;
        foreach (self::VERSION_TABLE_M as $v => $spec) {
            $capacity = ($spec[2] * $spec[3]) + ($spec[4] * $spec[5]);
            $charBits = $v >= 10 ? 16 : 8;
            $maxDataBytes = (int) (($capacity * 8 - 4 - $charBits) / 8);
            if ($dataLen <= $maxDataBytes) {
                $version = $v;
                break;
            }
        }

        if ($version === 0) {
            throw new InvalidArgumentException("Text überschreitet die maximale QR-Code-Kapazität (Länge: {$dataLen} Bytes).");
        }

        $spec = self::VERSION_TABLE_M[$version];
        $totalCodewords = $spec[0];
        $ecCodewordsPerBlock = $spec[1];
        $numG1 = $spec[2];
        $dataG1 = $spec[3];
        $numG2 = $spec[4];
        $dataG2 = $spec[5];
        $totalDataCodewords = ($numG1 * $dataG1) + ($numG2 * $dataG2);

        $bits = '0100'; // Byte mode
        $charBits = $version >= 10 ? 16 : 8;
        $bits .= str_pad(decbin($dataLen), $charBits, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }

        $bitsNeeded = $totalDataCodewords * 8;
        $terminatorLen = min(4, $bitsNeeded - strlen($bits));
        if ($terminatorLen > 0) {
            $bits .= str_repeat('0', $terminatorLen);
        }
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $padBytes = ['11101100', '00010001'];
        $padIdx = 0;
        while (strlen($bits) < $bitsNeeded) {
            $bits .= $padBytes[$padIdx % 2];
            $padIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = bindec(substr($bits, $i, 8));
        }

        $blocksData = [];
        $blocksEc = [];
        $offset = 0;
        for ($b = 0; $b < $numG1; $b++) {
            $block = array_slice($dataCodewords, $offset, $dataG1);
            $blocksData[] = $block;
            $blocksEc[] = self::rsEncode($block, $ecCodewordsPerBlock);
            $offset += $dataG1;
        }
        for ($b = 0; $b < $numG2; $b++) {
            $block = array_slice($dataCodewords, $offset, $dataG2);
            $blocksData[] = $block;
            $blocksEc[] = self::rsEncode($block, $ecCodewordsPerBlock);
            $offset += $dataG2;
        }

        $interleaved = [];
        $maxDataLen = max($dataG1, $dataG2);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($blocksData as $block) {
                if ($i < count($block)) {
                    $interleaved[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecCodewordsPerBlock; $i++) {
            foreach ($blocksEc as $block) {
                $interleaved[] = $block[$i];
            }
        }

        $size = 4 * $version + 17;
        $matrix = array_fill(0, $size, array_fill(0, $size, null));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFinder($matrix, $isFunction, 0, 0, $size);
        self::placeFinder($matrix, $isFunction, $size - 7, 0, $size);
        self::placeFinder($matrix, $isFunction, 0, $size - 7, $size);

        $coords = self::ALIGNMENT_COORDS[$version];
        foreach ($coords as $r) {
            foreach ($coords as $c) {
                if (($r === 6 && $c === 6) ||
                    ($r === 6 && $c === $size - 7) ||
                    ($r === $size - 7 && $c === 6)) {
                    continue;
                }
                self::placeAlignment($matrix, $isFunction, $r, $c);
            }
        }

        for ($i = 8; $i < $size - 8; $i++) {
            if ($matrix[6][$i] === null) {
                $matrix[6][$i] = ($i % 2 === 0);
                $isFunction[6][$i] = true;
            }
            if ($matrix[$i][6] === null) {
                $matrix[$i][6] = ($i % 2 === 0);
                $isFunction[$i][6] = true;
            }
        }

        $matrix[4 * $version + 9][8] = true;
        $isFunction[4 * $version + 9][8] = true;

        for ($i = 0; $i <= 8; $i++) {
            $isFunction[8][$i] = true;
            $isFunction[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunction[8][$size - 1 - $i] = true;
            $isFunction[$size - 1 - $i][8] = true;
        }

        if ($version >= 7) {
            self::placeVersionInfo($matrix, $isFunction, $version, $size);
        }

        $allBits = '';
        foreach ($interleaved as $byte) {
            $allBits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        $bitIdx = 0;
        $totalBits = strlen($allBits);
        $col = $size - 1;
        $upwards = true;

        while ($col > 0) {
            if ($col === 6) {
                $col--;
            }

            $rows = $upwards ? range($size - 1, 0, -1) : range(0, $size - 1);
            foreach ($rows as $r) {
                foreach ([$col, $col - 1] as $c) {
                    if (!$isFunction[$r][$c]) {
                        $bit = ($bitIdx < $totalBits) ? ($allBits[$bitIdx] === '1') : false;
                        $matrix[$r][$c] = $bit;
                        $bitIdx++;
                    }
                }
            }

            $upwards = !$upwards;
            $col -= 2;
        }

        $lowestPenalty = PHP_INT_MAX;
        $bestMatrix = [];

        for ($mask = 0; $mask < 8; $mask++) {
            $testMatrix = $matrix;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$isFunction[$r][$c]) {
                        if (self::maskCondition($mask, $r, $c)) {
                            $testMatrix[$r][$c] = !$testMatrix[$r][$c];
                        }
                    }
                }
            }
            self::applyFormatInfo($testMatrix, $mask, $size);
            $penalty = self::calculatePenalty($testMatrix, $size);
            if ($penalty < $lowestPenalty) {
                $lowestPenalty = $penalty;
                $bestMatrix = $testMatrix;
            }
        }

        return $bestMatrix;
    }

    private static function maskCondition(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => ($r + $c) % 2 === 0,
            1 => $r % 2 === 0,
            2 => $c % 3 === 0,
            3 => ($r + $c) % 3 === 0,
            4 => ((int) ($r / 2) + (int) ($c / 3)) % 2 === 0,
            5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
            6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
            7 => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
            default => false,
        };
    }

    private static function placeFinder(array &$matrix, array &$isFunc, int $r0, int $c0, int $size): void
    {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $row = $r0 + $r;
                $col = $c0 + $c;
                if ($row < 0 || $row >= $size || $col < 0 || $col >= $size) {
                    continue;
                }
                $isFunc[$row][$col] = true;
                if ($r === -1 || $r === 7 || $c === -1 || $c === 7) {
                    $matrix[$row][$col] = false;
                } elseif ($r === 0 || $r === 6 || $c === 0 || $c === 6) {
                    $matrix[$row][$col] = true;
                } elseif ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4) {
                    $matrix[$row][$col] = true;
                } else {
                    $matrix[$row][$col] = false;
                }
            }
        }
    }

    private static function placeAlignment(array &$matrix, array &$isFunc, int $centerR, int $centerC): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $row = $centerR + $r;
                $col = $centerC + $c;
                $isFunc[$row][$col] = true;
                if (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0)) {
                    $matrix[$row][$col] = true;
                } else {
                    $matrix[$row][$col] = false;
                }
            }
        }
    }

    private const VERSION_INFO_TABLE = [
        7  => 0x07C94,
        8  => 0x085BC,
        9  => 0x09A99,
        10 => 0x0A4D3,
    ];

    private static function placeVersionInfo(array &$matrix, array &$isFunc, int $version, int $size): void
    {
        if (!isset(self::VERSION_INFO_TABLE[$version])) {
            return;
        }
        $val = self::VERSION_INFO_TABLE[$version];
        for ($i = 0; $i < 18; $i++) {
            $bit = (($val >> $i) & 1) === 1;
            // Bottom-left block: 6 columns x 3 rows above finder pattern
            $blRow = ($size - 11) + ($i % 3);
            $blCol = (int) ($i / 3);
            $matrix[$blRow][$blCol] = $bit;
            $isFunc[$blRow][$blCol] = true;

            // Top-right block: 3 columns x 6 rows left of finder pattern
            $trRow = (int) ($i / 3);
            $trCol = ($size - 11) + ($i % 3);
            $matrix[$trRow][$trCol] = $bit;
            $isFunc[$trRow][$trCol] = true;
        }
    }

    private static function applyFormatInfo(array &$matrix, int $mask, int $size): void
    {
        $data = $mask & 0x07; // Level M (00) + mask (3 bits)
        $g = 0x537;
        $val = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if ($val & (1 << ($i + 10))) {
                $val ^= ($g << $i);
            }
        }
        $formatBits = (($data << 10) | ($val & 0x3ff)) ^ 0x5412;

        // Copy 1 (Around top-left finder pattern: Bit 14 at (8,0) down to Bit 0 at (0,8))
        $copy1Coords = [
            0  => [0, 8],
            1  => [1, 8],
            2  => [2, 8],
            3  => [3, 8],
            4  => [4, 8],
            5  => [5, 8],
            6  => [7, 8],
            7  => [8, 8],
            8  => [8, 7],
            9  => [8, 5],
            10 => [8, 4],
            11 => [8, 3],
            12 => [8, 2],
            13 => [8, 1],
            14 => [8, 0],
        ];

        foreach ($copy1Coords as $i => [$r, $c]) {
            $matrix[$r][$c] = (($formatBits >> $i) & 1) === 1;
        }

        // Copy 2: Bottom-left (Bits 0..6 running upward from row size-1 to size-7 at column 8)
        for ($i = 0; $i <= 6; $i++) {
            $matrix[$size - 1 - $i][8] = (($formatBits >> $i) & 1) === 1;
        }

        // Copy 2: Top-right (Bits 7..14 running left-to-right from col size-8 to size-1 at row 8)
        for ($i = 7; $i <= 14; $i++) {
            $matrix[8][$size - 15 + $i] = (($formatBits >> $i) & 1) === 1;
        }
    }

    private static function calculatePenalty(array $matrix, int $size): int
    {
        $penalty = 0;

        for ($r = 0; $r < $size; $r++) {
            $count = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($matrix[$r][$c] === $matrix[$r][$c - 1]) {
                    $count++;
                } else {
                    if ($count >= 5) {
                        $penalty += 3 + ($count - 5);
                    }
                    $count = 1;
                }
            }
            if ($count >= 5) {
                $penalty += 3 + ($count - 5);
            }
        }

        for ($c = 0; $c < $size; $c++) {
            $count = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($matrix[$r][$c] === $matrix[$r - 1][$c]) {
                    $count++;
                } else {
                    if ($count >= 5) {
                        $penalty += 3 + ($count - 5);
                    }
                    $count = 1;
                }
            }
            if ($count >= 5) {
                $penalty += 3 + ($count - 5);
            }
        }

        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $color = $matrix[$r][$c];
                if ($matrix[$r + 1][$c] === $color &&
                    $matrix[$r][$c + 1] === $color &&
                    $matrix[$r + 1][$c + 1] === $color) {
                    $penalty += 3;
                }
            }
        }

        $darkCount = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($matrix[$r][$c]) {
                    $darkCount++;
                }
            }
        }
        $ratio = ($darkCount * 100) / ($size * $size);
        $prevMultipleOf5 = (int) ($ratio / 5) * 5;
        $nextMultipleOf5 = $prevMultipleOf5 + 5;
        $k1 = abs($prevMultipleOf5 - 50) / 5;
        $k2 = abs($nextMultipleOf5 - 50) / 5;
        $penalty += (int) (min($k1, $k2) * 10);

        return $penalty;
    }
}
