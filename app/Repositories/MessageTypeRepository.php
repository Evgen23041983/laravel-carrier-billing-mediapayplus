<?php

namespace App\Repositories;

use App\Repositories\Interfaces\MessageTypeRepositoryInterface;
use Illuminate\Support\Facades\DB;

// message_types.name — реальные значения: welcome/content/info/goodbye
// (не выдуманные mo_confirm/unsubscribe/error/broadcast, см. CLAUDE.md).
class MessageTypeRepository implements MessageTypeRepositoryInterface
{
    /**
     * @param string $type
     * @return int|null
     */
    public function getMessageTypeId(string $type = 'content'): ?int
    {
        return DB::table('message_types')
            ->where('message_types.name', '=', $type)
            ->value('id');
    }
}
