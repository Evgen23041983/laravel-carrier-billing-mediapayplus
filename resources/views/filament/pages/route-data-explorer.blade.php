<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        Только read-only эндпоинты — ничего не списывает, не рассылает SMS и не блокирует номера.
    </p>

    <div class="mt-4 flex flex-col gap-4">
        <div class="max-w-xl">
            <label for="selectedRoute" class="fi-fo-field-wrp-label mb-1 block text-sm font-medium text-gray-950 dark:text-white">
                Роут
            </label>
            <select
                id="selectedRoute"
                wire:model.live="selectedRoute"
                class="fi-select-input block w-full rounded-lg border-none bg-white py-1.5 ps-3 pe-8 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
            >
                @foreach (static::routeDefinitions() as $key => $definition)
                    <option value="{{ $key }}">{{ $definition['label'] }}</option>
                @endforeach
            </select>
        </div>

        @php($definition = static::routeDefinitions()[$selectedRoute] ?? null)

        @if ($definition)
            <div class="flex flex-wrap items-end gap-4">
                @foreach ($definition['fields'] as $field => $config)
                    <div>
                        <label for="param-{{ $field }}" class="fi-fo-field-wrp-label mb-1 block text-sm font-medium text-gray-950 dark:text-white">
                            {{ $config['label'] }}
                        </label>
                        <input
                            id="param-{{ $field }}"
                            type="{{ $config['type'] === 'date' ? 'date' : 'text' }}"
                            wire:model="params.{{ $field }}"
                            class="fi-input block rounded-lg border-none bg-white py-1.5 px-3 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                        />
                    </div>
                @endforeach

                <button
                    type="button"
                    wire:click="run"
                    wire:loading.attr="disabled"
                    class="fi-btn inline-flex items-center justify-center gap-1 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-primary-500 disabled:opacity-70"
                >
                    <span wire:loading.remove wire:target="run">Выполнить</span>
                    <span wire:loading wire:target="run">Выполняется…</span>
                </button>
            </div>
        @endif
    </div>

    @if ($error)
        <div class="mt-6 rounded-lg border border-danger-300 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-800 dark:bg-danger-950 dark:text-danger-300">
            {{ $error }}
        </div>
    @endif

    @if ($result !== null && ! $error)
        @php($rows = $this->getTableRows())
        @php($columns = $this->getTableColumns())

        <div class="mt-6">
            @if (empty($rows) || empty($columns))
                <p class="text-sm text-gray-500 dark:text-gray-400">Ответ не содержит данных.</p>
                <pre class="mt-2 max-h-[50vh] overflow-auto rounded-lg bg-gray-950 p-4 text-xs text-gray-100"><code>{{ json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code></pre>
            @else
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach ($columns as $column)
                                    <th class="whitespace-nowrap px-3 py-2 font-medium text-gray-950 dark:text-white">{{ $column }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($rows as $row)
                                <tr>
                                    @foreach ($columns as $column)
                                        <td class="whitespace-nowrap px-3 py-2 text-gray-700 dark:text-gray-300">
                                            {{ is_array($row[$column] ?? null) ? json_encode($row[$column]) : ($row[$column] ?? '—') }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</x-filament-panels::page>
