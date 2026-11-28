<?php
/** QR de versión 5-L, modo byte y máscara 0 para una URI otpauth local. */
final class IzzyAuthenticatorQr {
    private const SIZE = 37;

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

    private static function payload(string $uri): string {
        if (strlen($uri) > 106) throw new InvalidArgumentException('URI demasiado larga.');
        $bits = '0100'.sprintf('%08b', strlen($uri));
        foreach (str_split($uri) as $byte) $bits .= sprintf('%08b', ord($byte));
        $bits .= '0000';
        while (strlen($bits) % 8) $bits .= '0';
        $data = array_map('bindec', str_split($bits, 8));
        for ($i = 0; count($data) < 108; $i++) $data[] = $i % 2 ? 17 : 236;

        $generator = [1];
        $root = 1;
        for ($i = 0; $i < 26; $i++) {
            $next = array_pad($generator, count($generator) + 1, 0);
            foreach ($generator as $position => $value) $next[$position + 1] ^= self::multiply($value, $root);
            $generator = $next;
            $root = self::multiply($root, 2);
        }
        $division = array_pad($data, 134, 0);
        foreach ($data as $position => $_) {
            $coefficient = $division[$position];
            foreach ($generator as $offset => $value) $division[$position + $offset] ^= self::multiply($value, $coefficient);
        }
        foreach (array_slice($division, 108) as $byte) $data[] = $byte;
        return implode('', array_map(static fn(int $byte): string => sprintf('%08b', $byte), $data));
    }

    public static function dataUrl(string $uri): string {
        $n = self::SIZE;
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
        for ($i=8; $i<$n-8; $i++) $grid[$i][6] = $grid[6][$i] = $i % 2 === 0;
        for ($dy=-2; $dy<=2; $dy++) for ($dx=-2; $dx<=2; $dx++) {
            $grid[30+$dy][30+$dx] = max(abs($dx),abs($dy)) !== 1;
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

        $bits = self::payload($uri);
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
        return 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 45 45" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h45v45H0z"/><path d="'.$path.'"/></svg>'
        );
    }
}
