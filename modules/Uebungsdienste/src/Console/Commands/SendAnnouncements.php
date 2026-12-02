<?php

namespace Modules\Uebungsdienste\src\Console\Commands;

use Illuminate\Console\Command;
use Modules\Uebungsdienste\src\Services\Announcements;

class SendAnnouncements extends Command
{
    protected $signature = 'uebungsdienste:announce';

    protected $description = 'Send the planned collected announcements of new Übungsdienste';

    public function handle(Announcements $announcements): int
    {
        $count = $announcements->sendDue();
        if ($count > 0) {
            $this->info('Übungsdienste angekündigt: '.$count);
        }

        return self::SUCCESS;
    }
}
