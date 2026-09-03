<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Url;

// Страница просмотра любого .log-файла из storage/logs (включая storage/logs/custom/**)
// прямо в админке, без SSH — выбор файла через ?selectedFile= (см. resolveSelectedPath()
// ниже про защиту от выхода за пределы storage/logs).
class LogViewer extends Page
{
    protected string $view = 'filament.pages.log-viewer';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Логи';

    protected static ?string $title = 'Просмотр логов';

    protected static ?int $navigationSort = 3;

    protected static bool $shouldRegisterNavigation = false;

    /**
     * Bound to the ?selectedFile= query string so each log file can have its own
     * sidebar link (built dynamically in AdminPanelProvider) instead of an
     * in-page dropdown.
     */
    #[Url]
    public ?string $selectedFile = null;

    public int $lines = 500;

    public function mount(): void
    {
        if (! $this->selectedFile || ! array_key_exists($this->selectedFile, static::listLogFiles())) {
            $this->selectedFile = array_key_first(static::listLogFiles());
        }
    }

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return $this->selectedFile ?? 'Просмотр логов';
    }

    public function getLogFiles(): array
    {
        return static::listLogFiles();
    }

    /**
     * @return array<string, string> path relative to storage/logs => display label
     */
    public static function listLogFiles(): array
    {
        $root = storage_path('logs');

        if (! is_dir($root)) {
            return [];
        }

        return collect(File::allFiles($root))
            ->filter(fn ($file) => $file->getExtension() === 'log')
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->mapWithKeys(function ($file) use ($root) {
                $relative = ltrim(str_replace($root, '', $file->getPathname()), '/');
                $size = number_format($file->getSize() / 1024, 1).' KB';
                $modified = date('Y-m-d H:i', $file->getMTime());

                return [$relative => "{$relative} — {$size}, {$modified}"];
            })
            ->all();
    }

    /**
     * Resolves the selected file against storage/logs and refuses to leave that
     * directory — $selectedFile is a Livewire-bound property, so a client could
     * send an arbitrary string (e.g. "../../.env") rather than one of the options
     * actually rendered in the <select>.
     */
    private function resolveSelectedPath(): ?string
    {
        if (! $this->selectedFile) {
            return null;
        }

        $root = realpath(storage_path('logs'));

        if ($root === false) {
            return null;
        }

        $candidate = realpath($root.DIRECTORY_SEPARATOR.$this->selectedFile);

        if ($candidate === false || ! str_starts_with($candidate, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidate;
    }

    public function getLogContent(): string
    {
        $path = $this->resolveSelectedPath();

        if (! $path || ! is_file($path)) {
            return 'Файл не найден.';
        }

        // Хвост файла (последние $lines строк), не весь файл целиком — логи бывают
        // многогигабайтными, читать/рендерить их полностью не нужно.
        $allLines = preg_split('/\R/', File::get($path));
        $tail = array_slice($allLines, -max(1, min($this->lines, 20000)));

        return implode("\n", $tail);
    }
}
