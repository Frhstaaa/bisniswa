<?php

namespace App\Services\Security;

use InvalidArgumentException;

/**
 * Pure-PHP ISO/IEC 18004 QR Code (Byte mode, ECC Level L, Versions 1-10) SVG renderer.
 * Ensures TOTP otpauth:// secrets are rendered locally without sending them to third-party APIs.
 */
class QrCodeSvgService
{
    /**
     * ECC Level L block layout per version (1..10):
     * [totalDataCodewords, ecPerBlock, group1Blocks, group1DataCw, group2Blocks, group2DataCw]
     *
     * @var array<int, array{0:int,1:int,2:int,3:int,4:int,5:int}>
     */
    private const VERSION_SPECS = [
        1 => [19, 7, 1, 19, 0, 0],
        2 => [34, 10, 1, 34, 0, 0],
        3 => [55, 15, 1, 55, 0, 0],
        4 => [80, 20, 1, 80, 0, 0],
        5 => [108, 26, 1, 108, 0, 0],
        6 => [136, 18, 2, 68, 0, 0],
        7 => [156, 20, 2, 78, 0, 0],
        8 => [194, 24, 2, 97, 0, 0],
        9 => [232, 30, 2, 116, 0, 0],
        10 => [274, 18, 2, 68, 2, 69],
    ];

    /**
     * Alignment pattern center coordinates per version (1..10).
     *
     * @var array<int, list<int>>
     */
    private const ALIGNMENT_POSITIONS = [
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

    /**
     * Render a self-contained SVG string encoding the given data string.
     */
    public function renderSvg(string $data, int $moduleSize = 6, int $margin = 4): string
    {
        $matrix = $this->encodeMatrix($data);
        $count = count($matrix);
        $dim = ($count + ($margin * 2)) * $moduleSize;

        $paths = [];
        for ($r = 0; $r < $count; $r++) {
            for ($c = 0; $c < $count; $c++) {
                if ($matrix[$r][$c]) {
                    $x = ($c + $margin) * $moduleSize;
                    $y = ($r + $margin) * $moduleSize;
                    $paths[] = "M{$x},{$y}h{$moduleSize}v{$moduleSize}h-{$moduleSize}z";
                }
            }
        }

        $d = implode('', $paths);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$dim} {$dim}\" width=\"{$dim}\" height=\"{$dim}\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"QR Code 2FA\"><rect width=\"100%\" height=\"100%\" fill=\"#ffffff\"/><path d=\"{$d}\" fill=\"#0f172a\"/></svg>";
    }

    /**
     * Encode data into a square boolean matrix representing dark modules.
     *
     * @return list<list<bool>>
     */
    public function encodeMatrix(string $data): array
    {
        $bytes = array_values(unpack('C*', $data) ?: []);
        $length = count($bytes);
        $version = $this->selectVersion($length);
        $spec = self::VERSION_SPECS[$version];

        $dataCodewords = $this->buildDataCodewords($bytes, $version, $spec[0]);
        $finalCodewords = $this->buildInterleavedCodewords($dataCodewords, $spec);
        $bits = $this->bytesToBits($finalCodewords);

        $size = 17 + ($version * 4);
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $this->drawFunctionPatterns($modules, $isFunction, $version, $size);
        $this->placeDataBits($modules, $isFunction, $bits, $size);

        // Apply mask 0 ((r + c) % 2 == 0) — fully valid per ISO/IEC 18004
        $maskId = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if (! $isFunction[$r][$c] && (($r + $c) % 2 === 0)) {
                    $modules[$r][$c] = ! $modules[$r][$c];
                }
            }
        }

        $this->drawFormatBits($modules, $size, $maskId);
        if ($version >= 7) {
            $this->drawVersionBits($modules, $size, $version);
        }

        return $modules;
    }

    private function selectVersion(int $byteLength): int
    {
        foreach (self::VERSION_SPECS as $version => $spec) {
            $countBits = $version <= 9 ? 8 : 16;
            $capacityBits = $spec[0] * 8;
            $requiredBits = 4 + $countBits + ($byteLength * 8);
            if ($requiredBits <= $capacityBits) {
                return $version;
            }
        }

        throw new InvalidArgumentException('Data too long for QR Code versions 1-10.');
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function buildDataCodewords(array $bytes, int $version, int $dataCapacity): array
    {
        $bits = [];
        // Mode indicator: Byte (0100)
        $this->appendBits($bits, 0b0100, 4);
        // Character count indicator
        $countBits = $version <= 9 ? 8 : 16;
        $this->appendBits($bits, count($bytes), $countBits);
        // Data bytes
        foreach ($bytes as $b) {
            $this->appendBits($bits, $b, 8);
        }
        // Terminator (up to 4 zero bits)
        $capacityBits = $dataCapacity * 8;
        $terminator = min(4, $capacityBits - count($bits));
        $this->appendBits($bits, 0, $terminator);
        // Pad to byte boundary
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($codewords) < $dataCapacity) {
            $codewords[] = $padBytes[$padIndex % 2];
            $padIndex++;
        }

        return $codewords;
    }

    /**
     * @param  list<int>  $dataCodewords
     * @param  array{0:int,1:int,2:int,3:int,4:int,5:int}  $spec
     * @return list<int>
     */
    private function buildInterleavedCodewords(array $dataCodewords, array $spec): array
    {
        [, $ecPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw] = $spec;
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;

        for ($i = 0; $i < $g1Blocks; $i++) {
            $block = array_slice($dataCodewords, $offset, $g1DataCw);
            $offset += $g1DataCw;
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->reedSolomonRemainder($block, $ecPerBlock);
        }

        for ($i = 0; $i < $g2Blocks; $i++) {
            $block = array_slice($dataCodewords, $offset, $g2DataCw);
            $offset += $g2DataCw;
            $dataBlocks[] = $block;
            $ecBlocks[] = $this->reedSolomonRemainder($block, $ecPerBlock);
        }

        $result = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $block) {
                $result[] = $block[$i];
            }
        }

        return $result;
    }

    /**
     * Compute Reed-Solomon EC bytes over GF(256) with primitive polynomial 0x11D.
     *
     * @param  list<int>  $data
     * @return list<int>
     */
    private function reedSolomonRemainder(array $data, int $degree): array
    {
        $divisor = array_fill(0, $degree, 0);
        $divisor[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $divisor[$j] = $this->gfMul($divisor[$j], $root);
                if ($j + 1 < $degree) {
                    $divisor[$j] ^= $divisor[$j + 1];
                }
            }
            $root = $this->gfMul($root, 0x02);
        }

        $result = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] ^= $this->gfMul($divisor[$j], $factor);
            }
        }

        return $result;
    }

    private function gfMul(int $a, int $b): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($b >> $i) & 1) * $a;
        }

        return $z & 0xFF;
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private function drawFunctionPatterns(array &$modules, array &$isFunction, int $version, int $size): void
    {
        // Timing patterns
        for ($i = 0; $i < $size; $i++) {
            $this->setFunctionModule($modules, $isFunction, 6, $i, $i % 2 === 0);
            $this->setFunctionModule($modules, $isFunction, $i, 6, $i % 2 === 0);
        }

        // Finder patterns
        $this->drawFinderPattern($modules, $isFunction, 3, 3, $size);
        $this->drawFinderPattern($modules, $isFunction, $size - 4, 3, $size);
        $this->drawFinderPattern($modules, $isFunction, 3, $size - 4, $size);

        // Alignment patterns
        $positions = self::ALIGNMENT_POSITIONS[$version];
        $numAlign = count($positions);
        for ($i = 0; $i < $numAlign; $i++) {
            for ($j = 0; $j < $numAlign; $j++) {
                if (
                    ($i === 0 && $j === 0) ||
                    ($i === 0 && $j === $numAlign - 1) ||
                    ($i === $numAlign - 1 && $j === 0)
                ) {
                    continue;
                }
                $this->drawAlignmentPattern($modules, $isFunction, $positions[$i], $positions[$j]);
            }
        }

        // Reserve format information areas
        for ($i = 0; $i <= 5; $i++) {
            $this->setFunctionModule($modules, $isFunction, 8, $i, false);
            $this->setFunctionModule($modules, $isFunction, $i, 8, false);
        }
        $this->setFunctionModule($modules, $isFunction, 8, 7, false);
        $this->setFunctionModule($modules, $isFunction, 8, 8, false);
        $this->setFunctionModule($modules, $isFunction, 7, 8, false);
        for ($i = 0; $i < 8; $i++) {
            $this->setFunctionModule($modules, $isFunction, $size - 1 - $i, 8, false);
            $this->setFunctionModule($modules, $isFunction, 8, $size - 1 - $i, false);
        }
        // Dark module
        $this->setFunctionModule($modules, $isFunction, $size - 8, 8, true);

        // Reserve version info areas for versions 7+
        if ($version >= 7) {
            for ($i = 0; $i < 18; $i++) {
                $a = $size - 11 + ($i % 3);
                $b = intdiv($i, 3);
                $this->setFunctionModule($modules, $isFunction, $a, $b, false);
                $this->setFunctionModule($modules, $isFunction, $b, $a, false);
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private function drawFinderPattern(array &$modules, array &$isFunction, int $cx, int $cy, int $size): void
    {
        for ($dr = -4; $dr <= 4; $dr++) {
            for ($dc = -4; $dc <= 4; $dc++) {
                $r = $cx + $dr;
                $c = $cy + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }
                $dist = max(abs($dr), abs($dc));
                $this->setFunctionModule($modules, $isFunction, $r, $c, $dist !== 2 && $dist !== 4);
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private function drawAlignmentPattern(array &$modules, array &$isFunction, int $cx, int $cy): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $dist = max(abs($dr), abs($dc));
                $this->setFunctionModule($modules, $isFunction, $cx + $dr, $cy + $dc, $dist !== 1);
            }
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     */
    private function setFunctionModule(array &$modules, array &$isFunction, int $r, int $c, bool $dark): void
    {
        $modules[$r][$c] = $dark;
        $isFunction[$r][$c] = true;
    }

    /**
     * @param  list<list<bool>>  $modules
     * @param  list<list<bool>>  $isFunction
     * @param  list<int>  $bits
     */
    private function placeDataBits(array &$modules, array &$isFunction, array $bits, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($bits);

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $col = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $row = $upward ? ($size - 1 - $vert) : $vert;
                    if (! $isFunction[$row][$col] && $bitIdx < $totalBits) {
                        $modules[$row][$col] = $bits[$bitIdx] === 1;
                        $bitIdx++;
                    }
                }
            }
        }
    }

    /**
     * Draw format information bits for ECC Level L (format bits = 01) and given mask.
     *
     * @param  list<list<bool>>  $modules
     */
    private function drawFormatBits(array &$modules, int $size, int $maskId): void
    {
        $data = (1 << 3) | $maskId; // ECC L = 01
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // First copy (top-left): bits 14..9 across row 8 cols 0..5, bit 8 at (8,7), bit 7 at (8,8), bit 6 at (7,8), bits 5..0 up col 8
        for ($i = 0; $i <= 5; $i++) {
            $modules[8][$i] = (($bits >> (14 - $i)) & 1) === 1;
        }
        $modules[8][7] = (($bits >> 8) & 1) === 1;
        $modules[8][8] = (($bits >> 7) & 1) === 1;
        $modules[7][8] = (($bits >> 6) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = (($bits >> $i) & 1) === 1;
        }

        // Second copy (bottom-left col 8 upward: bits 14..8; top-right row 8 left-to-right: bits 7..0)
        for ($i = 0; $i < 7; $i++) {
            $modules[$size - 1 - $i][8] = (($bits >> (14 - $i)) & 1) === 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 8 + $i] = (($bits >> (7 - $i)) & 1) === 1;
        }
    }

    /**
     * @param  list<list<bool>>  $modules
     */
    private function drawVersionBits(array &$modules, int $size, int $version): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $bit = (($bits >> $i) & 1) === 1;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $modules[$a][$b] = $bit;
            $modules[$b][$a] = $bit;
        }
    }

    /**
     * @param  list<int>  $bits
     */
    private function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function bytesToBits(array $bytes): array
    {
        $bits = [];
        foreach ($bytes as $b) {
            $this->appendBits($bits, $b, 8);
        }

        return $bits;
    }
}
