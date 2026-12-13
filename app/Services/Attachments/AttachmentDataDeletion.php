<?php

namespace App\Services\Attachments;

use App\Models\Attachment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToDeleteFile;
use RuntimeException;
use Throwable;

class AttachmentDataDeletion
{
    /**
     * @param  Collection<int, Attachment>  $attachments
     * @param  array<string, int>  $counts
     */
    public function erase(Collection $attachments, array &$counts): void
    {
        foreach ($attachments->unique(fn (Attachment $file): array => [$file->disk, $file->path]) as $file) {
            try {
                $outcome = $this->eraseFile($file);
                $counts[$outcome]++;
            } catch (Throwable $exception) {
                $counts['failed']++;

                throw $exception;
            }
        }
    }

    private function eraseFile(Attachment $file): string
    {
        if (! str_starts_with($file->path, 'whatsapp/media/') || str_contains($file->path, '..')
            || str_contains($file->path, '\\') || str_ends_with($file->path, '/')) {
            throw new RuntimeException('Unexpected media path.');
        }

        if (Attachment::query()->where('disk', $file->disk)->where('path', $file->path)->exists()) {
            return 'shared';
        }

        $disk = Storage::disk($file->disk);
        if (! $disk->exists($file->path)) {
            return 'missing';
        }

        try {
            if ($disk->delete($file->path)) {
                return 'deleted';
            }
        } catch (UnableToDeleteFile) {
            // Some storage policies allow overwriting a file but prohibit unlinking it.
        }

        if ($disk->put($file->path, '') && $disk->size($file->path) === 0) {
            return 'anonymized';
        }

        throw new RuntimeException('Could not erase media.');
    }
}
