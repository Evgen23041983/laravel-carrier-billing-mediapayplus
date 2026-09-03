<?php

namespace App\Repositories\Interfaces;

interface RegistrationLinkRepositoryInterface
{
    /** Все ссылки регистрации — судя по единственному методу, справочник без фильтров. */
    public function all();
}
