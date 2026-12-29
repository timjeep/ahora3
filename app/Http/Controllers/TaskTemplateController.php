<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RequiresOrganization;
use App\Http\Requests\SaveTaskBuilderRequest;
use App\Http\Requests\SaveTaskTemplateRequest;
use App\Models\Form;
use App\Models\TaskTemplate;
use App\Support\FormDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaskTemplateController extends Controller
{
    use RequiresOrganization;

    public function taskList(Request $request): Response
    {
        $request->user()->checkPermission('form.view');
        $this->contractor();

        return Inertia::render('task/List', [
            'statuses' => [
                Form::STATUS_DRAFT => 'Draft',
                Form::STATUS_PUBLISHED => 'Published',
            ],
            'taskTypes' => TaskTemplate::TYPES,
        ]);
    }

    public function taskData(Request $request): JsonResponse
    {
        $request->user()->checkPermission('form.view');

        $query = $this->contractor()->taskTemplates()->with('form:id,name,status');
        $total = (clone $query)->count();

        if ($request->filled('name')) {
            $search = '%'.$request->string('name').'%';
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', $search)
                    ->orWhereHas('form', fn ($form) => $form->where('name', 'like', $search));
            });
        }

        $status = $request->string('status')->toString();
        if (in_array($status, [Form::STATUS_DRAFT, Form::STATUS_PUBLISHED], true)) {
            $query->whereHas('form', fn ($form) => $form->where('status', $status));
        }

        $taskType = $request->string('task_type')->toString();
        if (array_key_exists($taskType, TaskTemplate::TYPES)) {
            $query->where('task_type', $taskType);
        }

        $filtered = (clone $query)->count();
        $sortBy = in_array($request->input('sortBy'), ['name', 'updated_at'], true)
            ? $request->input('sortBy')
            : 'name';
        $request->merge([
            'sortBy' => 'task_templates.'.$sortBy,
            'sortOrder' => $request->input('sortOrder') === 'desc' ? 'desc' : 'asc',
        ]);
        $this->orderBy($query, $request);

        return response()->json([
            'data' => $query->get(),
            'pagination' => $this->paginate($query, $request, $total, $filtered),
        ]);
    }

    public function taskStart(Request $request): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');
        $request->merge([
            'name' => trim((string) $request->input('name')),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'task_type' => ['required', Rule::in(array_keys(TaskTemplate::TYPES))],
        ], [
            'name.required' => 'Enter a task name.',
            'task_type.required' => 'Select a task type.',
        ]);
        $definition = FormDefinition::blank();

        $form = $this->contractor()->forms()->create([
            'name' => $data['name'],
            'status' => Form::STATUS_DRAFT,
            'definition' => $definition,
        ]);

        $task = $this->contractor()->taskTemplates()->create([
            'name' => $data['name'],
            'task_type' => $data['task_type'],
            'form_id' => $form->id,
            'section_kinds' => FormDefinition::kinds($definition),
        ]);

        return redirect()->route('task.edit', $task);
    }

    public function taskNew(Request $request): Response
    {
        $request->user()->checkPermission('form.edit');

        return Inertia::render('form/Edit', [
            'form' => [
                'id' => null,
                'name' => '',
                'status' => Form::STATUS_DRAFT,
                'definition' => FormDefinition::blank(),
                'published_version_id' => null,
                'updated_at' => null,
            ],
            'task' => [
                'id' => null,
                'name' => '',
                'task_type' => null,
                'report_format_id' => null,
                'placement' => null,
                'section_kinds' => ['site'],
            ],
            'formats' => $this->contractor()->reportFormats()->orderBy('name')->get(['id', 'name']),
            'taskTypes' => TaskTemplate::TYPES,
            'kinds' => FormDefinition::KINDS,
            'canEdit' => true,
            'versions' => [],
            'publishedBlockIds' => [],
            'answeredBlockIds' => [],
        ]);
    }

    public function taskCreate(SaveTaskTemplateRequest $request): RedirectResponse
    {
        $task = $this->contractor()->taskTemplates()->create($request->validated());

        return redirect()->route('task.edit', $task)->with('success', 'Task saved.');
    }

    public function taskEdit(Request $request, TaskTemplate $task): Response
    {
        $request->user()->checkPermission('form.view');
        $this->assertOwns($task);

        $task->load('form');
        if (! $task->form) {
            abort(404);
        }

        return Inertia::render('form/Edit', [
            'form' => $task->form->only(['id', 'name', 'status', 'definition', 'published_version_id', 'updated_at']),
            'task' => $task->only(['id', 'name', 'task_type', 'report_format_id', 'placement', 'section_kinds']),
            'formats' => $this->contractor()->reportFormats()->orderBy('name')->get(['id', 'name']),
            'taskTypes' => TaskTemplate::TYPES,
            'kinds' => FormDefinition::KINDS,
            'canEdit' => $request->user()->hasPermission('form.edit'),
            'versions' => $task->form->editorVersions(),
            'publishedBlockIds' => $task->form->publishedBlockIds(),
            'answeredBlockIds' => $task->form->answeredBlockIds(),
        ]);
    }

    public function taskBuilder(SaveTaskBuilderRequest $request, TaskTemplate $task): RedirectResponse
    {
        $this->assertOwns($task);
        $this->saveBuilder($request, $task, false);

        $redirect = redirect()->route('task.edit', $task);
        if (! $request->boolean('autosave')) {
            $redirect->with('success', 'Task saved.');
        }

        return $redirect;
    }

    public function taskBuilderPublish(SaveTaskBuilderRequest $request, TaskTemplate $task): RedirectResponse
    {
        $this->assertOwns($task);
        $this->saveBuilder($request, $task, true);

        return redirect()->route('task.edit', $task)->with('success', 'Task published.');
    }

    public function taskBuilderUnpublish(SaveTaskBuilderRequest $request, TaskTemplate $task): RedirectResponse
    {
        $this->assertOwns($task);
        $this->saveBuilder($request, $task, false, true);

        return redirect()->route('task.edit', $task)->with('success', 'Task unpublished.');
    }

    public function taskUpdate(SaveTaskTemplateRequest $request, TaskTemplate $task): RedirectResponse
    {
        $this->assertOwns($task);
        $task->update($request->validated());

        return redirect()->route('task.edit', $task)->with('success', 'Task saved.');
    }

    public function taskDelete(Request $request, TaskTemplate $task): RedirectResponse
    {
        $request->user()->checkPermission('form.edit');
        $this->assertOwns($task);
        $task->delete();

        return redirect()->route('task.list')->with('success', 'Task deleted.');
    }

    private function saveBuilder(SaveTaskBuilderRequest $request, TaskTemplate $task, bool $publish, bool $unpublish = false): void
    {
        $definition = FormDefinition::normalize($request->validated('definition'));
        $form = $task->form;
        $wasPublished = $form->status === Form::STATUS_PUBLISHED;
        $form->name = $request->validated('name');
        $form->definition = $definition;

        if ($publish) {
            $form->publish();
        } elseif ($unpublish || ! $wasPublished) {
            $form->status = Form::STATUS_DRAFT;
            $form->save();
        } elseif ($request->boolean('autosave')) {
            $form->save();
        } else {
            $form->publish();
        }

        $task->update([
            'name' => $request->validated('name'),
            'task_type' => $request->validated('task_type'),
            'report_format_id' => $request->validated('report_format_id'),
            'placement' => $request->validated('placement'),
            'section_kinds' => FormDefinition::kinds($definition),
        ]);

        if (! $publish && ! $unpublish && $wasPublished && ! $request->boolean('autosave')) {
            $task->refresh();
            $task->applyVersionToJobs($request->string('apply_to')->toString());
        }
    }

    private function assertOwns(TaskTemplate $task): void
    {
        if ($task->contractor_id !== $this->contractor()->id) {
            abort(404);
        }
    }
}
