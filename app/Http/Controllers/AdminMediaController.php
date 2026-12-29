<?php

namespace App\Http\Controllers;

use App\Models\Contractor;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AdminMediaController extends Controller
{
    public function mediaList(Request $request): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/media/List', [
            'contractors' => Contractor::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function mediaData(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $query = Media::query()->with('contractor:id,name');
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('original_name', 'like', '%'.$request->string('name').'%');
        }

        if (in_array($request->input('purpose'), [Media::PURPOSE_PHOTO, Media::PURPOSE_REPORT], true)) {
            $query->where('purpose', $request->input('purpose'));
        }

        $contractorId = $request->string('contractor')->toString();
        if (Str::isUuid($contractorId)) {
            $query->where('contractor_id', $contractorId);
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['original_name', 'purpose', 'mime', 'created_at'], true)
            ? $request->string('sortBy')->toString()
            : 'created_at';
        $request->merge([
            'sortBy' => $sortBy,
            'sortOrder' => $request->input('sortOrder') === 'asc' ? 'asc' : 'desc',
        ]);
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get()->map(fn (Media $media): array => [
                'id' => $media->id,
                'original_name' => $media->original_name,
                'mime' => $media->mime,
                'purpose' => $media->purpose,
                'disk' => $media->disk,
                'contractor' => $media->contractor?->name,
                'created_at' => $media->created_at?->toDateTimeString(),
            ])->all(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function mediaShow(Request $request, Media $media): Response
    {
        $this->ensureAdmin($request);

        return Inertia::render('admin/media/Show', [
            'media' => $media->details(),
        ]);
    }

    private function ensureAdmin(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(401);
        }
    }
}
