<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Services\ReportMediaLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportMediaController extends Controller
{
    public function original(Request $request, Media $media, ReportMediaLinks $links): RedirectResponse
    {
        $token = $request->query('r');
        abort_unless(is_string($token) && $links->authorizes($media, $token), 404);

        $minutes = max(1, (int) config('media.temporary_url_minutes'));
        $url = $media->temporaryUrl(now()->addMinutes($minutes), Media::SIZE_FULL);

        if ($media->disk === 's3') {
            return redirect()->away($url);
        }

        return redirect()->to($url);
    }

    public function file(Media $media, ?string $scale = null): StreamedResponse
    {
        $path = $media->originalPathForCurrent();
        $disk = Storage::disk($media->disk);
        if ($scale !== null) {
            $scaled = $media->sizePath($scale);
            abort_unless(is_string($scaled), 404);
            if ($disk->exists($scaled)) {
                $path = $scaled;
            }
        }

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $media->original_name, [
            'Content-Type' => $scale === null
                ? ($media->mime ?: 'application/octet-stream')
                : $this->mimeFor($path, $media->mime),
        ]);
    }

    private function mimeFor(string $path, ?string $fallback): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            default => $fallback ?: 'application/octet-stream',
        };
    }
}
