@php
    $defaultMode = filament()->getDefaultThemeMode()->value;
@endphp

<div
    x-data="{
        mode: localStorage.getItem('theme') || @js($defaultMode),
        setMode(next) {
            this.mode = next;
            localStorage.setItem('theme', next);
            $dispatch('theme-changed', next);
        }
    }"
    x-on:theme-changed.window="mode = $event.detail"
    class="inline-flex items-center gap-0.5 rounded-lg border border-gray-200 bg-gray-100/80 p-1 dark:border-white/10 dark:bg-white/5"
    title="Mode Tampilan (Light / Dark / Sistem)"
>
    <button
        type="button"
        x-on:click="setMode('light')"
        title="Light Mode (Terang)"
        aria-label="Light Mode"
        class="flex items-center justify-center rounded-md p-1.5 transition"
        x-bind:class="mode === 'light'
            ? 'bg-white text-amber-500 shadow-sm dark:bg-gray-800 dark:text-amber-400'
            : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
    >
        <x-filament::icon icon="heroicon-m-sun" class="h-4 w-4" />
    </button>

    <button
        type="button"
        x-on:click="setMode('dark')"
        title="Dark Mode (Gelap)"
        aria-label="Dark Mode"
        class="flex items-center justify-center rounded-md p-1.5 transition"
        x-bind:class="mode === 'dark'
            ? 'bg-white text-primary-600 shadow-sm dark:bg-gray-800 dark:text-primary-400'
            : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
    >
        <x-filament::icon icon="heroicon-m-moon" class="h-4 w-4" />
    </button>

    <button
        type="button"
        x-on:click="setMode('system')"
        title="Ikuti Tema Perangkat"
        aria-label="System Mode"
        class="flex items-center justify-center rounded-md p-1.5 transition"
        x-bind:class="mode === 'system'
            ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-800 dark:text-white'
            : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
    >
        <x-filament::icon icon="heroicon-m-computer-desktop" class="h-4 w-4" />
    </button>
</div>
