<?php

namespace App\Jobs;

use App\Models\FieldJob;
use App\Services\JobReportPdf;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\UniqueFor;

#[UniqueFor(3600)]
class GenerateFieldJobTaskReport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public function __construct(public FieldJob $fieldJob, public string $taskTemplateId) {}

    public function uniqueId(): string
    {
        return $this->fieldJob->id.':'.$this->taskTemplateId;
    }

    public function handle(JobReportPdf $pdf): void
    {
        $this->fieldJob->refresh();
        $this->fieldJob->unsetRelation('taskTemplates');
        $this->fieldJob->unsetRelation('client');
        $this->fieldJob->unsetRelation('taskTemplate');
        $pdf->generateTask($this->fieldJob, $this->taskTemplateId);
    }
}
