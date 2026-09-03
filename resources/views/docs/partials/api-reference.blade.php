<h1>API Reference — gr_grsvc (Греция / "GR 54999 AI")</h1>
<p>Внутренняя API-поверхность этого Laravel-приложения, задокументированная на основе <code>routes/api.php</code> / <code>routes/web.php</code>, контроллеров/сервисов и реального трафика, захваченного в <code>storage/logs/custom/sub/2026/07/*.log</code>. Про контракт вендора MediaPayPlus (исходящий вызов <code>/sendMessage</code> и форматы DN/MO-коллбэков, которые MediaPayPlus присылает нам) — см. <a href="{{ url('/docs/mediapayplus-api') }}"><code>mediapayplus-api.md</code></a>.</p>
<p>Коллекция Postman (<code>gr_grsvc</code>, в командном "My Workspace") дублирует этот документ рабочими запросами, сохранёнными примерами ответов и <code>pm.test</code>-скриптами.</p>
<p>Базовый URL везде: <code>https://core.grsvc.example</code>.</p>
<h2>Флоу подписки</h2>
<ol>
<li><strong><code>POST /api/confirm-mo-generation</code></strong> (старый путь <code>/api/confirm-pin-generation</code> работает как алиас) — лендинг отправляет MSISDN посетителя. Бэкенд определяет оператора через TMT и создаёт запись в <code>session_click_ids</code>. Несмотря на название, никакой PIN/OTP на самом деле не отправляется.</li>
<li><strong><code>POST /api/sub/notification</code></strong> — MO-коллбэк MediaPayPlus. Подписчик отправляет SMS на шорткод; <code>AI</code> = opt-in (списывается первый платный MT, тариф 2.29 / шорткод 19999), <code>STOP</code> = opt-out.</li>
<li><strong><code>POST /api/sub/delivery</code></strong> — DN-коллбэк MediaPayPlus. Фиксирует статус доставки/списания; при неудаче основного тарифа делает одну повторную попытку по резервному тарифу (0.57 / шорткод 19000).</li>
<li><strong><code>GET /api/rebill</code></strong> — ежедневная cron-точка входа, дозаряжает подписчиков, чей последний платёж был не сегодня, тем же путём платного MT. Окно биллинга — 14 дней, открывается заново каждый месяц в день подписки (не разовый кап навсегда).</li>
</ol>
<h2>Известные баги (найдены при написании этой документации)</h2>
<ul>
<li><strong><code>ReportService.php</code></strong> не хватало <code>use Illuminate\Support\Facades\Http;</code>, из-за чего любой opt-in с разрешимым <code>click_id</code> (то есть ветка постбэка партнёру) падал с фатальной ошибкой <code>Class "App\Services\sub\Http" not found</code>. <strong>Исправлено</strong> — см. <code>app/Services/sub/ReportService.php</code>.</li>
</ul>
<p><code>/api/confirm-pin-verification</code>, <code>/api/sendCloseSubscriptionRequest</code> и <code>/api/antifraudGetJs</code> раньше вели на методы <code>PinSubscribeController</code> (<code>checkPin</code>, <code>sendCloseSubscriptionRequest</code>, <code>antifraudGetJs</code>), которые никогда не были реализованы в <code>PinSubscribeService</code> и падали с 500 в рантайме. Эти роуты с тех пор удалены из <code>routes/api.php</code> / контроллера, поэтому убраны и из этого документа.</p>
<h2>Покрытие тестами</h2>
<table>
<thead>
<tr>
<th>Набор</th>
<th>Область</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>tests/Feature/Sub/ConfirmPinGenerationTest.php</code></td>
<td><code>/api/confirm-mo-generation</code> по HTTP — известный номер, блокировка, уже подписан, отсутствующие параметры, плюс тест на алиас <code>/api/confirm-pin-generation</code></td>
</tr>
<tr>
<td><code>tests/Feature/Sub/NotificationTest.php</code></td>
<td><code>/api/sub/notification</code> по HTTP — opt-in, opt-out, неизвестная сессия</td>
</tr>
<tr>
<td><code>tests/Feature/Sub/DeliveryTest.php</code></td>
<td><code>/api/sub/delivery</code> по HTTP — доставлено, ошибка списания (фолбэк), фолбэк уже использован</td>
</tr>
<tr>
<td><code>tests/Feature/Sub/RebillTest.php</code></td>
<td><code>/api/rebill</code> по HTTP — только guard-clauses (см. докблок файла: путь отправки использует сырой <code>curl_exec</code> в <code>AddLinkFromApiNew</code>, который нельзя перехватить <code>Http::fake()</code>)</td>
</tr>
<tr>
<td><code>tests/Unit/Services/sub/PinSubscribeServiceTest.php</code></td>
<td>Прямой вызов <code>PinSubscribeService::addNumber()</code>, репозитории замоканы</td>
</tr>
<tr>
<td><code>tests/Unit/Services/sub/ReportServiceTest.php</code></td>
<td>Прямой вызов <code>ReportService::notification()</code>, репозитории + <code>MediaPayPlusApi</code> замоканы</td>
</tr>
</tbody>
</table>
<p>Оба файла <code>tests/Unit/Services/sub/*</code> переписаны с нуля под текущую реализацию MediaPayPlus — предыдущие версии тестировали уже удалённый IDEX-агрегаторный флоу (<code>idexCallback</code>, <code>checkPin</code>, <code>sendCloseSubscriptionRequest</code>) и больше не соответствовали коду.</p>
<hr />
<h2>Subscription Flow &amp; Callbacks</h2>
<h3><code>POST /api/confirm-mo-generation</code></h3>
<p><code>PinSubscribeController::addNumber</code>. Middleware <code>add.number</code> подставляет значения по умолчанию для <code>clickid</code>/<code>userip</code>/<code>url</code>, если они отсутствуют. Старый путь <code>/api/confirm-pin-generation</code> зарегистрирован как алиас на тот же роут.</p>
<p><strong>Запрос</strong></p>
<pre><code class="language-json">{
  &quot;msisdn&quot;: &quot;306900000001&quot;,
  &quot;clickid&quot;: &quot;test&quot;,
  &quot;service&quot;: &quot;grsvc&quot;,
  &quot;userip&quot;: &quot;203.0.113.30&quot;,
  &quot;url&quot;: &quot;https://landings.example/...&quot;
}
</code></pre>
<p>Обязательные поля: <code>msisdn</code>, <code>service</code>.</p>
<p><strong>Ответ</strong> (всегда HTTP 200, кроме случая ошибки валидации — тогда 400)</p>
<pre><code class="language-json">{
  &quot;status&quot;: 200,
  &quot;operatorResult&quot;: {&quot;status&quot;: 200, &quot;statusText&quot;: &quot;Success&quot;, &quot;nwc&quot;: &quot;20210&quot;, &quot;operatorName&quot;: &quot;Wind Hellas Telecommunications&quot;},
  &quot;sendDataResult&quot;: {&quot;status&quot;: 200, &quot;statusText&quot;: &quot;operator detected&quot;},
  &quot;serviceConfiguration&quot;: {&quot;status&quot;: 200, &quot;statusText&quot;: &quot;service name grsvc&quot;}
}
</code></pre>
<p>Пример выше — реальная запись, взятая дословно из <code>storage/logs/custom/sub/2026/07/smsAuthorize.log</code> для msisdn <code>306900000001</code> (Wind Hellas). Коды <code>status</code>/<code>sendDataResult.status</code> соответствуют <code>App\Enums\StatusEnum</code>: <code>200</code> успех, <code>400</code> ошибка, <code>403</code> заблокирован, <code>420</code> уже подписан, <code>1004</code> сервис не найден.</p>
<h3><code>POST /api/sub/notification</code></h3>
<p><code>ReportController::notification</code>. Middleware <code>mo.notification</code> (<code>NormalizesMoNotification</code>) нормализует <code>msisdn</code>/<code>mnc</code>/<code>message</code>.</p>
<p><strong>Запрос</strong> (реальный пример, <code>storage/logs/custom/sub/2026/07/notification.log</code>)</p>
<pre><code class="language-json">{&quot;msisdn&quot;: 306900000002, &quot;mnc&quot;: 1, &quot;message&quot;: &quot;AI&quot;}
</code></pre>
<p><code>message</code> сравнивается с <code>config('mediapayplus.keywords')</code>: <code>AI</code> = opt-in, <code>STOP</code> = opt-out. Любое другое значение / отсутствие сессии / отсутствие сервиса молча ничего не делает.</p>
<p><strong>Ответ</strong>: всегда простой текст <code>OK</code>, HTTP 200.</p>
<h3><code>POST /api/sub/delivery</code></h3>
<p><code>SubscribeController::smsDeliveryAction</code>. Middleware <code>mo.delivery</code> (<code>NormalizesMoDelivery</code>) приводит <code>status</code> к int.</p>
<p><strong>Запрос</strong> (реальный пример, <code>storage/logs/custom/sub/2026/07/subscribeDelivery.log</code>)</p>
<pre><code class="language-json">{&quot;msisdn&quot;: 306900000001, &quot;messageId&quot;: &quot;7b434fe9-dafe-468b-9edd-5da61e10af48&quot;, &quot;referenceId&quot;: &quot;GRqrr8UlVqIy260708test2&quot;, &quot;status&quot;: 4}
</code></pre>
<p><code>status</code>: <code>0</code>=ERROR, <code>1</code>=ACCEPTED, <code>2</code>=PROCESSED, <code>3</code>=REJECTED, <code>4</code>=DELIVERED, <code>5</code>=UNDELIVERED. <code>0</code>/<code>3</code>/<code>5</code> запускают <strong>одноразовую</strong> повторную отправку по резервному тарифу (0.57 / шорткод 19000); вторая неудача повторно не обрабатывается.</p>
<p><strong>Ответ</strong>: всегда простой текст <code>OK</code>, HTTP 200.</p>
<h3><code>GET /api/rebill</code></h3>
<p><code>RebillController::smsRebill</code>. Без параметров, без авторизации. Запускается ежедневно по cron; из выборки исключаются подписчики вне текущего 14-дневного окна (окно повторяется ежемесячно с дня подписки).</p>
<p><strong>Ответ</strong>: всегда <code>{"code": "SUCCESS"}</code> — ошибки по отдельным подписчикам (нет шаблона ребилла, сервис/оператор не найден, неудачная отправка MediaPayPlus) только логируются, наружу не выводятся. Реальный пример ошибки из <code>storage/logs/custom/sub/2026/07/rebill.log</code>: <code>{"status":0,"errorCode":"10001","errorMessage":"Invalid service id"}</code>.</p>
<hr />
<h2>Click ID Tracking</h2>
<table>
<thead>
<tr>
<th>Роут</th>
<th>Метод контроллера</th>
<th>Заметки</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>POST /api/addData</code></td>
<td><code>ClickIdController::insertClickID</code></td>
<td>Правила валидации в <code>ClickIdRequest::validateClickIDGet()</code> полностью закомментированы — ничего не проверяется. Показанные названия полей — то, что описывают (отключённые) правила: <code>core_click_id</code>, <code>binom_click_id</code>, <code>aff_click_id</code>, <code>affiliate_id</code>, <code>pid</code>, <code>company_id</code>, <code>sub1</code>–<code>sub5</code>.</td>
</tr>
<tr>
<td><code>POST /api/addDataWRAPI</code></td>
<td><code>ClickIdController::insertClickIdAPI</code></td>
<td>Аналогичная ситуация; поля: <code>partnerId</code>, <code>affiliateId</code>, <code>platformLpId</code>, <code>coreClickId</code>, <code>affiliateClickId</code>, <code>sub2</code>, <code>sub3</code>, <code>serviceName</code>, <code>subscriptionType</code>, <code>binomClickId</code>.</td>
</tr>
<tr>
<td><code>GET /api/insertClickLogTemp</code></td>
<td><code>ClickIdController::insertClickLogTemp</code></td>
<td>Без параметров.</td>
</tr>
<tr>
<td><code>GET /api/delClickLog</code></td>
<td><code>ClickIdController::delClickLog</code></td>
<td>Формальной валидации нет; точные ожидаемые параметры по одному коду не ясны.</td>
</tr>
</tbody>
</table>
<h2>Check Data</h2>
<table>
<thead>
<tr>
<th>Роут</th>
<th>Метод контроллера</th>
<th>Обязательные поля</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>POST /api/checkMsisdn</code></td>
<td><code>CheckDataController::checkMsisdn</code></td>
<td><code>number</code></td>
</tr>
<tr>
<td><code>POST /api/checkUnqId</code></td>
<td><code>CheckDataController::checkUniqueId</code></td>
<td>Заголовок <code>api-key</code>; валидация тела отключена (предполагаемое поле: <code>uniqueid</code>)</td>
</tr>
<tr>
<td><code>POST /api/addBlackList</code></td>
<td><code>CheckDataController::addBlackList</code></td>
<td><code>number</code></td>
</tr>
<tr>
<td><code>POST /api/events</code></td>
<td><code>CheckDataController::insertEvents</code></td>
<td><code>pub_id</code>, <code>partner_id</code>, <code>event_type</code>, <code>company</code>, <code>os</code> (отправляется в <code>insertEventJob</code>)</td>
</tr>
<tr>
<td><code>POST /api/updateDataWR</code></td>
<td><code>CheckDataController::updateClickButton</code></td>
<td><code>clickId</code>, <code>partnerClickId</code> (оба опциональны)</td>
</tr>
<tr>
<td><code>POST /api/blockNumber</code></td>
<td><code>CheckDataController::blockNumber</code></td>
<td><code>number</code>, <code>is_user_active</code>, <code>type_sub</code> (заносит в чёрный список, если <code>type_sub === 'onetime'</code>)</td>
</tr>
</tbody>
</table>
<h2>Admin / Statistics</h2>
<p>Все, кроме <code>admin-raw-csv</code> и <code>getLookupData</code>, требуют заголовок <code>api-key</code> (middleware <code>api.key</code>, проверяется через <code>App\Http\Middleware\checkData</code>).</p>
<table>
<thead>
<tr>
<th>Роут</th>
<th>Метод контроллера</th>
<th>Обязательные поля</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>POST /api/checkNumber</code></td>
<td><code>StatasticController::checkApiNumber</code></td>
<td><code>msisdn</code></td>
</tr>
<tr>
<td><code>POST /api/raw</code></td>
<td><code>StatasticController::getRawDataAPI</code></td>
<td><code>date_start</code>, <code>date_end</code></td>
</tr>
<tr>
<td><code>POST /api/rawAdmin</code></td>
<td><code>StatasticController::getRawDataAPIAdmin</code></td>
<td><code>date_start</code>, <code>date_end</code></td>
</tr>
<tr>
<td><code>POST /api/getRawDataAPI</code></td>
<td><code>StatasticController::getRawDataAPIAction</code></td>
<td><code>date_start</code>, <code>date_end</code> (читаются напрямую, без формальной валидации)</td>
</tr>
<tr>
<td><code>POST /api/admin-raw-csv</code></td>
<td><code>StatasticController::getRawDataAPICSV</code></td>
<td><code>start</code>, <code>end</code>; опционально <code>subscription_type</code>, <code>partner_ids[]</code>, <code>affiliate_ids[]</code>, <code>service_names[]</code>, <code>operator_codes[]</code>, <code>partner_names[]</code>, <code>offer_names[]</code></td>
</tr>
<tr>
<td><code>POST /api/getLookupData</code></td>
<td><code>StatasticController::getLookupData</code></td>
<td><code>date_start</code>, <code>date_end</code>; опционально <code>partner_ids[]</code>, <code>affiliate_ids[]</code>, <code>group_by[]</code></td>
</tr>
<tr>
<td><code>POST /api/report-data</code></td>
<td><code>StatasticController::getReportDailyData</code></td>
<td><code>start</code>, <code>end</code>; опциональные фильтры-массивы</td>
</tr>
<tr>
<td><code>POST /api/report-rebills</code></td>
<td><code>StatasticController::getReportDataWithRebills</code></td>
<td><code>start</code>, <code>end</code>; опциональные фильтры-массивы</td>
</tr>
</tbody>
</table>
<h2>Misc / Legacy</h2>
<table>
<thead>
<tr>
<th>Роут</th>
<th>Заметки</th>
</tr>
</thead>
<tbody>
<tr>
<td><code>GET /api/user</code></td>
<td>Дефолтный scaffold-роут Laravel/Sanctum (<code>auth:sanctum</code>), к этому сервису отношения не имеет.</td>
</tr>
<tr>
<td><code>GET /api/test</code></td>
<td><code>TestController::test</code> — dev/debug-эндпоинт, делает <code>dd()</code> разницы двух захардкоженных массивов телефонных номеров. Не для продакшена.</td>
</tr>
<tr>
<td><code>GET /</code></td>
<td>Возвращает простую строку <code>ok</code> (health check).</td>
</tr>
<tr>
<td><code>POST /cz/mo</code></td>
<td>То же самое, что <code>/api/sub/delivery</code>, но без префикса <code>/api</code> и без middleware <code>NormalizesMoDelivery</code>. Похоже на остаток от шаблона другой страны — стоит проверить, используется ли ещё.</td>
</tr>
<tr>
<td><code>POST /cz/mo/report</code></td>
<td>То же самое, что <code>/api/sub/notification</code>, та же оговорка.</td>
</tr>
</tbody>
</table>