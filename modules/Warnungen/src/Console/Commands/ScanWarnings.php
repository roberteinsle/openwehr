<?php

namespace Modules\Warnungen\src\Console\Commands;

use App\Support\Demo;
use Illuminate\Console\Command;
use Modules\Warnungen\src\Services\WarningService;

/** Every few minutes: asks the enabled sources (NINA, DWD, BfS ODL) and tells the Kameraden about new warnings */
class ScanWarnings extends Command
{
    protected $signature = 'warnungen:scan';

    protected $description = 'Fetch official warnings (NINA, DWD, BfS ODL) for the Wehr and notify';

    public function handle(WarningService $service): int
    {
        // The demo keeps its sample warnings; nothing may leave the server there
        if (Demo::enabled() || ! WarningService::moduleActive() || WarningService::enabledSources() === []) {
            return self::SUCCESS;
        }

        foreach ($service->scan() as $source => $result) {
            $this->line($source.': '.$result);
        }

        return self::SUCCESS;
    }
}
