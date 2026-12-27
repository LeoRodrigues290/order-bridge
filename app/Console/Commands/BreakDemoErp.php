<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

final class BreakDemoErp extends Command
{
    protected $signature = 'demo:break-erp {failure=503 : HTTP status, or lost, cut or slow} {--times=1 : How many requests fail}';

    protected $description = 'Make the next requests to the simulated ERP fail';

    public function handle(): int
    {
        Http::baseUrl(config()->string('erp.url'))->post('/_simulate', [
            'failure' => $this->argument('failure'),
            'times' => (int) $this->option('times'),
        ])->throw();

        $this->info("The next {$this->option('times')} request(s) to the ERP will fail: {$this->argument('failure')}.");

        return self::SUCCESS;
    }
}
