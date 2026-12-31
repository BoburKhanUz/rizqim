<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Ai\PhotoFile;
use App\Domain\Ai\PhotoRefused;
use App\Domain\Ai\Picture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** What the endpoints of an import of photos have in common: a photo in, a photo out, an answer nobody keeps. */
trait TakesPhotos
{
    /**
     * @throws ValidationException 422 on $field: the file is no picture we take
     */
    private static function picture(mixed $file, string $field): Picture
    {
        try {
            return PhotoFile::clean($file instanceof UploadedFile ? $file->getContent() : '');
        } catch (PhotoRefused $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    /**
     * The photos of `photos[]`.
     *
     * @return non-empty-list<Picture>
     *
     * @throws ValidationException
     */
    private static function pictures(Request $request, string $missing): array
    {
        $pictures = [];
        foreach (array_values((array) $request->file('photos')) as $i => $file) {
            $pictures[] = self::picture($file, "photos.{$i}");
        }

        return $pictures === [] ? throw ValidationException::withMessages(['photos' => $missing]) : $pictures;
    }

    /**
     * @return array<string, string>
     */
    private static function photoMessages(string $field, int $kilobytes): array
    {
        return [
            "{$field}.max" => 'Rasm ' . intdiv($kilobytes, 1024) . ' MB dan katta bo\'lmasin.',
            "{$field}.file" => 'Rasm yuklanmadi. Qayta urinib ko\'ring.',
            "{$field}.uploaded" => 'Rasm yuklanmadi. Qayta urinib ko\'ring.',
        ];
    }

    private static function photoResponse(Request $request, string $jpeg, string $path): Response
    {
        // A photo taken again has the same address: the browser asks anew, and gets 304 for the one it has
        $response = response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEtag(md5($path))->setCache(['private' => true, 'no_cache' => true]);
        $response->isNotModified($request);

        return $response;
    }

    private static function fresh(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
