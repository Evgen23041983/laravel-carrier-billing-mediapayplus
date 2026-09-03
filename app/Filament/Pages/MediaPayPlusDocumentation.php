<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

// Рендерит docs/mediapayplus-api.md — контракт вендора (sendMessage, DN/MO-коллбэки) —
// собственной логики нет, аналогично ApiDocumentation.
class MediaPayPlusDocumentation extends Page
{
    protected string $view = 'filament.pages.media-pay-plus-documentation';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = 'Документация';

    protected static ?string $navigationLabel = 'MediaPayPlus (API вендора)';

    protected static ?string $title = 'MediaPayPlus Direct Connection API';

    protected static ?int $navigationSort = 2;
}
