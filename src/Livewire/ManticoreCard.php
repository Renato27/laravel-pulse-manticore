<?php

namespace RmDev\PulseManticore\Livewire;

use Laravel\Pulse\Livewire\Card;
use Livewire\Attributes\Lazy;

#[Lazy]
class ManticoreCard extends Card
{
    public function render()
    {
        $snapshot = $this->values('manticore_status', ['result'])
            ->map(fn($item) => json_decode($item->value, true))
            ->first() ?? [];
        
        return view('pulse-manticore::manticore-card', [
            'snapshot' => $snapshot,
        ]);
    }
}
