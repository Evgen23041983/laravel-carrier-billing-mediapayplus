<?php

namespace App\Repositories;

use App\Repositories\Interfaces\BusinessNumberRepositoryInterface;
use App\Repositories\Interfaces\PartnerSetupRepositoryInterface;
use Illuminate\Support\Facades\DB;

// partner_setups — привязка партнёр/pub_id к сервису через ключевое слово подписки.
class PartnerSetupRepository implements PartnerSetupRepositoryInterface
{
    /**
     * @param $keyword
     * @return mixed
     */
    public function  selectKeywordsDataPub($keyword): mixed
    {
        return DB::table('partner_setups')
            ->join('services', 'partner_setups.id_service', '=', 'services.id')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('keywords.name', '=', $keyword)
            ->value('partner_setups.pub_id');
    }

    /**
     * @param $keyword
     * @return mixed
     */
    public function  selectKeywordsDataPartner($keyword): mixed
    {
        return DB::table('partner_setups')
            ->join('services', 'partner_setups.id_service', '=', 'services.id')
            ->join('keywords', 'services.id_keyword', '=', 'keywords.id')
            ->where('keywords.name', '=', $keyword)
            ->value('partner_setups.partner_id');
    }

    /**
     * @param $serviceId
     * @return mixed
     */
    public function  selectBusinessNumber($serviceId): mixed
    {
        return DB::table('partner_setups')
            ->join('services', 'partner_setups.id_service', '=', 'services.id')
            ->join('business_numbers', 'services.id_business_number', '=', 'business_numbers.id')
            ->where('partner_setups.id_service', '=', $serviceId)
            ->value('business_numbers.number');
    }
}
