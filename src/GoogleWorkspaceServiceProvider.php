<?php

namespace Koderia\GoogleWorkspace;

use Illuminate\Support\ServiceProvider;

class GoogleWorkspaceServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/google-workspace.php', 'google-workspace');

        $this->app->singleton('google-workspace', function ($app) {
            $config = $app['config']->get('google-workspace', []);

            // Seamless fallback to legacy services.google configuration
            if (empty($config['subject']) && $app['config']->has('services.google')) {
                $legacy = $app['config']->get('services.google', []);
                $config['credentials_path'] = $legacy['service_account_json'] ?? $config['credentials_path'];
                $config['subject'] = $legacy['client_subject'] ?? null;
            }

            return new GoogleWorkspace($config);
        });

        $this->app->alias('google-workspace', GoogleWorkspace::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/google-workspace.php' => config_path('google-workspace.php'),
            ], 'google-workspace-config');
        }
    }
}
