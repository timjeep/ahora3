<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\SaveReportFormatRequest;
use App\Models\ReportFormat;
use App\Support\ReportFormatDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportFormatController extends Controller
{
    use RequiresOrganization;

    public function formatList(Request $request): Response
    {
        $request->user()->checkPermission('form.view');
        $this->contractor();

        return Inertia::render('report-format/List');
    }

    public function formatData(Request $request): JsonResponse
    {
        $request->user()->checkPermission('form.view');

        $query = $this->contractor()->reportFormats()->select(['id', 'name', 'updated_at']);
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('name', 'like', '%'.$request->string('name').'%');
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['name', 'updated_at'], true)
            ? $request->input('sortBy')
            : 'name';
        $request->merge([
            'sortBy' => $sortBy,
            'sortOrder' => $request->input('sortOrder') === 'desc' ? 'desc' : 'asc',
        ]);
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function formatCreate(Request $request): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');

        $format = $this->contractor()->reportFormats()->create([
            'name' => 'Untitled format',
            'definition' => ReportFormatDefinition::blank(),
        ]);

        return redirect()->route('report-format.edit', $format);
    }

    public function formatEdit(Request $request, ReportFormat $format): Response
    {
        $request->user()->checkPermission('form.view');
        $this->assertOwns($format);

        return Inertia::render('report-format/Edit', [
            'format' => [
                'id' => $format->id,
                'name' => $format->name,
                'definition' => $format->chrome(),
            ],
            'canEdit' => $request->user()->hasPermission('form.edit'),
            'logos' => [
                'contractor' => $this->contractor()->logoUrl(),
                'client' => null,
            ],
        ]);
    }

    public function formatUpdate(SaveReportFormatRequest $request, ReportFormat $format): RedirectResponse
    {
        $this->assertOwns($format);
        $format->update([
            'name' => $request->validated('name'),
            'definition' => ReportFormatDefinition::normalize($request->validated('definition')),
        ]);

        return redirect()->route('report-format.edit', $format)->with('success', 'Report format saved.');
    }

    public function formatDelete(Request $request, ReportFormat $format): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');
        $this->assertOwns($format);
        $format->delete();

        return redirect()->route('report-format.list')->with('success', 'Report format deleted.');
    }

    private function assertOwns(ReportFormat $format): void
    {
        if ($format->contractor_id !== $this->contractor()->id) {
            abort(404);
        }
    }
}
