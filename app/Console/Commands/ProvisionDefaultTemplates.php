<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\TemplateProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ProvisionDefaultTemplates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'templates:provision-defaults';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Give every company a default invoice and quotation template where one is missing';

    /**
     * Companies created before defaults were provisioned at creation have none,
     * so this brings them level. Running it again is safe: a company that
     * already has a template of a type keeps it.
     */
    public function handle(TemplateProvisioner $templates): int
    {
        $created = 0;

        foreach (Company::query()->orderBy('id')->cursor() as $company) {
            foreach ($templates->defaultsFor($company->id) as $template) {
                if ($template->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->info("Created {$created} default ".Str::plural('template', $created).'.');

        return self::SUCCESS;
    }
}
