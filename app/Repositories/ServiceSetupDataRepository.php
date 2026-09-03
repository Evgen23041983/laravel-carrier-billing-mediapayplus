<?php

namespace App\Repositories;

use App\Repositories\Interfaces\ServiceSetupDataRepositoryInterface;
use Illuminate\Support\Facades\DB;

// Учётные данные вендора (username/password для sendMessage) + метаданные сервиса
// по businessNumber+keyword. Джойн service_messages.id=services.id_service_message
// без разбивки по типу (welcome/content/...) — вернёт произвольную строку, если их
// несколько; используй ServiceRepository::getServiceDataByNameLP() для точного welcome.
class ServiceSetupDataRepository implements ServiceSetupDataRepositoryInterface
{
    /**
     * @param $businessNumber
     * @param $keyword
     * @return mixed
     */
    public function getServiceSetupData($businessNumber, $keyword): mixed
    {
        return DB::table('service_setup_data')
            ->join('services', 'services.id_service_setup_data', '=', 'service_setup_data.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->join('registration_links', 'services.id_registration_link', '=', 'registration_links.id')
            ->join('service_messages', 'service_messages.id', '=', 'services.id_service_message')
            ->where('business_numbers.number', '=', $businessNumber)
            ->where('keywords.name', '=', $keyword)
            ->select(
                'service_setup_data.username as ApiUsername',
                'service_setup_data.password as ApiPassword',
                'registration_links.name as registrationLink',
                'services.name as serviceName',
                'services.id as serviceId',
                'service_messages.service_message as serviceMessage'
            )
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }
}
