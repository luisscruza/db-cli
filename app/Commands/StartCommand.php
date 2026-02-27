<?php

namespace App\Commands;

use LaravelZero\Framework\Commands\Command;

class StartCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'start';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Start the interactive SQLite explorer';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        return $this->call('open');
    }
}
