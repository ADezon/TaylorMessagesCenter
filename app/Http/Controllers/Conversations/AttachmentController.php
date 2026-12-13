<?php

namespace App\Http\Controllers\Conversations;

use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AttachmentController
{
    public function show(Attachment $attachment): Response
    {
        Gate::authorize('view', $attachment);

        if (! Storage::disk($attachment->disk)->exists($attachment->path)) {
            abort(404);
        }

        $filename = $attachment->message->isOutbound() ? $attachment->original_filename : null;

        return Storage::disk($attachment->disk)->download($attachment->path, $filename, headers: [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
