<?php
namespace App\Traits;

// Раньше в этом трейте были методы-обёртки над curl (setCurlOpt/getResponse и т.п.) —
// удалены как неиспользуемый мёртвый код. Конструктор остался НЕ ради $ch: MainService
// сам не объявляет __construct(), и все его наследники (PinSubscribeService,
// ReportService, SubscribeService, RebillService и др.) вызывают parent::__construct() —
// без этого конструктора здесь такой вызов фатально падает ("Cannot call constructor").
trait CurlTrait
{
    private $ch;

    /**
     * @param string $url
     */
    public function __construct($url = null){
        $this->ch = curl_init($url);
    }
}
