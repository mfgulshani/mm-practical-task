<?php

namespace App\Actions\Profile;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded file into a safe avatar.
 *
 * Why a "PHP file renamed to .jpg" can never run here:
 *  1. Validation (AvatarController) sniffs the real MIME type from the file's bytes
 *     (finfo), not from the client's extension or Content-Type header, so a plain
 *     PHP script is rejected with 422 before reaching this class.
 *  2. A *polyglot* (a real JPEG with PHP appended, or hidden in EXIF/comments) passes
 *     sniffing, so we never keep the uploaded bytes. GD decodes the pixels and we
 *     encode a brand new JPEG from them. Anything that is not pixel data (trailing
 *     bytes, metadata, comments, embedded scripts) is dropped.
 *  3. The stored name is random and the extension is always ".jpg", chosen by us.
 *     The client's filename is never used for anything.
 *  4. The file goes to a private disk outside public/, so the web server has no URL
 *     that maps to it, let alone one that is handed to the PHP interpreter.
 *  5. It is served by a controller with a fixed Content-Type and nosniff, so a browser
 *     can't be tricked into treating it as HTML/JS either.
 */
class StoreAvatar
{
    public const MAX_SOURCE_DIMENSION = 4000;   // guards against decompression bombs

    public const OUTPUT_SIZE = 256;             // square avatar, px

    private const ALLOWED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __invoke(User $user, UploadedFile $file): string
    {
        $jpeg = $this->reencode($file->getRealPath());

        $path = Str::random(40).'.jpg';
        Storage::disk('avatars')->put($path, $jpeg);

        $previous = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();

        if ($previous !== null && $previous !== $path) {
            Storage::disk('avatars')->delete($previous);
        }

        return $path;
    }

    /**
     * Decode with GD and return freshly encoded JPEG bytes containing only pixel data.
     */
    public function reencode(string $sourcePath): string
    {
        $info = @getimagesize($sourcePath);

        if ($info === false || ! in_array($info[2], self::ALLOWED_TYPES, true)) {
            $this->reject('The file is not a valid JPEG, PNG or WebP image.');
        }

        [$width, $height] = $info;

        if ($width < 1 || $height < 1 || $width > self::MAX_SOURCE_DIMENSION || $height > self::MAX_SOURCE_DIMENSION) {
            $this->reject('The image dimensions are not allowed.');
        }

        $source = @imagecreatefromstring((string) file_get_contents($sourcePath));

        if ($source === false) {
            $this->reject('The image could not be decoded.');
        }

        // Centre-crop to a square, then scale down to OUTPUT_SIZE.
        $side = min($width, $height);
        $srcX = intdiv($width - $side, 2);
        $srcY = intdiv($height - $side, 2);
        $size = min(self::OUTPUT_SIZE, $side);

        $canvas = imagecreatetruecolor($size, $size);
        // Flatten transparency onto white (JPEG has no alpha channel).
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

        ob_start();
        imagejpeg($canvas, null, 85);
        $bytes = (string) ob_get_clean();

        return $bytes;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['avatar' => $message]);
    }
}
