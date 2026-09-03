<x-filament-panels::page>
    @if (empty($this->getLogFiles()))
        <p class="text-sm text-gray-500 dark:text-gray-400">В storage/logs нет .log-файлов.</p>
    @else
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ $this->getLogFiles()[$this->selectedFile] ?? $this->selectedFile }}
            </p>

            <div>
                <label for="lines" class="fi-fo-field-wrp-label mb-1 block text-sm font-medium text-gray-950 dark:text-white">
                    Строк с конца
                </label>
                <select
                    id="lines"
                    wire:model.live="lines"
                    class="fi-select-input block rounded-lg border-none bg-white py-1.5 ps-3 pe-8 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                >
                    <option value="200">200</option>
                    <option value="500">500</option>
                    <option value="1000">1000</option>
                    <option value="5000">5000</option>
                </select>
            </div>
        </div>

        <pre class="mt-4 max-h-[70vh] overflow-auto rounded-lg bg-gray-950 p-4 text-xs leading-relaxed text-gray-100"><code>{{ $this->getLogContent() }}</code></pre>
    @endif
</x-filament-panels::page>
