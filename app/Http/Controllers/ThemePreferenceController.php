<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Remembers the signed-in user's light/dark choice on their account. */
class ThemePreferenceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['theme' => ['required', 'in:light,dark']]);

        // Not mass assignable and not an audited business change: a display preference only.
        $request->user()->forceFill(['theme' => $data['theme']])->saveQuietly();

        return response()->json(['theme' => $data['theme']]);
    }
}
