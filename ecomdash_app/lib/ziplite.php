<?php
declare(strict_types=1);
/**
 * ZipLite – tiny pure-PHP zip reader/writer (stored + deflate) so xlsx import/export
 * works even when the ZipArchive extension is not installed. Requires only zlib.
 */
final class ZipLite
{
    /** @return array<string,string> name => contents */
    public static function read(string $data): array
    {
        $eocd = strrpos($data, "PK\x05\x06");
        if ($eocd === false) throw new RuntimeException('Not a zip file');
        $e = unpack('vdisk/vcdDisk/ventriesDisk/ventries/Vsize/Voffset/vcommentLen', substr($data, $eocd + 4, 18));
        $pos = $e['offset'];
        $out = [];
        for ($i = 0; $i < $e['entries']; $i++) {
            if (substr($data, $pos, 4) !== "PK\x01\x02") throw new RuntimeException('Bad central directory');
            $h = unpack('vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Vlocal', substr($data, $pos + 4, 42));
            $name = substr($data, $pos + 46, $h['nlen']);
            $pos += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
            $lh = unpack('vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen', substr($data, $h['local'] + 4, 26));
            $start = $h['local'] + 30 + $lh['nlen'] + $lh['elen'];
            $raw = substr($data, $start, $h['csize']);
            if ($h['method'] === 0) $out[$name] = $raw;
            elseif ($h['method'] === 8) {
                $d = @gzinflate($raw);
                if ($d === false) throw new RuntimeException("Cannot inflate $name");
                $out[$name] = $d;
            }
        }
        return $out;
    }

    /** @param array<string,string> $files */
    public static function write(array $files): string
    {
        $body = ''; $cd = ''; $n = 0;
        [$t, $d] = self::dosTime(time());
        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $comp = gzdeflate($content, 6);
            $method = 8;
            if ($comp === false || strlen($comp) >= strlen($content)) { $comp = $content; $method = 0; }
            $off = strlen($body);
            $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, $method, $t, $d, $crc, strlen($comp), strlen($content), strlen($name), 0) . $name . $comp;
            $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, $method, $t, $d, $crc, strlen($comp), strlen($content), strlen($name), 0, 0, 0, 0, 32, $off) . $name;
            $n++;
        }
        return $body . $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($cd), strlen($body), 0);
    }

    private static function dosTime(int $ts): array
    {
        $g = getdate($ts);
        return [($g['hours'] << 11) | ($g['minutes'] << 5) | intdiv($g['seconds'], 2), (($g['year'] - 1980) << 9) | ($g['mon'] << 5) | $g['mday']];
    }
}
