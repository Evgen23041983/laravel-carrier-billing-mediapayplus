<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') &mdash; gr_grsvc docs</title>
<style>
:root {
  --bg: #ffffff;
  --bg-alt: #f6f8fa;
  --fg: #1b1f24;
  --fg-muted: #57606a;
  --border: #d0d7de;
  --accent: #0969da;
  --code-bg: #f6f8fa;
  --warn-bg: #fff8c5;
  --warn-border: #d4a72c;
  --nav-bg: #f6f8fa;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #0d1117;
    --bg-alt: #161b22;
    --fg: #e6edf3;
    --fg-muted: #9198a1;
    --border: #30363d;
    --accent: #4493f8;
    --code-bg: #161b22;
    --warn-bg: #3b2f00;
    --warn-border: #9e6a03;
    --nav-bg: #161b22;
  }
}
* { box-sizing: border-box; }
html, body {
  margin: 0; padding: 0;
  background: var(--bg); color: var(--fg);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
  line-height: 1.6;
}
.layout { display: flex; min-height: 100vh; }
nav.sidebar {
  flex: 0 0 240px;
  background: var(--nav-bg);
  border-right: 1px solid var(--border);
  padding: 24px 16px;
  position: sticky; top: 0; align-self: flex-start;
  height: 100vh; overflow-y: auto;
}
nav.sidebar .brand {
  font-weight: 700; font-size: 15px; margin-bottom: 20px;
  display: block; color: var(--fg); text-decoration: none;
}
nav.sidebar a {
  display: block; padding: 6px 10px; border-radius: 6px;
  color: var(--fg-muted); text-decoration: none; font-size: 13.5px; margin-bottom: 2px;
}
nav.sidebar a:hover { background: var(--bg); color: var(--fg); }
nav.sidebar a.active { background: var(--bg); color: var(--accent); font-weight: 600; }
nav.sidebar .section-label {
  font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em;
  color: var(--fg-muted); margin: 18px 0 6px 10px;
}
main { flex: 1; min-width: 0; padding: 40px 48px 80px; max-width: 900px; }
h1, h2, h3, h4 { line-height: 1.3; scroll-margin-top: 20px; }
h1 { font-size: 28px; border-bottom: 1px solid var(--border); padding-bottom: 12px; margin-bottom: 20px; }
h2 { font-size: 21px; margin-top: 40px; padding-top: 8px; border-top: 1px solid var(--border); }
h2:first-of-type { border-top: none; }
h3 { font-size: 17px; margin-top: 28px; }
p { color: var(--fg); }
a { color: var(--accent); }
code {
  background: var(--code-bg); border: 1px solid var(--border); border-radius: 4px;
  padding: 1px 5px; font-family: ui-monospace, SFMono-Regular, "SF Mono", Menlo, Consolas, monospace;
  font-size: 0.88em;
}
pre { background: var(--code-bg); border: 1px solid var(--border); border-radius: 8px; padding: 14px 16px; overflow-x: auto; }
pre code { background: none; border: none; padding: 0; font-size: 0.85em; }
table { border-collapse: collapse; width: 100%; margin: 16px 0; font-size: 14px; display: block; overflow-x: auto; }
th, td { border: 1px solid var(--border); padding: 8px 12px; text-align: left; vertical-align: top; }
th { background: var(--bg-alt); font-weight: 600; }
tr:nth-child(even) td { background: var(--bg-alt); }
blockquote {
  border-left: 3px solid var(--warn-border); background: var(--warn-bg);
  margin: 16px 0; padding: 10px 16px; border-radius: 0 6px 6px 0;
}
blockquote p { margin: 4px 0; }
hr { border: none; border-top: 1px solid var(--border); margin: 32px 0; }
ul, ol { padding-left: 24px; }
@media (max-width: 800px) {
  .layout { flex-direction: column; }
  nav.sidebar { position: static; height: auto; width: 100%; border-right: none; border-bottom: 1px solid var(--border); }
  main { padding: 24px; max-width: 100%; }
}
</style>
</head>
<body>
<div class="layout">
<nav class="sidebar">
<a class="brand" href="{{ url('/docs') }}">gr_grsvc docs</a>
<div class="section-label">Страницы</div>
<a href="{{ url('/docs') }}" class="{{ request()->is('docs') ? 'active' : '' }}">Обзор</a>
<a href="{{ url('/docs/api-reference') }}" class="{{ request()->is('docs/api-reference') ? 'active' : '' }}">Справочник API</a>
<a href="{{ url('/docs/mediapayplus-api') }}" class="{{ request()->is('docs/mediapayplus-api') ? 'active' : '' }}">MediaPayPlus (API вендора)</a>
</nav>
<main>
@yield('content')
</main>
</div>
</body>
</html>
