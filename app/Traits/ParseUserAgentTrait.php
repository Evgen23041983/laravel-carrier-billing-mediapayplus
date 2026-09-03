<?php

namespace App\Traits;

trait ParseUserAgentTrait
{
    // Простой regex-парсер User-Agent (без внешней библиотеки) — определяет
    // браузер/ОС/устройство по первому совпавшему шаблону, порядок в массиве важен
    // (например, 'Mobile Safari' должен идти раньше общего 'Safari').
    public function parseUserAgent($userAgent): array
    {
        // Значения по умолчанию, если ни один шаблон не совпал
        $parsedData = [
            'browser' => 'Unknown',
            'os' => 'Unknown',
            'device' => 'Unknown'
        ];

        // Шаблоны для браузеров
        $browsers = [
            'Chrome' => '/Chrome/',
            'Firefox' => '/Firefox/',
            'Safari' => '/Safari/',
            'Opera' => '/Opera/',
            'Mobile Safari' => '/Mobile/',
            'Edge' => '/Edge/',
            'Internet Explorer' => '/MSIE/',
        ];

        // Шаблоны для операционных систем
        $oses = [
            'Windows' => '/Windows NT/',
            'iOS' => '/iPhone OS/',
            'Mac OS X' => '/Mac OS X/',
            'Android' => '/Android/',
            'Linux' => '/Linux/',
        ];

        // Шаблоны для устройств
        $devices = [
            'iPhone' => '/iPhone/',
            'iPad' => '/iPad/',
            'Android' => '/Android/',
            'Windows Phone' => '/Windows Phone/',
            'Mac' => '/Macintosh/',
            'PC' => '/Windows NT/',
        ];

        // Определение браузера
        foreach ($browsers as $browser => $pattern) {
            if (preg_match($pattern, $userAgent, $matches)) {
                $parsedData['browser'] = $browser . (isset($matches[1]) ? ' ' . $matches[1] : '');
                break;
            }
        }

        // Определение операционной системы
        foreach ($oses as $os => $pattern) {
            if (preg_match($pattern, $userAgent, $matches)) {
                $parsedData['os'] = $os . (isset($matches[1]) ? ' ' . str_replace('_', '.', $matches[1]) : '');
                break;
            }
        }

        // Определение устройства
        foreach ($devices as $device => $pattern) {
            if (preg_match($pattern, $userAgent)) {
                $parsedData['device'] = $device;
                break;
            }
        }

        return $parsedData;
    }
}
