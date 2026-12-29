<?php

use App\Models\Answer;
use App\Models\FieldJob;
use App\Models\Microwave;
use App\Models\Rau;
use App\Models\Role;
use App\Models\Site;
use App\Support\FormDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function rauFormDefinition(): array
{
    $definition = FormDefinition::blank();
    $definition['sections'][] = FormDefinition::section('rau');
    $definition['sections'][1]['pages'][0]['blocks'][] = [
        'id' => (string) Str::uuid(),
        'type' => 'text',
        'label' => 'Serial',
        'config' => [],
        'reportStyle' => ['textSize' => 'base', 'width' => 'full', 'tone' => 'default'],
    ];

    return FormDefinition::normalize($definition);
}

test('a job repeats the rau section once for each rau on the site microwaves', function () {
    [$user, $contractor, $client] = makeOrganizationUser(Role::LEVEL_CONTRACTOR, [
        'form.view', 'form.edit', 'job.view', 'job.edit', 'job.do', 'report.view', 'client.view', 'client.edit',
    ]);
    $this->actingAs($user);

    $this->post(route('form.create'))->assertRedirect();
    $form = $contractor->forms()->first();
    $definition = rauFormDefinition();

    $this->put(route('form.update', $form), [
        'name' => 'Microwave inspection',
        'definition' => $definition,
    ])->assertRedirect(route('form.edit', $form))->assertSessionHasNoErrors();

    $this->get(route('form.edit', $form))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('kinds', fn ($kinds): bool => collect($kinds)->contains('rau')));

    $this->post(route('form.publish', $form), [
        'name' => 'Microwave inspection',
        'definition' => $definition,
    ])->assertRedirect(route('form.edit', $form));

    $this->post(route('task.create'), [
        'name' => 'RAU check',
        'form_id' => $form->id,
        'section_kinds' => ['rau'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $taskId = $contractor->taskTemplates()->first()->id;
    $site = Site::query()->create([
        'contractor_id' => $contractor->id,
        'identifier' => 'SITE-RAU',
        'name' => 'Microwave tower',
    ]);
    $loaded = Microwave::query()->create([
        'site_id' => $site->id,
        'client_id' => $client->id,
        'identifier' => 'MW-1',
        'status' => Microwave::STATUS_ACTIVE,
    ]);
    Microwave::query()->create([
        'site_id' => $site->id,
        'client_id' => $client->id,
        'identifier' => 'MW-2',
        'status' => Microwave::STATUS_ACTIVE,
    ]);
    $first = $loaded->raus()->create(['identifier' => 'RAU-A']);
    $second = $loaded->raus()->create(['identifier' => 'RAU-B']);
    $removed = $loaded->raus()->create(['identifier' => 'RAU-GONE']);
    $removed->delete();

    $this->post(route('job.create'), [
        'name' => 'RAU visit',
        'task_template_ids' => [$taskId],
        'assigned_on' => '2026-12-06',
        'site_id' => $site->id,
        'client_id' => $client->id,
        'assignee_ids' => [$user->id],
    ])->assertRedirect();

    $job = FieldJob::query()->first();
    $blockId = $form->fresh()->publishedVersion->definition['sections'][1]['pages'][0]['blocks'][0]['id'];

    $this->get(route('job.fill', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Fill')
            ->has('sections', 1)
            ->where('sections.0.kind', 'rau')
            ->where('sections.0.instances', function ($instances) use ($first, $second): bool {
                $labels = collect($instances)->pluck('label')->sort()->values()->all();
                $ids = collect($instances)->pluck('equipment_id')->sort()->values()->all();
                $expectedIds = collect([$first->id, $second->id])->sort()->values()->all();

                return $labels === ['MW-1 RAU-A', 'MW-1 RAU-B']
                    && $ids === $expectedIds
                    && collect($instances)->every(fn (array $instance): bool => $instance['equipment_type'] === Rau::class);
            }));

    $this->put(route('job.answers', $job), [
        'answers' => [
            [
                'block_id' => $blockId,
                'section_kind' => 'rau',
                'equipment_type' => Rau::class,
                'equipment_id' => $first->id,
                'value' => ['text' => 'SN-100'],
            ],
        ],
    ])->assertRedirect(route('job.fill', $job));

    expect(Answer::query()->where('equipment_id', $first->id)->where('section_kind', 'rau')->exists())->toBeTrue();

    $this->post(route('job.generate', $job))->assertRedirect(route('job.report', $job));

    $this->get(route('job.report', $job))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('job/Report')
            ->where('sections.0.kind', 'rau')
            ->where('sections.0.instances', function ($instances) use ($first): bool {
                $match = collect($instances)->firstWhere('equipment_id', $first->id);

                return is_array($match)
                    && $match['label'] === 'MW-1 RAU-A'
                    && ($match['blocks'][0]['value']['text'] ?? null) === 'SN-100';
            }));
});
