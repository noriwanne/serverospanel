<?php

namespace App\Console\Commands;

use App\Support\Updates\PanelUpdates;
use Illuminate\Console\Command;

class CheckPanelUpdates extends Command
{
    protected $signature = 'panel:check-updates {--available-version : Print only the available stable version}';

    protected $description = 'Check for a newer ServerOS release';

    public function handle(): int
    {
        $check = PanelUpdates::check();
        if (! $check['reached']) {
            if (! $this->option('available-version')) {
                $this->warn('Couldn’t reach '.config('serveros.updates.feed_url').'.');
            }

            return self::FAILURE;
        }
        $available = PanelUpdates::available();
        if ($this->option('available-version')) {
            if ($available !== null) {
                $this->line($available['version']);
            }

            return self::SUCCESS;
        }
        $this->line($available === null ? 'ServerOS '.PanelUpdates::current().' is the newest.' : "ServerOS {$available['version']} is out.");

        return self::SUCCESS;
    }
}
