<?php

namespace App\Http\Controllers\Conversations;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AttachmentController
{
    public function show(Request $request, Attachment $attachment): Response
    {
        Gate::authorize('view', $attachment);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        $filename = $attachment->message->isOutbound() ? $attachment->original_filename : null;
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if ($request->boolean('preview') && $attachment->canPreview()
            && $disk->mimeType($attachment->path) === $attachment->mime_type) {
            $headers['Content-Type'] = $attachment->mime_type;

            return $disk->response($attachment->path, $filename, $headers);
        }

        return $disk->download($attachment->path, $filename, $headers);
    }
}
