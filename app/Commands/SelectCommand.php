<?php

namespace App\Commands;

use LaravelZero\Framework\Commands\Command;

class SelectCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'select';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Select and save the active SQLite database path';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $current = app('db')->current();

        $path = $this->ask('Enter the SQLite database path', $current ?? '');

        if (! is_string($path) || trim($path) === '') {
            $this->warn('No database path provided.');

            return self::FAILURE;
        }

        $path = trim($path);

        if (! file_exists($path)) {
            $this->error("Database file not found: {$path}");

            return self::FAILURE;
        }

        app('db')->setCurrent($path);

        $this->info("Selected database: {$path}");

        return self::SUCCESS;
    }
}
