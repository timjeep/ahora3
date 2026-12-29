<?php

namespace App\Http\Controllers;

use App\Support\BrandAsset;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandingController extends Controller
{
    public function show(string $owner, string $id, string $file): StreamedResponse
    {
        $path = 'branding/'.$owner.'/'.$id.'/'.$file;
        $assets = app(BrandAsset::class);
        if (! $assets->isManagedPath($path)) {
            abort(404);
        }

        $disk = Storage::disk($assets->disk());
        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
