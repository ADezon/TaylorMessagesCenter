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

        return Storage::disk($attachment->disk)->download($attachment->path, headers: [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
