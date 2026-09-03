<h1>MediaPayPlus Direct Connection API</h1>
<p>Документация вендора: https://developer.mediapayplus.com/<vendor-doc-id></p>
<p>Базовый URL: <code>https://dc.mediapayplus.com</code> (настраивается через <code>MEDIAPAYPLUS_BASE_URL</code>, см. <code>config/mediapayplus.php</code>).</p>
<h2>POST /sendMessage — отправка платного MT</h2>
<p><code>Content-Type: application/x-www-form-urlencoded</code>. Реализовано в <code>App\Library\MediaPayPlusApi::sendMessage()</code>.</p>
<table>
<thead>
<tr>
<th>Параметр</th>
<th>Тип</th>
<th>Заметки</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>apiKey</code></td>
<td>string</td>
<td><code>config('mediapayplus.api_key')</code></td>
</tr>
<tr>
<td><code>connectionId</code></td>
<td>int</td>
<td>ID подключения MediaPayPlus для конкретного оператора (<code>operators.connection_id</code>)</td>
</tr>
<tr>
<td><code>serviceId</code></td>
<td>int</td>
<td>Наш <code>channel_id</code> для сервиса (из <code>services.getServiceDataByNameLP</code>)</td>
</tr>
<tr>
<td><code>shortcode</code></td>
<td>string</td>
<td>Премиальный шорткод — определяет тариф, см. <code>config('mediapayplus.shortcodes')</code></td>
</tr>
<tr>
<td><code>serviceName</code></td>
<td>string</td>
<td></td>
</tr>
<tr>
<td><code>msisdn</code></td>
<td>string</td>
<td>В международном формате</td>
</tr>
<tr>
<td><code>message</code></td>
<td>string</td>
<td>Содержимое MT</td>
</tr>
<tr>
<td><code>sender</code></td>
<td>string</td>
<td></td>
</tr>
<tr>
<td><code>tariff</code></td>
<td>decimal</td>
<td>Должен совпадать с ценой, законтрактованной для <code>shortcode</code></td>
</tr>
<tr>
<td><code>referenceId</code></td>
<td>string, опционально</td>
<td>Возвращается verbatim в последующем DN-коллбэке. Мы всегда передаём сюда наш внутренний <code>session_id</code> — это единственный надёжный способ сопоставить DN с записью подписки/ребилла.</td>
</tr>
</tbody>
</table>
<p><strong>Документированный формат ответа расходится с наблюдаемым.</strong></p>
<p>По документации вендора, синхронный ответ — только простой текст: <code>"OK"</code> (принято к доставке) или <code>"ERROR"</code> (отклонено синхронно, например недостаточно средств на счёте), без поля <code>messageId</code>/<code>status</code> — точная формулировка из гайда вендора: <em>"Response: <code>OK</code> Message accepted for delivery | <code>ERROR</code> Message rejected — check parameters"</em>. Если <code>referenceId</code> был отправлен, вендор пишет, что он "echoed back in the response" (возвращается обратно в ответе), но никакой JSON-структуры для этого эха не документирует.</p>
<p>На практике реальный захваченный трафик в этом проекте (<code>storage/logs/custom/sub/2026/07/mediapayplus.log</code>) показывает, что шлюз этого аккаунта стабильно возвращает <strong>JSON</strong>, а не простой текст:</p>
<pre><code class="language-json">{&quot;status&quot;:1,&quot;messageId&quot;:&quot;a01169f1-13be-4242-81da-5f499d837407&quot;,&quot;referenceId&quot;:&quot;GRWnNibSPN3g260709test3&quot;}
</code></pre>
<p>и при ошибке (<code>storage/logs/custom/sub/2026/07/rebill.log</code>):</p>
<pre><code class="language-json">{&quot;status&quot;:0,&quot;errorCode&quot;:&quot;10001&quot;,&quot;errorMessage&quot;:&quot;Invalid service id&quot;}
</code></pre>
<p><code>MediaPayPlusApi::sendMessage()</code> написан защитно на оба варианта: <code>raw</code> — это декодированное тело JSON, если ответ является JSON, иначе <code>['text' =&gt; $body]</code>. Судя по наблюдаемому поведению, <code>raw['status']</code>/<code>raw['messageId']</code> для этого аккаунта на практике присутствуют стабильно, но код (правильно) не полагается на это жёстко — считайте текстовый контракт вендора минимальной гарантией, а не полным описанием поведения.</p>
<h2>DN (delivery notification) коллбэк — MediaPayPlus → мы</h2>
<p>Асинхронный GET/POST на наш DN URL (роуты <code>/sub/delivery</code>, <code>/cz/mo</code> → <code>SubscribeService::smsDeliveryAction</code>), приходит, когда становится известен фактический результат списания/доставки конкретной отправки. Обязателен ответ <code>200 OK</code> с телом <code>"OK"</code>.</p>
<table>
<thead>
<tr>
<th>Параметр</th>
<th>Тип</th>
<th>Заметки</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>msisdn</code></td>
<td>long</td>
<td></td>
</tr>
<tr>
<td><code>messageId</code></td>
<td>string</td>
<td>Собственный ID MediaPayPlus для этой попытки отправки — <strong>не</strong> тот ID, который мы сгенерировали при вызове <code>/sendMessage</code></td>
</tr>
<tr>
<td><code>status</code></td>
<td>int</td>
<td>См. таблицу статусов ниже</td>
</tr>
<tr>
<td><code>referenceId</code></td>
<td>string, опционально</td>
<td>Возвращает то, что мы отправили как <code>referenceId</code> (наш <code>session_id</code>)</td>
</tr>
<tr>
<td><code>errorCode</code> / <code>errorMessage</code></td>
<td>string, опционально</td>
<td>Присутствуют при неудаче, например <code>LGKERR02</code> / "Originator insufficient credit" (проблема с балансом на уровне аккаунта, не привязана к конкретному тарифу — падает одинаково независимо от того, какой тариф пытались списать)</td>
</tr>
</tbody>
</table>
<h3>Коды статусов (поле <code>status</code>, также отражается в таблице <code>message_statuses</code>)</h3>
<table>
<thead>
<tr>
<th>Код</th>
<th>Значение</th>
</tr>
</thead>
<tbody>
<tr>
<td>0</td>
<td>ERROR</td>
</tr>
<tr>
<td>1</td>
<td>ACCEPTED</td>
</tr>
<tr>
<td>2</td>
<td>PROCESSED</td>
</tr>
<tr>
<td>3</td>
<td>REJECTED</td>
</tr>
<tr>
<td>4</td>
<td>DELIVERED</td>
</tr>
<tr>
<td>5</td>
<td>UNDELIVERED</td>
</tr>
</tbody>
</table>
<p><code>0</code>/<code>3</code>/<code>5</code> = неудачная попытка списания. <code>4</code> = подтверждённое успешное списание. <code>1</code>/<code>2</code> — промежуточные статусы, не финальные.</p>
<h2>MO (mobile-originated) коллбэк — MediaPayPlus → мы</h2>
<p>Отправляется, когда подписчик пишет SMS на шорткод. Асинхронный GET/POST на наш MO URL (роуты <code>/sub/notification</code>, <code>/cz/mo/report</code> → <code>ReportService::notification</code>). Обязателен ответ <code>200 OK</code> с телом <code>"OK"</code>.</p>
<table>
<thead>
<tr>
<th>Параметр</th>
<th>Тип</th>
<th>Заметки</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>msisdn</code></td>
<td>long</td>
<td></td>
</tr>
<tr>
<td><code>mnc</code></td>
<td>int</td>
<td>Код мобильной сети (Mobile Network Code)</td>
</tr>
<tr>
<td><code>message</code></td>
<td>string</td>
<td>Ключевое слово, введённое подписчиком — сравнивается с <code>config('mediapayplus.keywords')</code> (<code>optin</code> / <code>optout</code>)</td>
</tr>
<tr>
<td><code>sessionId</code></td>
<td>string, опционально</td>
<td></td>
</tr>
</tbody>
</table>
<h2>Бизнес-правило: фолбэк по тарифу</h2>
<p>Если списание по основному тарифу (2.29, <code>default_shortcode</code> 19999) не удалось (DN <code>status</code> 0/3/5), делается <strong>одна</strong> повторная попытка по резервному, более низкому тарифу (0.57, шорткод 19000). Реализовано в <code>SubscribeService::smsDeliveryAction</code> — факт попытки фолбэка фиксируется сразу после отправки (независимо от того, успешна ли сама повторная попытка), поэтому сессия никогда не повторяется больше одного раза, даже при дублирующихся/повторных DN.</p>