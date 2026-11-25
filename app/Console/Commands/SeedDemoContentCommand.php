<?php

namespace App\Console\Commands;

use App\Models\Agency;
use Database\Seeders\DemoAgencySeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sets up the demo agency (properties, images, knowledge base) on an empty
 * database, without the demo login. It runs once: as soon as any agency exists it
 * refuses, because the demo seeder updates properties by slug and would overwrite
 * real listings. In production it needs --confirm-production.
 */
#[Signature('realty:seed-demo-content {--confirm-production : Required in production}')]
#[Description('Create the demo agency content on an empty database (no demo login, runs only once)')]
class SeedDemoContentCommand extends Command
{
    public function handle(): int
    {
        if (Agency::query()->exists()) {
            $this->components->error('An agency already exists; demo content is only for an empty database. Nothing was changed.');

            return self::FAILURE;
        }

        if ($this->laravel->environment('production') && ! $this->option('confirm-production')) {
            $this->components->error('This is production. Re-run with --confirm-production once the demo content is approved.');

            return self::FAILURE;
        }

        DemoAgencySeeder::$withDemoLogin = false;

        try {
            DB::transaction(fn () => $this->laravel->make(DemoAgencySeeder::class)->setContainer($this->laravel)->setCommand($this)->__invoke());
        } finally {
            DemoAgencySeeder::$withDemoLogin = true;
        }

        $agency = Agency::query()->firstOrFail();
        $this->components->info("Demo agency created: {$agency->slug}. Create the owner with realty:create-admin --agency={$agency->slug}.");

        return self::SUCCESS;
    }
}
