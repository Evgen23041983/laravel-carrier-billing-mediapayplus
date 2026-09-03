<?php

namespace App\Traits;

trait MessagePlaceholdersTrait
{
    /**
     * Подставляет {токены} в тексте шаблона service_messages реальными значениями
     * ($values — ключи БЕЗ фигурных скобок, например 'service name', 'keyword').
     *
     * ОБЯЗАТЕЛЬНО вызывать перед КАЖДОЙ отправкой шаблона через MediaPayPlusApi::
     * sendMessage() — без этого вызова подписчику однажды реально ушла SMS с буквальным
     * текстом "{keyword}" вместо ключевого слова (баг был пойман только на живом тесте
     * на проде, не юнит-тестами). Токен без соответствующего значения в $values
     * намеренно остаётся как есть в тексте (не затирается пустой строкой) — чтобы
     * рассинхрон шаблона и передаваемых значений было видно в отправленном SMS,
     * а не потерять его молча.
     */
    protected function substitutePlaceholders(string $template, array $values): string
    {
        $search = array_map(fn ($key) => '{' . $key . '}', array_keys($values));

        return str_replace($search, array_values($values), $template);
    }
}
