<h1>Документация gr_grsvc</h1>
<p>Документация для греческого premium-SMS сервиса подписки &quot;GR 54999 AI&quot; (интеграция биллинга SMS через MediaPayPlus).</p>
<h2>Страницы</h2>
<ul>
<li><a href="{{ url('/docs/api-reference') }}">Справочник API</a> &mdash; собственная входящая API-поверхность этого проекта (27 роутов), задокументированная на основе <code>routes/api.php</code>/<code>routes/web.php</code>, контроллеров/сервисов и реального захваченного трафика.</li>
<li><a href="{{ url('/docs/mediapayplus-api') }}">MediaPayPlus (API вендора)</a> &mdash; исходящий вызов <code>/sendMessage</code> и форматы DN/MO-коллбэков, которые MediaPayPlus присылает нам, согласно <a href="https://developer.mediapayplus.com/<vendor-doc-id>">интеграционному гайду вендора</a>, сверенные с реально наблюдаемым трафиком.</li>
</ul>
<h2>Сопутствующая коллекция Postman</h2>
<p>Коллекция Postman с именем <code>gr_grsvc</code> дублирует справочник API рабочими запросами, сохранёнными примерами ответов и <code>pm.test</code>-скриптами.</p>
