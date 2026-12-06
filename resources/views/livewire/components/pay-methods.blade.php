@php
    use Filament\Support\Icons\Heroicon;
@endphp

@if ($this->methods() === [])
    <x-sn-support::empty
        :contained="$contained"
        :icon="Heroicon::OutlinedCreditCard"
        :heading="__('sn-pay::pay.pay_methods.empty_heading')"
        :description="__('sn-pay::pay.pay_methods.empty_description')"
    />
@else
    {{-- 网格卡片型：支付方式瓦片自带卡片外观，容器按 $contained 条件穿卡片皮；列数随容器宽度自适应 --}}
    <div @class([
        'w-full grid grid-cols-[repeat(auto-fill,minmax(min(120px,100%),1fr))] sn-gap',
        'sn-container sn-padded' => $contained,
    ])>
        @foreach ($this->methods() as $method)
            @php
                $selected = $current === $method['value'];
                $reason = $method['unavailable'] ?? null;
            @endphp

            {{-- 文案可换行，按钮必须显式 text-left（UA 默认居中）；不可用的瓦片禁用并以 title 说明原因 --}}
            <button type="button"
                wire:key="sn-pay-method-{{ $method['value'] }}"
                @class([
                    'sn-container sn-hover w-full flex items-center gap-3 p-3 text-left',
                    'sn-ring-selected cursor-pointer' => $selected && $reason === null,
                    'cursor-pointer' => ! $selected && $reason === null,
                    'opacity-50 cursor-not-allowed' => $reason !== null,
                ])
                @disabled($reason !== null)
                @if ($reason !== null)
                    title="{{ $reason }}"
                @else
                    wire:click="choose('{{ $method['value'] }}')"
                @endif
            >
                <span @class([
                    'flex items-center justify-center size-10 rounded-md shrink-0',
                    'sn-primary-bg text-white' => $selected,
                    'sn-gray-bg text-gray-500' => ! $selected,
                ])>
                    <x-filament::icon :icon="$this->icon($method)" class="size-6" aria-hidden="true" />
                </span>

                <span class="flex flex-col min-w-0">
                    {{-- 渠道名在渠道里已经翻译过，这里不再翻译一次 --}}
                    <span class="text-sm font-medium">{{ $method['label'] }}</span>

                    @if ($reason !== null)
                        <span class="sn-warning-text">{{ $reason }}</span>
                    @elseif (filled($method['method_label'] ?? null))
                        <span class="sn-tip-text">{{ $method['method_label'] }}</span>
                    @endif
                </span>
            </button>
        @endforeach
    </div>
@endif
