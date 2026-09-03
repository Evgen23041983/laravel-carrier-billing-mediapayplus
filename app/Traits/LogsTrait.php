<?php
namespace App\Traits;

use Illuminate\Support\Facades\Log;

trait LogsTrait
{
    // $channel — имя custom log-канала (напр. 'subscribeDelivery', 'notification',
    // 'mediapayplus') → пишет в storage/logs/custom/sub/{год}/{месяц}/{channel}.log
    // (см. config/logging.php). Отдельно от storage/logs/laravel.log (фатальные ошибки).
    public function saveLog($name, $channel, $data)
    {
        Log::channel($channel)->debug($name . PHP_EOL .  print_r($data, true));
    }
}
