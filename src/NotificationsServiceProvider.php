<?php

namespace LaveroAdmin\Admin\Notifications;

use Illuminate\Support\ServiceProvider;

class NotificationsServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the Notifications extension services.
     *
     * @return void
     */
    public function boot(): void
    {
        $this->loadUnpublishedMigrations(__DIR__ . '/../database/migrations');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'lavero-admin-notifications');

        $this->registerPublishing();

        Notifications::boot();
    }

    /**
     * Register publishable resources for safe customization.
     *
     * @return void
     */
    protected function registerPublishing(): void
    {
        $langPath = function_exists('lang_path')
            ? lang_path('vendor/lavero-admin-notifications')
            : resource_path('lang/vendor/lavero-admin-notifications');

        $this->publishes([
            __DIR__ . '/../resources/lang' => $langPath,
        ], 'lavero-admin-notifications-lang');

        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'lavero-admin-notifications-migrations');
    }

    /**
     * Register package migrations that have not been published to the application.
     *
     * @param string $directory Absolute path to the package migrations directory.
     *
     * @return void
     */
    protected function loadUnpublishedMigrations(string $directory): void
    {
        $this->callAfterResolving('migrator', static function ($migrator) use ($directory): void {
            foreach (glob($directory . '/*.php') ?: [] as $file) {
                if (!file_exists(database_path('migrations/' . basename($file)))) {
                    $migrator->path($file);
                }
            }
        });
    }
}
