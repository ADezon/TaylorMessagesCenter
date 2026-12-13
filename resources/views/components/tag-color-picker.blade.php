@props(['model'])

<span
    x-data="{
        focused: false,
        get pickerColor() {
            const hex = $wire.{{ $model }}.trim()
            if (/^#[0-9a-f]{3,4}$/i.test(hex)) {
                return '#' + hex.slice(1, 4).split('').map(digit => digit + digit).join('')
            }

            return /^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(hex) ? hex.slice(0, 7) : '#a1a1aa'
        }
    }"
    x-bind:style="{
        borderColor: pickerColor,
        outline: focused ? '2px solid currentColor' : '',
        outlineOffset: focused ? '2px' : '',
    }"
    {{ $attributes->class('relative grid shrink-0 place-items-center border bg-transparent text-zinc-700 dark:text-zinc-200') }}
>
    <flux:icon.swatch class="size-4" />
    <input
        type="color"
        aria-label="Elegir color de la etiqueta"
        class="absolute inset-0 size-full cursor-pointer opacity-0"
        x-bind:value="pickerColor"
        x-on:input="$wire.{{ $model }} = $event.target.value"
        x-on:focus="focused = $event.target.matches(':focus-visible')"
        x-on:blur="focused = false"
    >
</span>
