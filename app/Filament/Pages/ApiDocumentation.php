<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

// Рендерит docs/api-reference.md (через блейд-партиал) внутри админки —
// собственной логики нет, вся работа во view.
class ApiDocumentation extends Page
{
    protected string $view = 'filament.pages.api-documentation';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    protected static string|\UnitEnum|null $navigationGroup = 'Документация';

    protected static ?string $navigationLabel = 'Справочник API';

    protected static ?string $title = 'Справочник API';

    protected static ?int $navigationSort = 1;
}
