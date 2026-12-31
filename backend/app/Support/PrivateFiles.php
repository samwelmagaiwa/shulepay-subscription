<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Uploads that describe people or money live on the private disk. Nginx serves /storage/ from the public disk to
 * anybody with the link, so these are reached only through a signed address that lasts an hour and opens only for
 * the signed-in person it was made for (PrivateFileController). Logos stay public: the login page shows them.
 */
class PrivateFiles
{
    public const FOLDERS = ['student-photos', 'supplier-bills', 'supplier-documents', 'assets'];

    public const DISK = 'local';

    private const LINK_MINUTES = 60;

    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::DISK);
    }

    /** The address of a file for the person asking; null for a visitor. */
    public static function url(?string $path): ?string
    {
        $user = auth()->user();
        if (! $user || ! $path || ! self::isAllowed($path)) {
            return null;
        }

        return URL::temporarySignedRoute('private-file', now()->addMinutes(self::LINK_MINUTES), array_filter([
            'path' => $path,
            'school' => Tenant::active() ? Tenant::school()?->id : null,
            'by' => $user->getAuthIdentifier(),
            // A school's own accounts live in its database, central accounts in the main one.
            'own' => $user->getConnectionName() === 'tenant' ? 1 : null,
        ]), absolute: false);
    }

    /** One of the private folders and one plain file name: nothing that could climb out. */
    public static function isAllowed(string $path): bool
    {
        return preg_match('#^('.implode('|', self::FOLDERS).')/[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}$#D', $path) === 1;
    }

    /** The disk that holds the file now (an older upload may not have moved yet), or null. */
    public static function diskFor(string $path): ?string
    {
        foreach ([self::DISK, 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    /** Remove a file wherever it is. */
    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Move earlier uploads off the public disk. Each file is removed there only once its copy is complete, so nothing
     * is lost if this stops half way, and running it again is harmless.
     *
     * @return list<string> files that could not be moved
     */
    public static function moveFromPublic(): array
    {
        $public = Storage::disk('public');
        $private = Storage::disk(self::DISK);
        $failed = [];

        foreach (self::FOLDERS as $folder) {
            foreach ($public->allFiles($folder) as $path) {
                if (! $private->exists($path) || $private->size($path) !== $public->size($path)) {
                    $stream = $public->readStream($path);
                    $private->writeStream($path, $stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                if ($private->exists($path) && $private->size($path) === $public->size($path)) {
                    $public->delete($path);
                } else {
                    $failed[] = $path;
                }
            }
        }

        return $failed;
    }
}
