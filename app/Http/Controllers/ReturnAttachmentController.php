<?php

namespace App\Http\Controllers;

use App\Models\OutwardAttachment;
use App\Models\ReturnAttachment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Authorised delivery of private return attachments. Files are never web-accessible directly. */
class ReturnAttachmentController extends Controller
{
    public function show(ReturnAttachment $attachment): StreamedResponse
    {
        $user = Auth::user();

        abort_unless($user && $user->is_active, 403);
        Gate::forUser($user)->authorize('view', $attachment->attachable);

        $disk = Storage::disk(OutwardAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        $safeName = preg_replace('/[^\w.\-() ]/u', '_', $attachment->original_name) ?: 'attachment';

        return $disk->response($attachment->path, $safeName, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
