<?php

namespace App\Jobs;

use App\Repositories\ClickIdRepository;
use App\Repositories\DeliveryMessageSMSRepository;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageTypeRepositoryInterface;
use App\Repositories\MessageTypeRepository;
use App\Traits\LogsTrait;
use App\Traits\RandomizerTrait;
use App\Traits\TelegramTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

// Похоже, нигде не диспатчится (нет ни одного dispatch()/new smsSendToAggregator()
// по коду) — судя по содержимому (submitMessage() шлёт на premium.mobile-gw.com:9000,
// sendPostBack() начинает payload с "NTH"), это остаток СТАРОЙ NTH/mobile-gw
// интеграции, предшествовавшей текущему MediaPayPlus-флоу (см. CLAUDE.md, skill
// mediapayplus-billing-flow). Текущий DN/фолбэк-каскад живёт в SubscribeService.
class smsSendToAggregator implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use LogsTrait,
        RandomizerTrait,
        TelegramTrait;

    /**
     * Create a new job instance.
     */
    private array $data;
    private array $requestData;
    private $coreClickId;
    private $serviceData;
    private $operatorData;
    private $lidId;
    private  $deliveryMessageSMSRepository;
    private  $messageTypeRepository;
    private ClickIdRepositoryInterface $clickIdRepository;
    private  $deliveryChargeSMSRepository;
    private $serviceRepository;

    public function __construct(
        array $data,
        array $requestData,
        $coreClickId,
        $serviceData,
        $operatorData,
        $lidId,
        $messageTypeRepository,
        $deliveryMessageSMSRepository,
        $deliveryChargeSMSRepository,
        ClickIdRepositoryInterface $clickIdRepository,
        $serviceRepository
    )
    {
        $this->data = $data;
        $this->requestData = $requestData;
        $this->coreClickId = $coreClickId;
        $this->serviceData = $serviceData;
        $this->operatorData = $operatorData;
        $this->lidId = $lidId;
        $this->messageTypeRepository = $messageTypeRepository;
        $this->deliveryMessageSMSRepository = $deliveryMessageSMSRepository;
        $this->deliveryChargeSMSRepository = $deliveryChargeSMSRepository;
        $this->clickIdRepository = $clickIdRepository;
        $this->serviceRepository = $serviceRepository;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->saveLog('CONTENT IN ', 'subscribeDelivery', json_encode($this->data));
        $arrayResponseContent = $this->submitMessage($this->data);
//        $arrayResponseContent =[
//            'resultCode' => 100,
//            'resultText' => 'OK',
//            'messageId' => '156764438',
//            'sessionId' => '<session-id>'
//        ];
        $this->saveLog('CONTENT OUT', 'subscribeDelivery', $arrayResponseContent);

        if ($arrayResponseContent['resultCode'] == 100) {
            if (is_array($arrayResponseContent['messageId'])) {
                foreach ($arrayResponseContent['messageId'] as $messageId) {
                    $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
                        $this->data['sessionId'],
                        $messageId ?? null,
                        23,
                        2,
                        $this->requestData['time']
                    );
                }
            } else {
                $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
                    $arrayResponseContent['sessionId'],
                    $arrayResponseContent['messageId'] ?? null,
                    23,
                    2,
                    $this->requestData['time']
                );
            }

            if (isset($this->coreClickId)) {
                $clickIdLog = $this->clickIdRepository->getClickIdFromLog($this->coreClickId['click_id']);
            }

            if (isset($clickIdLog)) {
                $clickIdId = $this->clickIdRepository->createClickIdSub(
                    $clickIdLog['coreClickId'],
                    $clickIdLog['binomClickId'],
                    $clickIdLog['partnerClickId'],
                    $clickIdLog['partnerId'],
                    $clickIdLog['pubId'],
                    $clickIdLog['sourceId'],
                    $clickIdLog['companyId'],
                    $clickIdLog['comeInTime'],
                    date("Y-m-d H:i:s"),
                    $clickIdLog['sub1'],
                    $clickIdLog['sub2'],
                    $clickIdLog['sub3'],
                    $clickIdLog['sub4'],
                    $clickIdLog['sub5'],
                    $clickIdLog['sub6'],
                    $clickIdLog['isApi'],
                    $clickIdLog['os'] ?? 'unknown'
                );

                $this->deliveryChargeSMSRepository->updateIdClickIdSub($this->data['sessionId'], $clickIdId);
                $this->sendPostBack($clickIdLog, $this->serviceData, $this->operatorData['operatorName'], $this->lidId, $this->requestData['operatorCode']);
            }
        }
    }

    /**
     * @param array $data
     * @return mixed
     */
    private function submitMessage(array $data): mixed
    {
        $dataString = "";
        foreach ($data as $key => $value) {
            if ($value === end($data))
                $dataString .= $key . "=" . $value;
            else
                $dataString .= $key . "=" . $value . "&";
        }


        $json = [];
        $IdentifyUser = curl_init();
        curl_setopt($IdentifyUser, CURLOPT_URL, 'http://premium.mobile-gw.com:9000/');
        curl_setopt($IdentifyUser, CURLOPT_POSTFIELDS, $dataString);
        curl_setopt($IdentifyUser, CURLOPT_RETURNTRANSFER, true);
        $result = curl_exec($IdentifyUser);
        curl_close($IdentifyUser);
        if ($result === false) {
            //debug("Curl error: " . curl_error($IdentifyUser));
            $json['resultCode'] = '500';
            $json['resultText'] = 'Service is not supported';
        } else {
            $xml = simplexml_load_string($result, "SimpleXMLElement", LIBXML_NOCDATA);
            $json = json_encode($xml);
        }

        return json_decode($json, true);

    }

    private function sendPostBack($clickIdLog, $serviceData, $operatorName, $lidId, $operatorCode): void
    {
        $payload = [
            "NTH",
            "SE",
            $operatorCode,
            $serviceData['businessNumber'],
            $serviceData['serviceName'],
            $clickIdLog['companyId'],
            $clickIdLog['partnerId'],
            $clickIdLog['pubId'],
        ];
        $payload = implode("|", $payload);
        $conversion_event = array(
            'key' => config('capa.key'),
            'payload' => $payload,
        );

        $this->saveLog('payload'. __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $payload);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://capa.novacore.example/api/pb/rate');
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($conversion_event));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $output = curl_exec($ch);
        curl_close($ch);

        $result = (json_decode($output, true));

        $this->saveLog('rate'. __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $result);

        $rate = $result['rate'] ?? 4;


        $disable_postback = 0;
        $event30 = 0;
        // Алерт в Telegram при достижении софт-капа партнёра по лидам.
        if (!empty($result['soft_cap']) && $result['leads'] == $result['soft_cap']) {
            $mess = "\nCountry: SE" .
                "\nAffiliate: ". $clickIdLog['partner_id'] .
                "\naff_pid: ". $clickIdLog['pub_id'] .
                "\nMessage: softcap is reached  = " . $result['soft_cap'] .
                "\nhardcap  = " . $result['hard_cap'];
            self::sendTelegramMessage($mess, '-778842455');
            if($clickIdLog['partnerId'] == 3) {
                self::sendTelegramMessage($mess, '');
            }
        }

        // Хард-кап превышен — постбэк отключается, лид партнёру не засчитывается.
        if (!empty($result['hard_cap']) && ($result['leads'] > $result['hard_cap'])) {
            $disable_postback = 1;
            $event30 = 1;
            $rate = 0;
        }

        $this->clickIdRepository->updateClickIdsRateSub($rate, $lidId, $disable_postback);

        if($clickIdLog['isApi']) {
            $postBackLink = str_replace(['{cnv_id}', '{payout}', '{disable_postback}', '{event30}'], [$clickIdLog['binomClickId'], $rate, $disable_postback, $event30], 'https://svc-b.example/c2bpl8k.php?cnv_id={cnv_id}&payout={payout}&disable_postback={disable_postback}&event30={event30}');
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $postBackLink);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_exec($ch);
            curl_close($ch);

            $this->saveLog('postBackApi'. __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $postBackLink);

            $dataPostback = [
                'country' => 'SE',
                'services' => $serviceData['serviceName'],
                'partner' => $clickIdLog['pubId'],
                'pub' => $clickIdLog['partnerId'],
                'clickId' => $clickIdLog['partnerClickId'],
                'rate' => $rate ?? 0,
                'operatorName' => $operatorName,
                'service_id' => $serviceData['serviceName'],
            ];

            $curl = curl_init();

            curl_setopt_array($curl, array(
                CURLOPT_URL => 'https://rates-admin.example/api/get_rate',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 0,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => json_encode($dataPostback),
                CURLOPT_HTTPHEADER => array(
                    'Content-Type: application/json'
                ),
            ));

            $response = curl_exec($curl);

            curl_close($curl);
            $json = json_decode($response, true);

            $this->saveLog('postBackApi'. __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $json);

        } else {
            $postBackLink = str_replace(['{network_token}', '{payout}', '{disable_postback}', '{event30}'], [$clickIdLog['binomClickId'], $rate, $disable_postback, $event30], 'https://svc-w.example/click?cnv_id={network_token}&payout={payout}&disable_postback={disable_postback}&event30={event30}');
            $this->saveLog('input', 'post_back', $postBackLink);
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $postBackLink);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            $output = curl_exec($ch);
            curl_close($ch);

            $this->saveLog('output'. __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', json_encode($output));
        }
    }

}
