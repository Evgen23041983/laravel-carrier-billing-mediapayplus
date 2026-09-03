<?php

namespace App\Repositories;

use App\Repositories\Interfaces\UserFlagRepositoryInterface;
use Illuminate\Support\Facades\DB;

// user_flags — уникальная метка (unique_id) на одну попытку регистрации/подписки,
// не привязана напрямую к msisdn/session_id (связь через FK id_user_flag).
class UserFlagRepository implements UserFlagRepositoryInterface
{
    /**
     * @param $userFlag
     * @return int
     */

    public function addAndGetUserFlag($userFlag): int
    {
        return DB::table('user_flags')->insertGetId(
            [
                'unique_id' => $userFlag,
                'is_active' => 1,
                'is_registered' => 0,
                'registration_time' => date("Y-m-d H:i:s")
            ]
        );
    }

    public function getUserFlagData($uniqueId)
    {
        return DB::table('user_flags')
            ->where('user_flags.unique_id', '=', $uniqueId)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    public function updateUserFlag($userFlagId): void
    {
        DB::table('user_flags')
            ->where('id', $userFlagId)
            ->update(['is_registered' => 1]);
    }

    public function getUserFlagIdSub($msisdn, $shortServiceName)
    {
        return DB::table('delivery_charge_smses_sbs')
            ->where('msisdn', $msisdn)
            ->join('user_flags', 'user_flags.id', '=', 'delivery_charge_smses_sbs.id_user_flag')
            ->join('services', 'delivery_charge_smses_sbs.id_service', '=', 'services.id')
            ->where('delivery_charge_smses_sbs.msisdn', $msisdn)
            ->where('services.short_name', $shortServiceName)
            ->select('user_flags.id as flag_id')
            ->value('flag_id');
    }

    public function updateUserFlagNoActive($userFlagId, $activeFlag)
    {
        DB::table('user_flags')
            ->where('id', $userFlagId)
            ->update(['is_active' => $activeFlag]);

        return DB::table('user_flags')
            ->where('id', $userFlagId)
            ->value('is_active');
    }
}
