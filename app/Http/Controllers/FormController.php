<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\SaveFormRequest;
use App\Models\Form;
use App\Support\FormDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FormController extends Controller
{
    use RequiresOrganization;

    public function formList(Request $request): Response
    {
        $request->user()->checkPermission('form.view');
        $this->contractor();

        return Inertia::render('form/List');
    }

    public function formData(Request $request): JsonResponse
    {
        $request->user()->checkPermission('form.view');

        $query = $this->contractor()->forms()->select(['id', 'name', 'status', 'updated_at']);
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $query->where('name', 'like', '%'.$request->string('name').'%');
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['name', 'status', 'updated_at'], true)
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

    public function formCreate(Request $request): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');

        $form = $this->contractor()->forms()->create([
            'name' => 'Untitled form',
            'status' => Form::STATUS_DRAFT,
            'definition' => FormDefinition::blank(),
        ]);

        return redirect()->route('form.edit', $form);
    }

    public function formEdit(Request $request, Form $form): Response
    {
        $request->user()->checkPermission('form.view');
        $this->assertOwns($form);

        return Inertia::render('form/Edit', [
            'form' => $form->only(['id', 'name', 'status', 'definition', 'published_version_id', 'updated_at']),
            'kinds' => FormDefinition::KINDS,
            'types' => FormDefinition::TYPES,
            'canEdit' => $request->user()->hasPermission('form.edit'),
            'versions' => $form->editorVersions(),
            'publishedBlockIds' => $form->publishedBlockIds(),
            'answeredBlockIds' => $form->answeredBlockIds(),
        ]);
    }

    public function formUpdate(SaveFormRequest $request, Form $form): RedirectResponse
    {
        $this->assertOwns($form);
        $definition = FormDefinition::normalize($request->validated('definition'));
        $published = $form->publishedVersion?->definition;

        $form->fill([
            'name' => $request->validated('name'),
            'definition' => $definition,
            'status' => $published == $definition ? Form::STATUS_PUBLISHED : Form::STATUS_DRAFT,
        ]);
        $form->save();

        return redirect()->route('form.edit', $form)->with('success', 'Form saved.');
    }

    public function formPublish(SaveFormRequest $request, Form $form): RedirectResponse
    {
        $this->assertOwns($form);
        $form->name = $request->validated('name');
        $form->definition = FormDefinition::normalize($request->validated('definition'));
        $form->publish();

        return redirect()->route('form.edit', $form)->with('success', 'Form published.');
    }

    public function formUnpublish(SaveFormRequest $request, Form $form): RedirectResponse
    {
        $this->assertOwns($form);
        $form->fill([
            'name' => $request->validated('name'),
            'definition' => FormDefinition::normalize($request->validated('definition')),
        ]);
        $form->unpublish();

        return redirect()->route('form.edit', $form)->with('success', 'Form unpublished.');
    }

    public function formDuplicate(Request $request, Form $form): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');
        $this->assertOwns($form);

        $copy = $this->contractor()->forms()->create([
            'name' => $form->name.' copy',
            'status' => Form::STATUS_DRAFT,
            'definition' => FormDefinition::duplicate($form->definition ?? FormDefinition::blank()),
        ]);

        return redirect()->route('form.edit', $copy)->with('success', 'Form duplicated.');
    }

    public function formDelete(Request $request, Form $form): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');
        $this->assertOwns($form);
        $form->delete();

        return redirect()->route('form.list')->with('success', 'Form deleted.');
    }

    private function assertOwns(Form $form): void
    {
        if ($form->contractor_id !== $this->contractor()->id) {
            abort(404);
        }
    }
}
