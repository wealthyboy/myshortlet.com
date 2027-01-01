<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class LetterAssets
{
    public static function bytes($path)
    {
        abort_unless(is_string($path) && preg_match('~^assets/[a-zA-Z0-9_-]+\.(png|jpg|jpeg|webp)$~', $path), 404);
        $disk = Storage::disk('avm_letters');
        abort_unless($disk->exists($path), 404);
        $bytes = $disk->get($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true), 404);
        return [$bytes, $mime];
    }

    public static function response($path)
    {
        [$bytes, $mime] = self::bytes($path);
        return response($bytes, 200, [
            'Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function data($path)
    {
        if (!$path) {
            return null;
        }
        [$bytes, $mime] = self::bytes($path);
        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }
}
