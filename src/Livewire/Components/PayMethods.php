<?php

namespace Wsmallnews\Pay\Livewire\Components;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Wsmallnews\Pay\Facades\Pay;
use Wsmallnews\Support\Livewire\Concerns\CanBeContained;

/** The payment methods of one document as tiles; the host decides what a choice starts. */
class PayMethods extends Base
{
    use CanBeContained;

    /**
     * Tiles to show, as Pay::options() returns them.
     *
     * @var array<int, array<string, mixed>>
     */
    #[Locked]
    public array $options = [];

    /**
     * "channel:method" values to keep; empty keeps them all.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $only = [];

    public ?string $current = null;

    /**
     * @param  array<int, array<string, mixed>>  $options
     * @param  array<int, string>  $only
     */
    public function mount(array $options = [], array $only = [], ?string $current = null): void
    {
        // Icons are looked up from the channel at render time: enums do not travel through the browser.
        $this->options = array_map(fn (array $option) => Arr::except($option, ['icon']), $options);
        $this->only = $only;
        $this->current = $current;
    }

    /**
     * The tiles that are shown.
     *
     * @return array<int, array<string, mixed>>
     */
    public function methods(): array
    {
        return array_values(array_filter(
            $this->options,
            fn (array $option) => $this->only === [] || in_array($option['value'], $this->only, true),
        ));
    }

    public function icon(array $option): BackedEnum
    {
        return Pay::channel((string) ($option['channel'] ?? ''))->getIcon() ?? Heroicon::OutlinedCreditCard;
    }

    /** Hand the choice to the host: it owns the document and starts the payment. */
    public function choose(string $value): void
    {
        $method = collect($this->methods())->first(fn (array $option) => $option['value'] === $value);

        // Only a tile that is shown and usable can be chosen.
        if ($method === null || ($method['unavailable'] ?? null) !== null) {
            return;
        }

        $this->dispatch('sn-pay-method-selected', channel: $method['channel'], method: $method['method']);
    }

    public function render()
    {
        return view('sn-pay::livewire.components.pay-methods');
    }
}
