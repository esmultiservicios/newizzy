<?php
/** QR local en modo byte, nivel L y máscara 0. */
final class IzzyAuthenticatorQr {
    private static function multiply(int $a, int $b): int {
        $result = 0;
        while ($b) {
            if ($b & 1) $result ^= $a;
            $a <<= 1;
            if ($a & 256) $a ^= 285;
            $b >>= 1;
        }
        return $result;
    }

    private static function errorCorrection(array $data, int $symbols): array {
        $generator = [1];
        $root = 1;
        for ($i = 0; $i < $symbols; $i++) {
            $next = array_pad($generator, count($generator) + 1, 0);
            foreach ($generator as $position => $value) $next[$position + 1] ^= self::multiply($value, $root);
            $generator = $next;
            $root = self::multiply($root, 2);
        }
        $division = array_pad($data, count($data) + $symbols, 0);
        foreach ($data as $position => $_) {
            $coefficient = $division[$position];
            foreach ($generator as $offset => $value) $division[$position + $offset] ^= self::multiply($value, $coefficient);
        }
        return array_slice($division, count($data));
    }

    private static function payload(string $uri, bool $large): string {
        // ISO QR 5-L tiene un bloque. 10-L intercala dos bloques de 68 y dos de 69.
        $blocks = $large ? [68, 68, 69, 69] : [108];
        $symbols = $large ? 18 : 26;
        $capacity = array_sum($blocks);
        $bits = '0100'.sprintf($large ? '%016b' : '%08b', strlen($uri));
        foreach (str_split($uri) as $byte) $bits .= sprintf('%08b', ord($byte));
        $bits .= '0000';
        while (strlen($bits) % 8) $bits .= '0';
        $data = array_map('bindec', str_split($bits, 8));
        for ($index = 0; count($data) < $capacity; $index++) $data[] = $index % 2 ? 17 : 236;

        $encoded = $correction = [];
        $offset = 0;
        foreach ($blocks as $length) {
            $block = array_slice($data, $offset, $length);
            $encoded[] = $block;
            $correction[] = self::errorCorrection($block, $symbols);
            $offset += $length;
        }
        $interleaved = [];
        foreach ([$encoded, $correction] as $section) {
            for ($index = 0, $end = max(array_map('count', $section)); $index < $end; $index++) {
                foreach ($section as $block) if (isset($block[$index])) $interleaved[] = $block[$index];
            }
        }

        return implode('', array_map(static fn(int $byte): string => sprintf('%08b', $byte), $interleaved));
    }

    public static function dataUrl(string $uri): string {
        if (strlen($uri) > 271) throw new InvalidArgumentException('URI demasiado larga.');
        $large = strlen($uri) > 106;
        $n = $large ? 57 : 37;
        $grid = array_fill(0, $n, array_fill(0, $n, null));
        foreach ([[3,3], [$n-4,3], [3,$n-4]] as [$cx,$cy]) {
            for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx+$dx;
                $y = $cy+$dy;
                if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
                $distance = max(abs($dx),abs($dy));
                $grid[$y][$x] = $distance !== 2 && $distance !== 4;
            }
        }
        $centers = $large ? [6, 28, 50] : [6, 30];
        foreach ($centers as $cx) foreach ($centers as $cy) {
            if ($grid[$cy][$cx] !== null) continue;
            for ($dy=-2; $dy<=2; $dy++) for ($dx=-2; $dx<=2; $dx++) {
                $grid[$cy+$dy][$cx+$dx] = max(abs($dx),abs($dy)) !== 1;
            }
        }
        for ($i=8; $i<$n-8; $i++) {
            $grid[$i][6] ??= $i % 2 === 0;
            $grid[6][$i] ??= $i % 2 === 0;
        }
        if ($large) {
            $versionBits = 0x0a4d3; // BCH de la versión 10.
            for ($i=0; $i<18; $i++) {
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $grid[$a][$b] = $grid[$b][$a] = (bool)(($versionBits >> $i) & 1);
            }
        }
        $format = 0x77c4;
        for ($i=0; $i<15; $i++) {
            $dark = (bool)(($format >> $i) & 1);
            if ($i < 6) $grid[$i][8] = $dark;
            elseif ($i < 8) $grid[$i+1][8] = $dark;
            elseif ($i === 8) $grid[8][7] = $dark;
            else $grid[8][14-$i] = $dark;
            if ($i < 8) $grid[8][$n-1-$i] = $dark;
            else $grid[$n-15+$i][8] = $dark;
        }
        $grid[$n-8][8] = true;

        $bits = self::payload($uri, $large);
        $offset = 0;
        $up = true;
        for ($right=$n-1; $right>=1; $right-=2) {
            if ($right === 6) $right--;
            for ($i=0; $i<$n; $i++) {
                $y = $up ? $n-1-$i : $i;
                for ($x=$right; $x>=$right-1; $x--) {
                    if ($grid[$y][$x] !== null) continue;
                    $grid[$y][$x] = ((($bits[$offset++] ?? '0') === '1') !== (($x+$y)%2===0));
                }
            }
            $up = !$up;
        }
        $path = '';
        foreach ($grid as $y=>$row) foreach ($row as $x=>$dark) {
            if ($dark) $path .= 'M'.($x+4).' '.($y+4).'h1v1h-1z';
        }
        $size = $n + 8;
        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h'.$size.'v'.$size.'H0z"/><path d="'.$path.'"/></svg>'
        );
    }
}
