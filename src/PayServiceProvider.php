<?php

namespace Wsmallnews\Pay;

use Filament\Support\Assets\Asset;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentIcon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Wsmallnews\Pay\Commands\PayInstallCommand;
use Wsmallnews\Pay\Commands\PaySyncCommand;
use Wsmallnews\Pay\Contracts\PayConfigProvider;
use Wsmallnews\Pay\Events\PayStranded;
use Wsmallnews\Pay\Listeners\RefundStrandedPayment;
use Wsmallnews\Pay\Services\ChannelRegistry;
use Wsmallnews\Pay\Services\Ledger;
use Wsmallnews\Pay\Services\NotifyHandler;
use Wsmallnews\Pay\Services\PaymentSettler;
use Wsmallnews\Pay\Services\PaymentSync;
use Wsmallnews\Pay\Services\RefundSettler;
use Wsmallnews\Pay\Support\ConfigPayConfigProvider;
use Wsmallnews\Pay\Support\Utils;
use Wsmallnews\Pay\Support\YansongdaSdk;
use Wsmallnews\Support\Features\Modules\Module;
use Wsmallnews\Support\Features\Modules\ModuleRegistry;
use Wsmallnews\Support\Helpers\ScheduleHelper;

class PayServiceProvider extends PackageServiceProvider
{
    public static string $name = 'sn-pay';

    public static string $viewNamespace = 'sn-pay';

    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package->name(static::$name)
            ->hasCommands($this->getCommands());

        $configFileName = $package->shortName();

        if (file_exists($package->basePath("/../config/{$configFileName}.php"))) {
            $package->hasConfigFile();
        }

        if (file_exists($package->basePath('/../routes'))) {
            $package->hasRoutes($this->getRoutes());
        }

        if (file_exists($package->basePath('/../database/migrations'))) {
            $package->hasMigrations($this->getMigrations());
        }

        if (file_exists($package->basePath('/../resources/lang'))) {
            $package->hasTranslations();
        }

        if (file_exists($package->basePath('/../resources/views'))) {
            $package->hasViews(static::$viewNamespace);
        }
    }

    public function packageRegistered(): void
    {
        ModuleRegistry::register(new Module(
            id: static::$name,
            namespace: 'Wsmallnews\Pay',
            plugin: null,
        ));

        // Stateless: none of them keeps anything of a call, so one instance serves every request.
        $this->app->singleton(PayManager::class);
        $this->app->singleton(ChannelRegistry::class);
        $this->app->singleton(Ledger::class);
        $this->app->singleton(PaymentSettler::class);
        $this->app->singleton(RefundSettler::class);
        $this->app->singleton(NotifyHandler::class);
        $this->app->singleton(PaymentSync::class);
        $this->app->singleton(YansongdaSdk::class);

        $this->app->bind(PayConfigProvider::class, ConfigPayConfigProvider::class);
    }

    public function packageBooted(): void
    {
        YansongdaSdk::boot();

        Relation::enforceMorphMap([
            'sn_pay_record' => Utils::getPayRecordModel(),
            'sn_pay_refund' => Utils::getRefundModel(),
        ]);

        // Money that arrived on a document which could not take it goes back by itself.
        Event::listen(PayStranded::class, RefundStrandedPayment::class);

        // Asset Registration
        FilamentAsset::register(
            $this->getAssets(),
            $this->getAssetPackageName()
        );

        // Icon Registration
        FilamentIcon::register($this->getIcons());

        // Handle Stubs
        if (app()->runningInConsole()) {
            foreach (app(Filesystem::class)->files(__DIR__ . '/../stubs/') as $file) {
                if (str_starts_with($file->getFilename(), '.')) {
                    continue;
                }

                $this->publishes([
                    $file->getRealPath() => base_path("stubs/pay/{$file->getFilename()}"),
                ], 'pay-stubs');
            }
        }

        // 注册 livewire 命名空间（自动发现 src/Livewire/ 下的组件）
        Livewire::addNamespace(
            namespace: 'sn-pay',
            classNamespace: 'Wsmallnews\\Pay\\Livewire'
        );

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            if (! config('sn-pay.sync.schedule', true)) {
                return;
            }

            $task = $schedule->command('sn-pay:sync');

            ScheduleHelper::configure($task, [
                'frequency' => config('sn-pay.sync.frequency', 'everyMinute'),
                'without_overlapping' => true,
                'overlapping_expire_minutes' => 10,
            ]);
        });
    }

    protected function getAssetPackageName(): ?string
    {
        return 'wsmallnews/pay';
    }

    /**
     * @return array<Asset>
     */
    protected function getAssets(): array
    {
        return [];
    }

    /**
     * @return array<class-string>
     */
    protected function getCommands(): array
    {
        return [
            PayInstallCommand::class,
            PaySyncCommand::class,
        ];
    }

    /**
     * @return array<string>
     */
    protected function getIcons(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    protected function getRoutes(): array
    {
        return ['web'];
    }

    /**
     * @return array<string>
     */
    protected function getMigrations(): array
    {
        return [
            'create_sn_pay_records_table',
            'create_sn_pay_refunds_table',
        ];
    }
}
