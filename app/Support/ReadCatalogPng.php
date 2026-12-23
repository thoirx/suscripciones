<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ReadCatalogPng
{
    public function read(UploadedFile $file): string
    {
        $bytes = $file->get();
        if (! is_string($bytes)) {
            $this->invalid();
        }

        return $this->readBytes($bytes);
    }

    public function readBytes(string $bytes, bool $preserveColorProfile = false): string
    {
        if (strlen($bytes) > 262144 || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            $this->invalid();
        }
        $info = @getimagesizefromstring($bytes);
        if (! $info || $info[2] !== IMAGETYPE_PNG || min($info[0], $info[1]) < 16 || max($info[0], $info[1]) > 512) {
            $this->invalid();
        }

        $offset = 8;
        $payload = '';
        $image = substr($bytes, 0, 8);
        $scanline = 0;
        $end = false;
        $hasColorProfile = false;
        while ($offset + 12 <= strlen($bytes)) {
            $length = unpack('N', substr($bytes,$offset,4))[1];
            $block = substr($bytes,$offset+4,4);
            $next = $offset + 12 + $length;
            if ($next > strlen($bytes)) {
                $this->invalid();
            }
            $data = substr($bytes,$offset+8,$length);
            if (! hash_equals(hash('crc32b',$block.$data,true), substr($bytes,$next-4,4))) {
                $this->invalid();
            }

            if ($offset === 8) {
                if ($block !== 'IHDR' || $length !== 13 || ord($data[8]) !== 8 || ! in_array(ord($data[9]),[2,6],true)
                    || substr($data,10) !== "\0\0\0") {
                    $this->invalid();
                }
                $scanline = $info[0] * (ord($data[9]) === 6 ? 4 : 3) + 1;
            } elseif ($block === 'IDAT') {
                $payload .= $data;
            } elseif ($block === 'IEND') {
                $end = $length === 0 && $next === strlen($bytes);
                $image .= substr($bytes, $offset, $next - $offset);
                break;
            } elseif (! in_array($block,['sRGB','gAMA','cHRM','pHYs','tRNS','iCCP'],true)) {
                $this->invalid();
            }
            if ($block === 'iCCP' && $preserveColorProfile) {
                if ($hasColorProfile || $payload !== '') {
                    $this->invalid();
                }
                $this->validateColorProfile($data);
                $hasColorProfile = true;
            }
            if ($block !== 'iCCP' || $preserveColorProfile) {
                $image .= substr($bytes, $offset, $next - $offset);
            }
            $offset = $next;
        }

        if (! $end || $payload === '' || $scanline === 0) {
            $this->invalid();
        }
        $limit = $scanline * $info[1];
        $pixels = @gzuncompress($payload, $limit);
        if ($pixels === false || strlen($pixels) !== $limit) {
            $this->invalid();
        }
        for ($row = 0; $row < $limit; $row += $scanline) {
            if (ord($pixels[$row]) > 4) {
                $this->invalid();
            }
        }

        return $image;
    }

    private function validateColorProfile(string $data): void
    {
        $nameEnd = strpos($data, "\0");
        if ($nameEnd === false || $nameEnd < 1 || $nameEnd > 79 || strlen($data) <= $nameEnd + 2
            || $data[$nameEnd + 1] !== "\0") {
            $this->invalid();
        }

        $profile = @gzuncompress(substr($data, $nameEnd + 2), 65536);
        if ($profile === false || strlen($profile) < 132 || unpack('N', $profile)[1] !== strlen($profile)
            || substr($profile, 16, 4) !== 'RGB ' || substr($profile, 36, 4) !== 'acsp') {
            $this->invalid();
        }
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['logo'=>__('catalog.invalid_logo')]);
    }
}
