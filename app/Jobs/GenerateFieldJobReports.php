<?php

namespace App\Jobs;

use App\Models\FieldJob;
use App\Services\JobReportPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateFieldJobReports implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public function __construct(public FieldJob $fieldJob) {}

    public function handle(JobReportPdf $pdf): void
    {
        $this->fieldJob->refresh();
        $this->fieldJob->unsetRelation('taskTemplates');
        $this->fieldJob->unsetRelation('client');
        $this->fieldJob->unsetRelation('taskTemplate');
        $pdf->generate($this->fieldJob);
    }
}
