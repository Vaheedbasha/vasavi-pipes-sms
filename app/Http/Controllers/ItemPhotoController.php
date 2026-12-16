<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\ItemPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Authorised delivery of Item photos. Files are never web-accessible directly. */
class ItemPhotoController extends Controller
{
    public function __invoke(Request $request, int $item): StreamedResponse
    {
        $record = Item::query()->visibleTo($request->user())->findOrFail($item);

        $disk = Storage::disk(ItemPhoto::DISK);
        abort_unless($record->photo_path && $disk->exists($record->photo_path), 404);

        return $disk->response($record->photo_path, null, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
