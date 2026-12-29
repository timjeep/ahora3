<?php

namespace App\Console\Commands;

use App\Services\MediaScaler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('media:scale {--limit=50 : Maximum versions to scale}')]
#[Description('Create thumbnail, report, and full copies for uploaded photos')]
class ScaleMediaCommand extends Command
{
    public function handle(MediaScaler $scaler): int
    {
        $scaled = $scaler->scalePending(max(1, (int) $this->option('limit')));
        $this->info('Scaled '.$scaled.' photo'.($scaled === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }
}
