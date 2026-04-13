<?php

namespace RmDev\PulseManticore;

use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Livewire\LivewireManager;
use RmDev\PulseManticore\Livewire\ManticoreCard;

class ManticoreServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'pulse-manticore');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/pulse-manticore'),
        ], 'pulse-manticore-views');

        $this->callAfterResolving('livewire', function (LivewireManager $livewire, Application $app) {
            $livewire->component('pulse.manticore-card', ManticoreCard::class);
        });
    }
}
