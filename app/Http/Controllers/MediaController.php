<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\StoreMediaRequest;
use App\Models\Contractor;
use App\Models\Media;
use Illuminate\Http\JsonResponse;

class MediaController extends Controller
{
    use RequiresOrganization;

    public function store(StoreMediaRequest $request): JsonResponse
    {
        $roleable = $request->user()->currentRoleable;
        if (! $roleable instanceof Contractor) {
            abort(404);
        }

        $file = $request->file('file');
        $purpose = $request->validated('purpose') ?? Media::PURPOSE_PHOTO;
        $folder = $purpose === Media::PURPOSE_REPORT ? 'reports' : 'photos';
        $disk = (string) config($purpose === Media::PURPOSE_REPORT ? 'media.report_disk' : 'media.photo_disk');
        $path = $file->store($roleable->id.'/'.$folder, $disk);

        $media = Media::query()->create([
            'contractor_id' => $roleable->id,
            'disk' => $disk,
            'path' => $path,
            'mime' => $file->getMimeType(),
            'original_name' => $file->getClientOriginalName(),
            'purpose' => $purpose,
        ]);

        return response()->json([
            'id' => $media->id,
            'url' => $media->temporaryUrl(now()->addMinutes(max(1, (int) config('media.temporary_url_minutes')))),
            'name' => $media->original_name,
        ]);
    }
}
