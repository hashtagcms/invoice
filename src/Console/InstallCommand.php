<?php

namespace HashtagCms\Invoice\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'hashtagcms-invoice:install
        {--views : Also publish the Blade templates so you can customise them}
        {--lang : Also publish the label translations}
        {--force : Overwrite files that already exist}';

    protected $description = 'Publish the HashtagCMS Invoice config (and optionally templates / labels)';

    public function handle(): int
    {
        $tags = ['hashtagcms-invoice-config'];
        if ($this->option('views')) {
            $tags[] = 'hashtagcms-invoice-views';
        }
        if ($this->option('lang')) {
            $tags[] = 'hashtagcms-invoice-lang';
        }

        foreach ($tags as $tag) {
            $this->call('vendor:publish', ['--tag' => $tag, '--force' => (bool) $this->option('force')]);
        }

        $this->info('Done. Run `php artisan migrate` to create the invoice tables (and register the admin module when HashtagCMS is installed).');

        return self::SUCCESS;
    }
}
