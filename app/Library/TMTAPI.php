<?php

namespace App\Library;

use App\Repositories\ClickIdRepository;
use App\Traits\CurlTrait;
use App\Traits\LogsTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * TMT Analysis is a leading provider of data, intelligence and analytics.
 * @see https://tmtid.com/developer/tmt_velocity_v1.html
 */
class TMTAPI
{
    protected ClickIdRepository $clickIdRepository;
    protected Client $httpClient;

    public function __construct(ClickIdRepository $clickIdRepository)
    {
        $this->clickIdRepository = $clickIdRepository;
        $this->httpClient = new Client([
            'timeout' => 4, // Уменьшен для экономии
            'connect_timeout' => 2,
        ]);
    }

    use LogsTrait;

    // Определяет оператора по MCC/MNC (HLR-запрос). status=0 у TMT означает УСПЕХ
    // (в отличие от DN-статусов MediaPayPlus, где 0=ERROR — не перепутать при работе
    // с обоими флоу рядом). Несколько api_urls перебираются по очереди — первый
    // ответивший успехом (status 0 или 1) останавливает цикл; если ни один эндпоинт
    // не ответил валидно, возвращается синтетический status=5.
    public function getOperatorTMT(string $msisdn, $clickIdCore): array
    {
        $sendData = [
            'api_key' => config('tmt.api_key'),
            'api_secret' => config('tmt.api_secret'),
            'msisdn' => $msisdn,
        ];


        foreach (config('tmt.api_urls', []) as $index => $url) {
            $requestUrl = $this->prepareRequestUrl($url, $sendData);
            $this->saveLog('requestUrl', 'getOperatorTMT', $requestUrl);

            $response = $this->getCurlJSON_FAILONERROR($requestUrl);
            $this->saveLog('response', 'getOperatorTMT', json_encode($response));

            if (isset($response['status']) && $response['status'] === 0) {
                // status=0 — это ещё и триггер записи результата в hlr_table (для
                // статистики lookup'ов, см. /api/getLookupData); status=1 ниже такую
                // запись не делает.
                $this->saveCarrierToDB($msisdn, $response, $clickIdCore);
                return $response;
            } elseif (isset($response['status']) && $response['status'] === 1) {
                return $response;
            }
        }

        return ['status' => 5, 'status_message' => 'All endpoints failed or not authorized'];
    }

    // Пишет результат HLR-лукапа в hlr_table для последующей статистики по
    // партнёру/паблишеру (см. /api/getLookupData). Если клика по clickIdCore не
    // нашлось в логе — пишем с пустыми атрибуциями, а не пропускаем запись целиком.
    private function saveCarrierToDB(string $msisdn, array $data, string $clickIdCore): void
    {
        $clickIdLogData = $this->clickIdRepository->getClickIdFromLog($clickIdCore);
        $this->saveLog('response', 'getOperatorTMT', [$clickIdCore,$clickIdLogData,$msisdn]);
        if (empty($clickIdLogData)) {
            $clickIdLogData['pub_id'] = '';
            $clickIdLogData['partner_id'] = 0;
            $clickIdLogData['sub_1'] = 0;
        }

        DB::table('hlr_table')->insert([
            'msisdn' => $msisdn,
            'status' => $data['status'],
            'status_message' => $data['status_message'] ?? 'No message',
            'mcc' => $data['current_carrier']['mcc'] ?? null,
            'mnc' => $data['current_carrier']['mnc'] ?? null,
            'operator_name' => $data['current_carrier']['name'] ?? null,
            'spid' => $data['current_carrier']['spid'] ?? null,
            'day_time' => now()->format('Y-m-d H:i:s'),
            'pub_id' => $clickIdLogData['pub_id'],
            'partner_id' => $clickIdLogData['partner_id'],
            'sub_1' => $clickIdLogData['sub_1'],

        ]);
    }

    private function prepareRequestUrl(string $baseUrl, array $data): string
    {
        return rtrim($baseUrl, '/') . '/' . implode('/', array_map('urlencode', $data));
    }

    // CURLOPT_FAILONERROR — curl сам сочтёт ответ ошибкой при HTTP-коде >=400,
    // такие случаи и сетевые сбои превращаются в единый status=2 ("Curl error").
    private function getCurlJSON_FAILONERROR(string $url): array
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FAILONERROR => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($response === false || $httpCode >= 400) {
            return [
                'status' => 2,
                'status_message' => 'Curl error: ' . $curlError . ' | HTTP code: ' . $httpCode
            ];
        }

        $decoded = json_decode($response, true);

        // Если декодированное тело — массив
        if (is_array($decoded)) {
            // Если есть status и он не равен 0 — это логическая ошибка
            if (isset($decoded['status']) && $decoded['status'] !== 0) {
                return [
                    'status' => $decoded['status'],
                    'status_message' => $decoded['status_message'] ?? 'Unknown status message'
                ];
            }

            // Успешный кейс — возвращаем весь массив
            return $decoded;
        }

        // JSON невалиден
        return [
            'status' => 2,
            'status_message' => 'Invalid JSON response'
        ];
    }
}
