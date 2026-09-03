<?php

namespace App\Repositories\Interfaces;

/** Справочник ключевых слов (opt-in/opt-out) по сервисам. */
interface KeywordRepositoryInterface
{
    /**
     * @return array
     */
    public function  selectKeywordsData(): array;
}
