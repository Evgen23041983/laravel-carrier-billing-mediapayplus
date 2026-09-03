<?php

namespace App\Repositories;

use App\Repositories\Interfaces\CommandRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Lookup id команды (NTH-протокол, старая интеграция) по её текстовому имени.
class CommandRepository implements CommandRepositoryInterface
{
    /**
     * @param string $command
     * @return int|null
     */
    public function  getCommandId(string $command): ?int
    {
        return DB::table('commands')
            ->where('name', '=', $command)
            ->value('id');
    }
}
