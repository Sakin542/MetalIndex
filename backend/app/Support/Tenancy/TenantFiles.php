<?php

namespace App\Support\Tenancy;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every file of an organization is below organizations/{id}/ on the private disk, and
 * this class only touches files below the current organization. Check access to the
 * record that the file belongs to before you send it.
 */
final class TenantFiles
{
    private const DISK = 'local';

    /** @param  string  $folder  Kind of file, e.g. "attachments" */
    public static function store(UploadedFile $file, string $folder): string
    {
        // store() makes up a random name and takes the extension from the content.
        $path = $file->store(self::root().$folder, self::DISK)
            ?: throw new ApiException('The file could not be saved. Please try again.', 500);
        TenantCache::forget('storage');

        return $path;
    }

    /** A file the application writes itself, e.g. the content of a report. */
    public static function put(string $content, string $folder, string $extension): string
    {
        $path = self::root().$folder.'/'.Str::random(40).'.'.$extension;
        Storage::disk(self::DISK)->put($path, $content) ?: throw new ApiException('The file could not be saved. Please try again.', 500);
        TenantCache::forget('storage');

        return $path;
    }

    /** NULL when there is no such file in this organization. */
    public static function read(?string $path): ?string
    {
        return self::owns($path) ? Storage::disk(self::DISK)->get($path) : null;
    }

    /** Of a file that is read piece by piece because it is large. */
    public static function path(string $path): string
    {
        self::owns($path) && Storage::disk(self::DISK)->exists($path) || throw new ApiException('The file does not exist any more. Upload it again.', 404);

        return Storage::disk(self::DISK)->path($path);
    }

    public static function delete(?string $path): void
    {
        if (self::owns($path)) {
            Storage::disk(self::DISK)->delete($path);
            TenantCache::forget('storage');
        }
    }

    /** Always as a download: the browser never opens an uploaded file as a page of the app. */
    public static function download(string $path, string $name): StreamedResponse
    {
        abort_unless(self::owns($path) && Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->download($path, str_replace(['/', '\\'], '-', $name), ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Shown in the page. Only for pictures the application drew itself, see Support\Sites\PhotoFile. */
    public static function picture(string $path): StreamedResponse
    {
        abort_unless(self::owns($path) && Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response($path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Measured, not added up from records, so nothing is forgotten. */
    public static function usedBytes(): int
    {
        return TenantCache::remember('storage', 600, function () {
            $disk = Storage::disk(self::DISK);

            return array_sum(array_map($disk->size(...), $disk->allFiles(rtrim(self::root(), '/'))));
        });
    }

    private static function root(): string
    {
        return 'organizations/'.TenantContext::current()->requireId(self::class).'/';
    }

    private static function owns(?string $path): bool
    {
        return $path !== null && preg_match('#^'.preg_quote(self::root(), '#').'[a-z][a-z-]*/[A-Za-z0-9]+(\.[a-z0-9]+)?$#D', $path) === 1;
    }
}
