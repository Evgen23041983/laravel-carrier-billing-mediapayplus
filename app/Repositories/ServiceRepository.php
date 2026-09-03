<?php

namespace App\Repositories;

use App\Repositories\Interfaces\ServiceRepositoryInterface;
use Illuminate\Support\Facades\DB;

class ServiceRepository implements ServiceRepositoryInterface
{
    /**
     * @param $name
     * @return mixed
     */
    public function  getServiceDataByNameLP($name): mixed
    {
        return DB::table('services')
            ->select(DB::raw(
                'registration_links.name as serviceLink,
                 services.name as serviceName,
                 services.id as serviceId,
                 service_codes.name as channel_id,
                 business_numbers.number as businessNumber,
                 business_numbers.tariff as tariff,
                 keywords.name as keywordName,
                 keywords.stop_name as stopName,
                 service_messages.service_message as message,
                 service_setup_data.username as username,
                 service_setup_data.password as password'))
            ->join('registration_links', 'services.id_registration_link', '=', 'registration_links.id')
            ->join('service_setup_data', 'services.id_service_setup_data', '=', 'service_setup_data.id')
            ->join('service_codes', 'services.id_service_code', '=', 'service_codes.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            // Раньше джойнилось как services.id = service_messages.id — совпадение id-шников
            // работало только пока на сервис была ровно одна строка в service_messages.
            // Теперь на сервис несколько типизированных строк (welcome/content/info/goodbye —
            // реальные значения message_types.name в БД), поэтому джойним по настоящему FK
            // (id_service) и явно берём именно welcome-тип — иначе при нескольких строках
            // вернётся произвольная.
            ->join('service_messages', 'services.id', '=', 'service_messages.id_service')
            ->join('message_types', 'service_messages.type_sms_id', '=', 'message_types.id')
            ->where('services.lp_name', '=', $name)
            ->where('message_types.name', '=', 'welcome')
            // lp_name can span multiple services rows (one per shortcode/tariff — see
            // grsvc_gr: 54999/0.00, 19000/0.57, 19999/2.29). channel_id/keyword/message
            // are identical across them, but businessNumber/tariff are not — order by
            // tariff ascending so this deterministically resolves to the free/MO number
            // (0.00), which is the one the LP should actually show the subscriber.
            ->orderBy('business_numbers.tariff', 'asc')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    // Баг: селект ссылается на алиас `f`, а джойн называется `keywords` без алиаса —
    // упадёт при вызове ("Unknown column 'f.name'"). Не найдено активных вызовов,
    // поэтому не проявляется на проде; не исправляю — не моя задача (только комментарии).
    public function  getKeywordServiceName($name): mixed
    {
        return DB::table('services')
            ->select(DB::raw(
                '
                    f.name as keyword,
                    services.id as serviceId'))
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('services.lp_name', '=', $name)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * @param $serviceCode
     * @return mixed
     */
    // Не найдено активных вызовов. Все джойны идут как `services.id = X.id`
    // (совпадение id, не настоящий FK) — тот же анти-паттерн, что раньше был
    // в getServiceDataByNameLP() и там пофикшен на явный id_service; здесь не трогаю.
    public function  getServiceDataByServiceCode($serviceCode): mixed
    {
        return DB::table('services')
            ->select(DB::raw(
                'registration_links.name as serviceLink,
                 services.name as serviceName,
                 services.id as serviceId,
                 keywords.name as keyword,
                 business_numbers.number as businessNumber,
                 registration_links.name as url,
                 service_setup_data.username as username,
                 service_setup_data.password as password,
                 service_codes.name as serviceCode,
                 keywords.stop_name as stopName
                 '))
            ->join('service_setup_data', 'services.id', '=', 'service_setup_data.id')
            ->join('service_codes', 'services.id', '=', 'service_codes.id')
            ->join('keywords', 'services.id', '=', 'keywords.id')
            ->join('registration_links', 'services.id', '=', 'registration_links.id')
            ->join('business_numbers', 'services.id', '=', 'business_numbers.id')
            ->where('service_codes.name', '=', $serviceCode)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * @return array
     */
    public function  selectServicesData(): array
    {
        return DB::table('services')
            ->select(DB::raw('
            services.name as serviceName,
            business_numbers.number as businessNumber,
            keywords.name as keyword,
            registration_links.name as registrationLink,
            "nth" as aggregator,
            "PSMS" as flowType,
            "ONE TIME" as subscriptionType'))
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('registration_links', 'services.id_registration_link', '=', 'registration_links.id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->toArray();
    }

    /**
     * @param $keyword
     * @param $businessNumber
     * @return mixed
     */
    // Не найдено активных вызовов; тот же анти-паттерн джойнов по id (см. выше).
    public function selectServiceData($keyword, $businessNumber, $type): mixed
    {
        return DB::table('services')
            ->select(DB::raw('
                        services.name as serviceName,
                        services.id as serviceId,
                        business_numbers.number as businessNumber,
                        keywords.name as keyword,
                        keywords.stop_name as contentStop,
                        registration_links.name as registrationLink,
                        service_setup_data.username as username,
                        service_setup_data.password as password,
                        service_messages.service_message as serviceMessage'
            ))
            ->join('registration_links', 'services.id_registration_link', '=', 'registration_links.id')
            ->join('service_setup_data', 'services.id_service_setup_data', '=', 'service_setup_data.id')
            ->join('service_codes', 'services.id_service_code', '=', 'service_codes.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('service_messages', 'services.id_service_message', '=', 'service_messages.id_service')
            ->join('keywords', 'services.id', '=', 'keywords.id')
            ->where('keywords.name', '=', $keyword)
            ->where('business_numbers.number', '=', $businessNumber)
            ->where('service_messages.id_message_type', '=', $type)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    // Байт-в-байт дубликат selectServiceData() выше (то же тело). Не найдено
    // активных вызовов ни у одного из двух.
    public function selectServiceDataUnsub($keyword, $businessNumber, $type): mixed
    {
        return DB::table('services')
            ->select(DB::raw('
                        services.name as serviceName,
                        services.id as serviceId,
                        business_numbers.number as businessNumber,
                        keywords.name as keyword,
                        keywords.stop_name as contentStop,
                        registration_links.name as registrationLink,
                        service_setup_data.username as username,
                        service_setup_data.password as password,
                        service_messages.service_message as serviceMessage'
            ))
            ->join('registration_links', 'services.id_registration_link', '=', 'registration_links.id')
            ->join('service_setup_data', 'services.id_service_setup_data', '=', 'service_setup_data.id')
            ->join('service_codes', 'services.id_service_code', '=', 'service_codes.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('service_messages', 'services.id_service_message', '=', 'service_messages.id_service')
            ->join('keywords', 'services.id', '=', 'keywords.id')
            ->where('keywords.name', '=', $keyword)
            ->where('business_numbers.number', '=', $businessNumber)
            ->where('service_messages.id_message_type', '=', $type)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * @param $keyword
     * @return string|null
     */
    // Ниже до конца класса — простые lookup-методы по keyword/msisdn, активных
    // вызовов на большинство не найдено (кроме getMessageRebill/getMessageByType).
    public function getServiceByKeyword($keyword): string|null
    {
        return DB::table('services')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('keywords.name', '=', $keyword)
            ->value('services.name');
    }

    /**
     * @param $keyword
     * @return string|null
     */
    public function getServiceLpNameByKeyword($keyword): string|null
    {
        return DB::table('services')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('keywords.name', '=', $keyword)
            ->value('services.lp_name');
    }

    /**
     * @param $keyword
     * @return mixed|null
     */
    public function getDaysAccessService($keyword): mixed
    {
        return DB::table('services')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->join('service_messages', 'services.id', '=', 'service_messages.id_service')
            ->where('keywords.name', '=', $keyword)
            ->value('service_messages.day_access');
    }

    public function getDaysAccessByMsisdn($number): mixed
    {
        return DB::table('services')
            ->join('delivery_charge_smses_sbs', 'services.id', '=', 'delivery_charge_smses_sbs.id_service')
            ->join('service_messages', 'services.id', '=', 'service_messages.id_service')
            ->where('delivery_charge_smses_sbs.msisdn', '=', $number)
            ->value('service_messages.day_access');
    }

    public function getServiceCode($number): mixed
    {
        return DB::table('services')
            ->join('delivery_charge_smses_sbs', 'services.id', '=', 'delivery_charge_smses_sbs.id_service')
            ->join('service_codes', 'services.id_service_code', '=', 'service_codes.id')
            ->where('delivery_charge_smses_sbs.msisdn', '=', $number)
            ->value('service_codes.name');
    }

    public function getKeywordBusinessNumberByServiceName($name): mixed
    {
        return DB::table('services')
            ->select(DB::raw(
                'keywords.name as keyword,
                services.id as serviceId,
                number as businessNumber'
            ))
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->where('services.lp_name', '=', $name)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * Ежедневный ребилл ротирует между несколькими broadcast-вариантами контента для
     * сервиса (а не шлёт один и тот же статичный текст каждый день).
     */
    public function getMessageRebill($sessionId): mixed
    {
        $messages = DB::table('delivery_charge_smses_sbs')
            ->join('service_messages', 'delivery_charge_smses_sbs.id_service', '=', 'service_messages.id_service')
            ->join('message_types', 'service_messages.type_sms_id', '=', 'message_types.id')
            ->where('delivery_charge_smses_sbs.session_id', '=', $sessionId)
            ->where('message_types.name', '=', 'content')
            ->pluck('service_messages.service_message');

        return $messages->isEmpty() ? null : $messages->random();
    }

    /**
     * Свободные (не content) типизированные шаблоны на сервис: 'goodbye', 'info'
     * и т.п. — по одной строке на тип.
     */
    public function getMessageByType($serviceId, string $type): mixed
    {
        return DB::table('service_messages')
            ->join('message_types', 'service_messages.type_sms_id', '=', 'message_types.id')
            ->where('service_messages.id_service', '=', $serviceId)
            ->where('message_types.name', '=', $type)
            ->value('service_messages.service_message');
    }

}
