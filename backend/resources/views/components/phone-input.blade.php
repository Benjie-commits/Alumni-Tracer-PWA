{{--
    Country code + number, the same picker as the alumni app. Saves the full number, e.g. "+256700123456".
    Usage: <x-phone-input id="student-phone" wire:model="phone" />  (pair it with <label for="student-phone">)
    The picker is drawn by public/js/phone-input.js (built from pwa/src/phone/server-pages.js); Livewire leaves
    the drawn part alone (wire:ignore) and keeps the number in step through x-modelable.
--}}
@props(['id', 'autocomplete' => 'off'])
<div class="phone-field" x-data="phoneInput({ id: @js($id), autocomplete: @js($autocomplete) })" x-modelable="value" {{ $attributes->whereStartsWith('wire:model') }}>
    <div x-ref="box" wire:ignore></div>
</div>
