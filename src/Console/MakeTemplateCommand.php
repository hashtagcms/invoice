<?php

namespace HashtagCms\Invoice\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeTemplateCommand extends Command
{
    protected $signature = 'make:invoice-template
        {name : Template name, e.g. modern}
        {--force : Overwrite the file if it exists}';

    protected $description = 'Scaffold a custom invoice Blade template in resources/views/invoices';

    public function handle(Filesystem $files): int
    {
        $name = Str::kebab(trim((string) $this->argument('name')));

        if ($name === '' || ! preg_match('/^[a-z0-9][a-z0-9-]*$/', $name)) {
            $this->error('The template name may only contain letters, numbers and dashes.');

            return self::FAILURE;
        }

        $path = resource_path("views/invoices/{$name}.blade.php");

        if ($files->exists($path) && ! $this->option('force')) {
            $this->error("{$path} already exists. Use --force to overwrite.");

            return self::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($path));
        $files->put($path, $files->get(__DIR__ . '/../../stubs/template.stub'));

        $this->info("Created {$path}");
        $this->line("Register it in config/hashtagcms-invoice.php:");
        $this->line("    'template' => ['templates' => ['{$name}' => 'invoices.{$name}']]");
        $this->line("Then use it with ->template('{$name}').");

        return self::SUCCESS;
    }
}
