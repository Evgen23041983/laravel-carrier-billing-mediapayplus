<?php
namespace App\Traits;

trait RandomizerTrait
{
    // Используется в Notification middleware для генерации fallback transId, когда его
    // нет в запросе. При $small=false вперемешку со случайными цифрами вставляются
    // компоненты текущего времени (секунды/минуты/часы/день/месяц/год) — не чистая
    // случайность, а способ снизить шанс коллизии между параллельными запросами.
    public static function getRandomInteger($length, $small = true)
    {
        $arrData = '0123456789';
        $res = '';
        if (!$small) {
            $arrDate = ['s', 'i', 'H', 'd', 'm', 'y'];
            for ($i = 0; $i < $length; $i++) {
                $res .= $arrData[rand(0, strlen($arrData) - 1)];
                if ($i < count($arrDate))
                    $res .= date($arrDate[$i]);
            }
        } else {
            for ($i = 0; $i < $length; $i++) {
                $res .= $arrData[rand(0, strlen($arrData) - 1)];
            }
        }
        return $res;
    }
}
