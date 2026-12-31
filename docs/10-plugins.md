# Плагины

Плагин — папка `public_html/plugins/{id}/` рядом с `core/`. Она принадлежит сайту, как `themes/` и `content/`: self-update заменяет только `core/` и не трогает ни `plugins/`, ни данные плагинов.

**Установка** — распаковать архив плагина в `plugins/` (в архиве — папка `{id}/` с `plugin.json`). **Плагин в папке = включён.** Удаление — удалить папку `plugins/{id}/`; данные в `plugins-data/{id}/` остаются.

Невалидные и несовместимые плагины не загружаются. Список всех плагинов с причинами (версия, совместимость с ядром, запись в папку данных, конфликты префиксов) — на странице **Система**. Там же — проверка и установка обновлений плагинов из GitHub Releases (см. «Обновление плагинов»); новые плагины по-прежнему ставятся вручную.

Пример — [`examples/plugins/hello/`](examples/plugins/hello/): страница в админке, JSON API с CSRF, полноэкранный режим, публичная страница `/hello/`. Для пробы скопируйте папку в `public_html/plugins/hello/`.

## Структура

```text
public_html/
├── core/
├── plugins/                 ← код плагинов (закрыт от HTTP)
│   ├── .htaccess            ← создаёт ядро: Require all denied
│   └── hello/
│       ├── plugin.json      ← манифест
│       ├── plugin.php       ← точка входа (entry)
│       ├── lib/Hello/…      ← классы (autoload)
│       ├── templates/…      ← PHP-шаблоны плагина
│       └── assets/…         ← статика → /plugins-assets/hello/…
└── plugins-data/            ← данные плагинов (закрыто от HTTP)
    ├── .htaccess            ← создаёт ядро
    └── hello/
        ├── .plugin-state.json   ← установленная версия
        └── …
```

Пути задаются в `config/site.php`: `plugins_path`, `plugin_data_path` (по умолчанию `public_html/plugins` и `public_html/plugins-data`; в старых `site.php` ключей нет — действуют значения по умолчанию из bootstrap).

**Миграция с `plugin-data/`.** Если на сайте уже есть старый каталог, переименуйте его и обновите конфиг (ключ `plugin_data_path` не меняется — только значение):

```bash
mv public_html/plugin-data public_html/plugins-data
```

В `config/site.php` укажите `'plugin_data_path' => $sitePath . '/plugins-data'`. В корневом `.htaccess` добавьте `RedirectMatch 403 ^/plugins-data/` (старое правило для `/plugin-data/` можно оставить). Self-update ядра каталог и `site.php` сам не переименовывает.


## plugin.json

```json
{
    "id": "hello",
    "name": "Hello — пример плагина",
    "version": "1.0.0",
    "core": ">=0.5.0",
    "entry": "plugin.php",
    "description": "Необязательное описание",
    "admin": { "menu": "Hello" },
    "public": { "prefix": "hello" },
    "autoload": { "Hello\\": "lib/Hello" },
    "provides": [],
    "hooks": []
}
```

| Поле | Обязательное | Правила |
|------|--------------|---------|
| `id` | да | `^[a-z0-9-]+$`, совпадает с именем папки |
| `name` | да | строка до 100 символов |
| `version` | да | `X.Y.Z` (допускается `-beta.1`, `+build`) |
| `core` | да | ограничение версии ядра: `^0.3`, `~0.3.1`, `>=0.3.0 <0.4.0`, `0.3.0`, `*` |
| `entry` | нет | `.php` внутри плагина, по умолчанию `plugin.php` |
| `admin.menu` | нет | подпись пункта меню админки (до 40 символов) → `/admin-panel/plugins/{id}` |
| `public.prefix` | нет | первый сегмент URL сайта, который занимает плагин (`^[a-z0-9-]+$`) |
| `autoload` | нет | PSR-4: `{"Namespace\\": "папка/"}` внутри плагина |
| `provides` | нет | службы для других плагинов: `["locale"]` (имена `^[a-z0-9-]+$`), см. «Службы» |
| `hooks` | нет | хуки сайта, на которые плагин подписывается: `request`, `url`, `menu`, `head`, `output` ([11-locale.md](11-locale.md)), `sitemap`, `robots`, `llms` (с 0.7.0, [13-seo.md](13-seo.md)) |
| `submission_forms` | нет | ровно `true`, если точка входа вызывает `submissions()->registerForm()`. Иначе ядро не загружает плагин на странице «Заявки» |
| `page_fields` | нет | ровно `true`, если точка входа вызывает `registerPageField()` / `registerPagePanel()`. Иначе ядро не загружает плагин в редакторе страницы |
| `repository` | нет | GitHub-репозиторий релизов плагина: `"owner/repo"` (или `https://github.com/owner/repo`), см. «Обновление плагинов» |

`^0.3` означает `>=0.3.0 <0.4.0` (для `0.x` минорная версия считается несовместимой), `^1.2` — `>=1.2.0 <2.0.0`. Поэтому плагины с `"core": "^0.3"` на ядре 0.4 не загружаются: API 0.3 в 0.4 сохранён, поднимите ограничение до `">=0.3.0 <0.5.0"` или `"^0.4"`. Так же и с 0.5: плагин с `"^0.4"` на ядре 0.5 не загрузится — API 0.4 сохранён, укажите `"^0.5"` (или `">=0.4.0 <0.6.0"`, если плагин не использует новые методы 0.5). `registerForm()` добавлен в 0.7.0: старые плагины с `">=0.5.0"` продолжают загружаться, плагин со столбцами указывает `">=0.7.0"`. `^0.6` на 0.7.0 не подойдёт. Плагин без `registerForm()` по-прежнему пишет заявки через `create()`/`markMail()`; вкладка берётся из каталога `submissions/{id}/` со столбцами дата, почта и «Открыть».

Зарезервированные префиксы: `admin-panel`, `api`, `core`, `themes`, `content`, `config`, `cache`, `submissions`, `plugins`, `plugins-data`, `plugin-data`, `plugins-assets`, `media`, `index.php`. Сегмент статики — константа `PluginManager::ASSETS_PREFIX`.

Конфликты:

- два плагина с одним префиксом — загружается первый по алфавиту, второй получает ошибку, первый — предупреждение;
- префикс совпадает со страницей `content/{prefix}.md` или папкой `content/{prefix}/` — плагин важнее, страница перекрыта (предупреждение на «Системе»);
- два плагина объявили одну службу в `provides` — служба за первым по алфавиту, второй получает предупреждение.

## Точка входа

Файл `entry` возвращает функцию, которой ядро передаёт `PluginContext`:

```php
<?php

return static function (PluginContext $plugin): void {
    $plugin->onInstall(static function (?string $from, string $to, PluginContext $plugin): void {
        // первая установка: $from === null; обновление: '1.0.0' → '1.1.0'
    });

    $plugin->adminRoute('GET', '/', static function (PluginRequest $request, PluginContext $plugin): void {
        $plugin->render('admin', ['items' => $plugin->readJson('items.json', [])], ['title' => 'Мой плагин']);
    });

    $plugin->adminRoute('PUT', '/api/items/{id}', static function (PluginRequest $request, PluginContext $plugin): void {
        $plugin->writeJson('items/' . $request->param('id') . '.json', $request->json() ?? []);
        $plugin->json(['ok' => true]);
    });

    $plugin->publicRoute('GET', '/', static function (PluginRequest $request, PluginContext $plugin): void {
        $plugin->renderPublic('page', [], ['title' => 'Страница плагина', 'template' => 'landing']);
    });
};
```

Классы объявляйте в autoload-папке, а не в точке входа: ядро может подключить entry больше одного раза за процесс.

Код плагина выполняется только когда он нужен: запрос к `/admin-panel/plugins/{id}/…` или к публичному префиксу `/{prefix}/…`, обращение к его службе (`provides`), срабатывание объявленного им хука (`hooks`; например, `request` — на каждой публичной странице), открытие **Заявок**, если в `plugin.json` стоит `"submission_forms": true`, открытие **редактора страницы**, если стоит `"page_fields": true`, и открытие страницы **Система** (там загружаются все валидные плагины, чтобы показать ошибки загрузки и install-хуков). Остальные плагины на странице не загружаются — ядро только читает их `plugin.json`.

## Маршруты

| Метод | URL |
|-------|-----|
| `adminRoute($method, $pattern, $handler)` | `/admin-panel/plugins/{id}{pattern}` — только после входа |
| `publicRoute($method, $pattern, $handler, $options)` | `/{prefix}{pattern}` — нужен `public.prefix` |

- Методы: `GET` (обслуживает и `HEAD`), `POST`, `PUT`, `PATCH`, `DELETE`. Нет маршрута — 404, другой метод — 405 с `Allow`.
- Шаблон: `/`, `/items/{id}`, `/files/{path*}`. `{name}` — один сегмент `[A-Za-z0-9_.-]` (URL-кодирование допускается, `/` и `..` нет); `{name*}` — относительный путь без `..` и скрытых сегментов.
- Обработчик: `function (PluginRequest $request, PluginContext $plugin): void`.
- **CSRF.** В админке ядро проверяет токен на всех `POST`/`PUT`/`PATCH`/`DELETE` до вызова плагина — поле `_csrf` или заголовок `X-CSRF-Token` (`$plugin->csrfToken()`). Отключить нельзя. Неверный токен — `CsrfException`, `AdminRouter::dispatchAdmin()` отвечает `403` с текстом `CSRF validation failed` (запрос не обрывается `exit`, поэтому проверяется в тестах без отдельного процесса). На сайте проверка тоже включена по умолчанию (ответ `403` JSON); для конкретного маршрута: `publicRoute('POST', '/hook', $fn, ['csrf' => false])`.
- Исключение в обработчике: админка — 500 с текстом ошибки (JSON, если клиент шлёт `Accept`/`Content-Type: application/json`); сайт — общая страница 500, текст в `error_log`.

## PluginRequest

| Метод | Что возвращает |
|-------|----------------|
| `$request->method`, `$request->path`, `$request->params` | метод, путь относительно плагина, параметры шаблона |
| `param($name)` | параметр шаблона |
| `query($name, $default)` / `input($name, $default)` / `allInput()` | `$_GET` / `$_POST` |
| `file($name)` | элемент `$_FILES` или `null` |
| `header($name)` | заголовок запроса |
| `body()` / `json()` | сырое тело / JSON-массив или `null` |
| `wantsJson()`, `csrfToken()` | клиент ждёт JSON; токен из `X-CSRF-Token` или `_csrf` |

## PluginContext

**Сведения:** `id()`, `name()`, `version()`, `manifest()`, `dir()` (код плагина), `dataDir()` (`plugins-data/{id}`, создаётся ядром; путь из `plugin_data_path`), `prefix()`, `coreVersion()`, `config($key)`, `path('content_path' | 'themes_path' | 'site_path' | …)`, `isAdmin()`.

**URL:** `adminUrl('/api/x')`, `publicUrl('/x', $locale = null)`, `assetUrl('app.js')` → `/plugins-assets/{id}/app.js?v={version}`. На публичных страницах `publicUrl()` проходит через фильтр `url`; в админке — без изменений.

**Служебный путь:** `isSystemPath($path): bool` — `true`, если путь служебный для ядра, `false` для обычной страницы. То же делает статический `Router::isSystemPath(string $path): bool`; метод контекста вызывает его.

Аргумент — локальный путь от корня (`/about`, `/media/a.png`). Query (`?…`) и fragment (`#…`) отбрасываются. Строка без ведущего `/` или с `//` служебным путём не считается: метод не разбирает внешние, якорные и протокольные ссылки.

`true`, если первый сегмент входит в зарезервированные префиксы (`admin-panel`, в том числе `/admin-panel/login`; `api`; `core`, в том числе `/core/assets/…`; `themes`; `content`; `config`; `cache`; `submissions`; `plugins`; `plugins-data`; `plugin-data`; `plugins-assets`; `media`; `index.php`) либо путь точно совпадает с корневым служебным файлом:

- `/sitemap.xml`, `/robots.txt`, `/llms.txt` (`SeoFiles::PATHS`);
- `/favicon.ico`, `/favicon.svg`, `/favicon.png`, `/apple-touch-icon.png`, `/apple-touch-icon-precomposed.png` (`Router::SYSTEM_FILES`) — ядро отдаёт их из `themes/{активная тема}/assets/icons/` (имя файла совпадает с путём); если файла в теме нет — из корня сайта; иначе короткий текстовый 404. Кеш: сутки, с ETag. Плагин эти пути занять не может.

`/`, `/about`, `/hello/` — `false`. Старый `/plugin-assets/…` служебным путём не является и ядром не обслуживается.

**Язык** ([11-locale.md](11-locale.md)): `locale()` — язык запроса, `defaultLocale()`, `locales()`, `localized(['ru' => …, 'en' => …])` — значение для текущего языка с откатом на основной, затем на первое непустое (то же, что `SiteLocale::localized()`). Без службы `locale` язык всегда `ru`.

**Службы:** `provide('locale', $object)` — в точке входа, имя должно быть в `provides`; `service('locale')` — объект или `null`, если службы нет. Языковая служба регистрируется под именем `locale` (`SiteLocale::SERVICE`) и реализует `LocaleProvider`. Владелец службы загружается при первом обращении, поэтому порядок загрузки не важен; вызывайте `service()` в обработчиках, а не в точке входа.

**Хуки сайта:** `on('request', fn (SiteRequest $r))` и `filter('url' | 'menu' | 'head' | 'output' | 'sitemap' | 'robots' | 'llms', fn ($value, array $context))` — только публичная часть, имя хука должно быть в `hooks`. Описание — [11-locale.md](11-locale.md), фильтры служебных файлов — [13-seo.md](13-seo.md).

**Ответы:**

| Метод | Назначение |
|-------|------------|
| `render($template, $data, $options)` | `templates/{template}.php` плагина внутри layout админки. Опции: `title`, `fullscreen` (рабочая область на всё окно под шапкой админки — для редакторов), `styles`, `scripts` (URL для `<head>`, только свой сайт; с 0.4 подключаются **до** Alpine.js), `scripts_after_alpine` (после Alpine.js, как `scripts` в 0.3), `status` |
| `renderPublic($template, $data, $options)` | шаблон плагина внутри шаблона **активной темы** (шапка, меню, подвал): HTML попадает в `$blocks['content']`. Опции: `title`, `description`, `og_*`, `template` (шаблон темы, по умолчанию `default`), `hero`, `menu_location`, `scripts` (`/plugins-assets/...js`, в конце страницы), `styles` (CSS в `<head>`), `head_scripts` (JS в `<head>`, до Alpine.js темы), `alternates` (hreflang: `true` — все языки сайта по тому же пути, `['en' => '/en/…']` — явно), `status`, `vars` (в шаблоне темы — `$pluginVars`). Inline-edit на таких страницах выключен. `styles` и `head_scripts` выводит `includes/views/site-chrome.php` — его подключают все темы |
| `partial($template, $data)` | шаблон плагина в строку |
| `json($data, $status)`, `jsonError($message, $status)` | JSON-ответ (`Cache-Control: no-store`) |
| `raw($body, $contentType, $status)` | ответ как есть, без layout |
| `redirect('/path')`, `notFound()` | редирект только внутри сайта; 404 |
| `sendFile($absolutePath, $options)` | файл из папки плагина или его `plugins-data` (nosniff, ETag/304 по If-None-Match и If-Modified-Since, CSP для SVG; `download`, `cache`, `type`). `Cache-Control` без `Pragma` и без `Expires` 1981 года |

В шаблонах плагина доступны переданные `$data` и `$plugin`; экранирование — `PluginContext::e($value)`. Tailwind-классы админки собраны только из шаблонов ядра — свои стили плагин подключает из `assets/` (`styles`).

**CSRF:** `csrfToken()`, `csrfField()`, `csrfValid($request)`.

**Формы, почта, заявки** (с 0.5.0) — чтобы плагину не обращаться к классам ядра напрямую:

| Метод | Назначение |
|-------|------------|
| `absoluteUrl('/path?x=1')` | абсолютный адрес по схеме и хосту текущего запроса (canonical, og:url, ссылки в письмах); не путь от корня — без изменений |
| `honeypotName()` | имя поля-ловушки форм ядра (`<input name="…">` скрыт, непустое значение — бот) |
| `rateLimit($key, $limit, $windowSec)` | `true` — попытка учтена, `false` — за последние `$windowSec` секунд уже `$limit` попыток. Ключ (например, хеш IP) хранится отдельно для каждого плагина: ядро добавляет id плагина, одинаковые ключи разных плагинов не пересекаются |
| `mail($subject, $body, $to, $replyTo = null, $options = [])` | письмо через SMTP из `.env` ядра, всегда `multipart/alternative`. `$to` обязателен — `SMTP_TO` **не** подставляется; `$replyTo` — заголовок Reply-To (например, email клиента). Скрытая копия из `SMTP_BCC` добавляется ядром; адрес, совпадающий с `$to`, не дублируется. Без ключа `html` аргумент `$body` — обычный текст: ядро собирает HTML (экранирование, пустая строка — абзац, одиночный перенос — `<br>`, ссылки `http://` и `https://`) и кладёт `$body` в текстовую альтернативу. Готовый HTML — `$options['html']` (строка, в письмо как есть, без обёртки ядра). Текстовая альтернатива — `$options['text']`, если ключ передан; иначе непустой `$body`; иначе текст собирается из HTML. С 0.8.6 — `$options['embed']`: список inline CID (`cid`, `type`, ровно один из `path`/`data`, необязательный `name`); в HTML — `src="cid:…"`. Некорректный адрес или тип `html`/`text`/`embed` — `InvalidArgumentException`, ошибка SMTP — `RuntimeException`. Аргумент `$options` с 0.8.4; вызов из четырёх аргументов по-прежнему верен |
| `submissions()->create($formId, $payload, $contract, $ip)` | заявка в разделе «Заявки» админки (`mail_status: pending`); возвращает `['id' => …, 'path' => …, 'data' => …]`. `$contract` — подписи полей: `[['name' => 'email', 'type' => 'email', 'required' => true, 'label' => 'Email']]`; необязательный `'highlight' => true` — значение выделяется цветом в карточке заявки и в таблице «Заявок» (что выделять, решает плагин; с 0.8.9) |
| `submissions()->markMail($formId, $id, 'sent' \| 'failed', $error = null)` | итог отправки письма по заявке; текст ошибки сохраняется только для `failed` |
| `submissions()->registerForm($formId, $label, $columns)` | одна вкладка «Заявок» и столбцы по умолчанию. Нужен `"submission_forms": true`. Подробнее ниже |
| `registerPageField($key, $spec)` | поле в редакторе страницы; значение в front matter. Нужен `"page_fields": true`. С 0.8.5. `translatable: true` (с 0.9.0) — на странице перевода значение берётся из файла перевода; по умолчанию поле общее и берётся из оригинала (docs/11-locale.md) |
| `registerPagePanel($id, $spec)` | HTML-панель в редакторе страницы (`render` callable). Нужен `"page_fields": true`. С 0.8.5 |
| `pages()->load/create/updateMeta/delete/children` | работа со страницами сайта и частичное обновление front matter. С 0.8.5 |
| `pages()->duplicate($slug, $title, $leaf, $options)` | копия страницы с переводами под новым адресом (черновик). С 0.8.11 |
| `pages()->translations($slug)`, `pages()->updateMeta($slug, $meta, $locale)` | языки переводов страницы и правка front matter перевода (`{slug}.{язык}.md`). С 0.8.11 |
| `env('KEY')` | значение из `.env` сайта или `null` |

```php
$plugin->publicRoute('POST', '/order', static function (PluginRequest $request, PluginContext $plugin): void {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ((string) $request->input($plugin->honeypotName(), '') !== '') {
        $plugin->json(['ok' => true]);                       // бот: молча «успех»
        return;
    }
    if (!$plugin->rateLimit(hash('sha256', $ip), 5, 3600)) {
        $plugin->jsonError('Слишком много заявок', 429);
        return;
    }
    $sub = $plugin->submissions()->create('my-order', $payload, $contract, $ip);
    try {
        $plugin->mail('Заявка ' . $sub['id'], $body, $officeEmail, $clientEmail);
        $plugin->submissions()->markMail('my-order', $sub['id'], 'sent');
    } catch (RuntimeException $e) {
        $plugin->submissions()->markMail('my-order', $sub['id'], 'failed', $e->getMessage());
    }
});
```

`$body` в примере — обычный текст. Свой HTML передаётся пятым аргументом; текстовая альтернатива — непустой `$body`, если ключ `text` не задан:

```php
$plugin->mail('Заявка ' . $sub['id'], $text, $officeEmail, $clientEmail, [
    'html' => $html,
]);
```

Явная пара «HTML + текст». Если `$body` пустой и ключа `text` нет, текстовая альтернатива собирается из HTML:

```php
$plugin->mail('Заявка ' . $sub['id'], '', $officeEmail, null, [
    'html' => $html,
    'text' => $text,
]);
```

Inline-картинка в HTML (с 0.8.6): в разметке `src="cid:preview"`, байты — через `embed`:

```php
$plugin->mail('Заявка ' . $sub['id'], $text, $officeEmail, $clientEmail, [
    'html' => '<p><img src="cid:preview" alt=""></p>',
    'text' => $text,
    'embed' => [
        ['cid' => 'preview', 'path' => $absoluteJpegPath, 'type' => 'image/jpeg', 'name' => 'preview.jpg'],
    ],
]);
```

### Вкладка и столбцы формы

`registerForm` не создаёт публичную форму и не пишет файл в `content/forms/`. Все заявки с одним `$formId` (в том числе старые) попадают в одну вкладку. Разные товары в одну таблицу складывает сам плагин — одним и тем же id при `create()`. Ядро id не объединяет и не плодит вкладку на каждое изделие.

```php
$plugin->submissions()->registerForm('my-order', 'Заказы', [
    'name' => 'Заказчик',
    'email' => 'Email',
]);
```

`$columns` — ассоциативный массив «ключ в `payload` => подпись столбца». Порядок ключей в массиве — порядок столбцов. Вызывать из тела точки входа, на каждом запросе к «Заявкам». В `onInstall` вызов сработает только при установке или смене версии: при следующих открытиях хук не повторяется, и вкладка пропадёт. Регистрация не пишется в файл — её заново выполняет код плагина. Сохранённые админом столбцы лежат отдельно и переживают перезапуск. В `plugin.json`:

```json
"submission_forms": true,
"core": ">=0.7.0"
```

Без `submission_forms` вызов бросает `LogicException`, а страница «Заявки» этот плагин не загружает. Чужой плагин с тем же id формы не загрузится (id занимает первый по алфавиту).

Админ может переименовать, скрыть и переставить столбцы. Настройка лежит в `content/_submission-columns.json` и не попадает в заявки. Сброс в админке возвращает массив из `registerForm`. Пока админ ничего не сохранял, таблица показывает эти столбцы между датой и статусом письма. Ключи, которые плагин не перечислил, но они есть в заявках, видны в настройке выключенными: в таблице их нет, пока админ сам не включит. Ядро не подставляет вместо значения другое поле (например, не заменяет название офиса на id или email) и не выкидывает ключи по своим правилам.

Подписи в `registerForm` — только заголовки таблицы. Контракт, который уходит в `create()`, и карточка заявки остаются как их записал плагин.

Готовый фрагмент для плагина, который кладёт все изделия в одну форму `customizer-order` и не показывает серверное поле «Представлена модель», — [examples/plugins/submission-form.md](examples/plugins/submission-form.md). В ядре нет отдельной логики под этот плагин: тот же `registerForm`, что и для любой другой формы.

### Поля и панели редактора страницы

С 0.8.5 плагин может добавить поля и панели в штатную форму `/admin-panel/pages/…` без правок ядра под конкретный плагин. В `plugin.json`:

```json
"page_fields": true,
"core": ">=0.8.5"
```

```php
$plugin->registerPageField('customizer', [
    'type' => 'url',                         // text|textarea|number|url|select|checkbox
    'label' => ['ru' => 'Ссылка на конструктор', 'en' => 'Customizer link'],
    'hint' => 'Путь или полный URL',
    'placement' => 'aside',                  // main|aside
    'show_when' => [
        'template' => ['product'],           // И
        'section' => ['equipment/accessories'],
    ],
]);

$plugin->registerPagePanel('gallery', [
    'label' => 'Галерея',
    'placement' => 'main',
    'show_when' => ['template' => ['product']],
    'render' => static function (array $page, PluginContext $plugin): string {
        return '<div data-gallery="' . PluginContext::e($page['front_matter']['slug'] ?? '') . '"></div>';
    },
]);
```

`show_when.section` совпадает, если slug страницы равен разделу, родитель равен разделу или slug начинается с `{section}/`. Без `show_when` поле/панель видны на всех страницах. Значения полей уходят в POST как `page_field[key]` и пишутся в front matter. Ключи `title`, `slug`, `parent`, `order`, `template`, `published`, `description`, `og_*`, `scripts`, `created_at`, `updated_at`, `menu`, `locale` зарезервированы. Один ключ — один плагин.

Для записи своих ключей без полной формы редактора:

```php
$plugin->pages()->updateMeta($slug, [
    'images' => ['media/products/a-1.webp'],
    'group' => 1,
    'order' => 20,
]);
```

`updateMeta` меняет только переданные ключи, сохраняет Markdown-блоки и под блокировкой файла перечитывает актуальный front matter. `null` в значении удаляет ключ. Менять `slug`/`parent`/`created_at` этим методом нельзя. С 0.8.11 третий аргумент `$locale` правит файл перевода (`updateMeta('catalog', ['rows' => …], 'en')` → `catalog.en.md`, `slug` в перевод не пишется); какие переводы есть — `pages()->translations($slug)` (`['en']`).

Копия страницы (с 0.8.11):

```php
$copy = $plugin->pages()->duplicate('catalog/p6', 'P6 PRO — копия', 'p6-copy', [
    'titles' => ['en' => 'P6 PRO copy'],          // заголовки переводов; пусто — как у перевода оригинала
    'meta' => ['images' => null, 'order' => 40],  // правки для всех копий; null убирает ключ
    // 'parent' => 'catalog/other',               // по умолчанию — родитель оригинала
]);
// $copy === 'catalog/p6-copy'
```

- Копируются файл основного языка и все переводы рядом с ним (`p6.en.md` → `p6-copy.en.md`): front matter и Markdown-блоки как есть.
- Копия — черновик: `published: false` у основного файла. Переводы сохраняют свой `published`, но на сайте видны, только когда опубликован оригинал. `created_at`/`updated_at` — текущее время, `menu` не копируется. В `meta` нельзя `slug`, `parent`, `created_at`, `updated_at`.
- Файлы (картинки и т. п.) не копируются и не трогаются: ссылки в front matter остаются как есть, если их не убрать через `meta`.
- Адрес проверяется по формату (`Slugifier::LEAF_PATTERN`) и занятости: занят, если есть `{адрес}.md` или любой `{адрес}.{язык}.md`. Ошибки — `InvalidArgumentException` («Некорректный адрес», «Адрес уже занят», «Укажите заголовок»), нет оригинала — `RuntimeException`. При сбое записи уже созданные файлы копии удаляются.

**Адрес (slug) страницы.** Формат — `Slugifier::LEAF_PATTERN`: латиница в нижнем регистре и цифры, слова через одиночный дефис (`neck-guard`, `p6`). Подпись поля в админке — «Адрес (slug)», подсказка — `Slugifier::LEAF_HINT` («Латиница в нижнем регистре, цифры и дефис»); плагинам с полем адреса лучше брать их же, чтобы название и правила были одинаковыми.

**Данные** (относительные пути внутри `dataDir()`, без `..` и скрытых файлов): `dataPath($rel)`, `writeFile($rel, $content)` (через `FileWriter`, flock, папки создаются), `readFile($rel)`, `writeJson($rel, $data)`, `readJson($rel, $default)`, `readJsonStrict($rel, $default = [])`, `deleteFile($rel)`.

> `readJson()` возвращает `$default` и когда файла нет, и когда файл **повреждён** (не JSON). Если плагин после этого перезапишет файл, данные потеряются. Для важных данных используйте `readJsonStrict()`.

`readJsonStrict($rel, ?array $default = [])` (с 0.4.0):

- файла нет — `$default`;
- файл не читается, не JSON или на верхнем уровне не объект/массив (`"text"`, `42`, `null`, пустой файл) — исключение `PluginDataException` (наследник `RuntimeException`) с сообщением вида «Файл plugins-data/{id}/items.json повреждён (не JSON: Syntax error). Файл не изменён — восстановите его из резервной копии.»; `relativePath()` — путь, переданный в метод;
- ничего не записывает. Если исключение не перехвачено, маршрут получит 500, а файл останется как есть.

```php
try {
    $items = $plugin->readJsonStrict('items.json');   // [] при первом запуске
} catch (PluginDataException $e) {
    $plugin->jsonError($e->getMessage(), 500);        // не перезаписываем файл
    return;
}
```

**Установка/обновление:** `onInstall(fn (?string $from, string $to, PluginContext $plugin))`. Хук вызывается при первой загрузке новой версии плагина (под блокировкой файла), затем версия записывается в `plugins-data/{id}/.plugin-state.json`. Хук должен быть идемпотентным; если он бросил исключение, версия не записывается, плагин не загружается, ошибка видна на «Системе», при следующем запросе хук повторится.

## Alpine.js в плагинах

Alpine.js ядра запускается сразу после загрузки своего скрипта (`defer`). Компоненты регистрируйте до старта — в обработчике `alpine:init`:

```js
document.addEventListener('alpine:init', () => {
    Alpine.data('myWidget', () => ({ open: false }));
});
```

Для этого скрипт должен выполниться раньше Alpine: в админке — опция `scripts` у `render()` (с 0.4 они подключаются до Alpine), на сайте — `head_scripts` у `renderPublic()` (выводятся в `site-chrome.php`, который тема подключает до Alpine). Скрипты, которым на момент загрузки нужен уже запущенный `window.Alpine`, подключайте через `scripts_after_alpine` (админка) или `scripts` (сайт, конец страницы).

## Диалоги админки (с 0.8.10)

В админке ядро подключает `core/assets/js/dialog.js` на каждой странице (вместе с `toast.js`). Вместо браузерных `confirm()`, `prompt()` и `alert()` используйте окна ядра — они в стиле админки, работают с клавиатуры (Esc — отмена, Enter — кнопка в фокусе, при `danger` фокус сразу на «Отмена»), возвращают фокус туда, откуда окно открыли, и не пропускают нажатия клавиш к горячим клавишам страницы.

```js
const yes = await Motorchk.confirm({
    title: 'Удалить запись?',          // необязательно; по умолчанию «Подтвердите действие»
    message: 'Это действие необратимо.', // переносы строк \n сохраняются
    confirmText: 'Удалить',             // по умолчанию «ОК»
    cancelText: 'Отмена',
    danger: true,                       // красная кнопка, фокус на «Отмена»
}); // → true | false

const url = await Motorchk.prompt({ title: 'Ссылка', value: 'https://' }); // → строка | null
await Motorchk.alert({ title: 'Ошибка', message: 'Не удалось сохранить' }); // → undefined
```

Вместо объекта можно передать строку (это `message`). Тексты передаёт вызывающий: ядро не знает словарей плагинов; подписи кнопок по умолчанию берутся по `<html lang>` (ru/en). Для коротких уведомлений по-прежнему `Motorchk.toast`.

Формы и ссылки без своего JS — атрибут `data-mc-confirm="текст"` (дополнительно `data-mc-confirm-title`, `data-mc-confirm-ok`, `data-mc-confirm-cancel`, `data-mc-confirm-danger`). Обычная форма отправится после подтверждения (с той же кнопкой-submitter), htmx-элемент выполнит запрос через событие `htmx:confirm`, ссылка — перейдёт по адресу. Атрибут можно ставить и на кнопку отправки, тогда спрашивается только для неё.

Плагин, который должен работать и на старом ядре, не поднимает `core` в `plugin.json`, а проверяет наличие функции и откатывается к браузерному окну:

```js
function ask(o) {
    return window.Motorchk && typeof Motorchk.confirm === 'function'
        ? Motorchk.confirm(o)
        : Promise.resolve(window.confirm([o.title, o.message].filter(Boolean).join('\n\n')));
}
```

```php
<form method="post" action="…" data-mc-confirm="Удалить безвозвратно?" data-mc-confirm-danger
      onsubmit="return window.Motorchk &amp;&amp; Motorchk.confirm ? true : confirm(this.dataset.mcConfirm)">
```

На новом ядре `onsubmit` пропускает отправку, и окно показывает ядро; на старом срабатывает `confirm()`. В браузере без `<dialog>` окна ядра сами откатываются к `confirm()` / `prompt()` / `alert()`.

## Статика и безопасность

- Статика отдаётся ядром (`index.php`) по `/plugins-assets/{id}/{путь}` **только** из `plugins/{id}/assets/` и только типов `js, mjs, css, png, jpg, jpeg, gif, webp, avif, svg, ico, woff, woff2, ttf, wasm, txt`. PHP, JSON, скрытые файлы, `..` и файлы невалидных плагинов — 404. Заголовки: `X-Content-Type-Options: nosniff`, ETag/304, для SVG — запрещающий CSP; с `?v={версия плагина}` — `immutable` на год, иначе час. Префикс — `PluginManager::ASSETS_PREFIX`. Старый `/plugin-assets/…` не обслуживается и не перенаправляется: это обычный 404.
- Прямой HTTP к `plugins/` и `plugins-data/` закрыт файлами `.htaccess` (`Require all denied`), которые ядро создаёт при первом обращении к папкам, и правилами `RedirectMatch 403` в корневом `.htaccess` новых установок (`core/skeleton/.htaccess`). Корневой `.htaccess` существующих сайтов self-update не меняет — защиту обеспечивают `.htaccess` внутри папок; при желании добавьте правила вручную:

  ```apache
  RedirectMatch 403 ^/plugins/
  RedirectMatch 403 ^/plugins-data/
  RedirectMatch 403 ^/plugin-data/
  ```

- Если ядро не смогло создать `.htaccess` (нет прав), «Система» показывает предупреждение.
- **Nginx** `.htaccess` не читает — закройте `/plugins/` и `/plugins-data/` (и при необходимости старый `/plugin-data/`) в конфиге сервера.
- Плагин — доверенный PHP-код с полными правами процесса; ставьте только свои или проверенные плагины.

## Обновление плагинов

Плагины обновляются из админки по той же схеме, что и ядро. Работает только для уже установленных плагинов с полем `repository` в `plugin.json`; без него — «Автообновление недоступно», обновляйте вручную.

**Проверка.** Страница **Система** запрашивает `https://api.github.com/repos/{repository}/releases/latest` (черновики и pre-release GitHub в `latest` не отдаёт) и `plugin.json` по тегу релиза (`/contents/plugin.json?ref=vX.Y.Z`), чтобы заранее узнать ограничение `core` новой версии. Обновление предлагается, если версия тега больше установленной; у плагина появляется метка «Доступна vX.Y.Z», ссылка на релиз и кнопка «Обновить до vX.Y.Z». Если новая версия требует другое ядро, в релизе нет архива или `plugin.json` релиза не сходится с тегом — кнопки нет, причина показана. Кеш — `cache/plugin-updates.json` (по записи на плагин), TTL как у ядра — `UPDATE_CHECK_TTL` (по умолчанию 21600 с); запись сбрасывается при смене установленной версии плагина, ядра или `repository`. Кнопка «Проверить обновления плагинов» проверяет все плагины сразу, без кеша. Ошибки (нет релизов, лимит GitHub API 60 запросов/час без токена, сеть) показываются у плагина и тоже кешируются, чтобы «Система» не ждала GitHub при каждом открытии.

**Формат релиза.** Тег `vX.Y.Z` = `version` в `plugin.json`; к релизу приложен архив с именем ровно `{id}-X.Y.Z.zip`, внутри — одна папка `{id}/` с `plugin.json` (так собирает `release.sh` плагинов: `git archive --prefix={id}/`). В `plugin.json` архива `id`, `version` и `repository` должны совпадать с установленным плагином и тегом, `core` — подходить к текущему ядру.

**Установка обновления** (кнопка «Обновить», POST с CSRF, только для вошедшего админа):

1. Повторная проверка релиза без кеша; версия должна совпасть с выбранной.
2. Скачивание архива: только `https`, только хосты `api.github.com`, `github.com`, `objects.githubusercontent.com`, `release-assets.githubusercontent.com`; редиректы проверяются на каждом шаге (не больше 5); архив до 20 МБ.
3. Проверка архива до распаковки: все записи внутри `{id}/` (лишние папки и файлы в корне — отказ), без `..`, абсолютных путей, `\`, симлинков и шифрования; до 3000 файлов и 64 МБ в распакованном виде; `plugin.json` и точка входа на месте, `id`/`version`/`repository`/`core` сходятся. Код из архива до этого момента не выполняется.
4. Распаковка во временную `plugins/.{id}.extract/` → `plugins/.{id}.next/` (скрытые имена не пересекаются с id плагинов, ядро их не обнаруживает).
5. Резервная копия текущей папки — `cache/plugin-backup-{id}-{старая версия}.zip` (папка `{id}/`, как в релизе; хранятся 3 последние на плагин).
6. Замена: `plugins/{id}/` → `plugins/.{id}.old/`, `.{id}.next/` → `plugins/{id}/`.
7. Загрузка новой версии ядром: проверка `plugin.json` и точка входа, `onInstall`-миграции (`$from` — прежняя версия данных). Если плагин не загрузился или `onInstall` бросил исключение — папка возвращается из `.{id}.old/`, `.plugin-state.json` остаётся на старой версии. Затем сбрасывается кеш страниц.

`plugins-data/{id}/` обновление не трогает. Откат кода не откатывает данные: если `onInstall` успел частично изменить файлы в `plugins-data/` и упал, старая версия получит их как есть — пишите миграции идемпотентными. Папку-симлинк и рабочую копию git (`plugins/{id}/.git`) обновление не трогает — обновляйте их вручную. Параллельные обновления блокируются (`cache/plugin-update.lock`). Вручную откатиться можно, распаковав резервную копию из `cache/` вместо `plugins/{id}/`.

**Безопасность.** Подписей у релизов нет: обновление — это чужой PHP-код, который сразу выполнится на сервере с правами сайта. Ядро проверяет только происхождение (репозиторий из `plugin.json`, хосты GitHub, https) и структуру архива, но не содержимое. Указывайте в `repository` только свои или проверенные репозитории; если репозиторий или GitHub-аккаунт владельца скомпрометирован, обновление установит вредоносный код. Установка **новых** плагинов из админки не поддерживается — только распаковкой архива в `plugins/`.

## Без плагинов

Если папки `plugins/` нет, ядро ведёт себя как раньше: публичный роутер не перехватывает ни `/plugins-assets/`, ни префиксы, меню админки без новых пунктов, на «Системе» — «Плагины не установлены».

`.htaccess` с запретом в `plugins/` и `plugins-data/` ядро создаёт, только если файла ещё нет (`ensureDenyFile()`). Уже существующий файл, в том числе с комментарием про старый `/plugin-assets/`, не перезаписывается.

## Тесты

```bash
php tests/plugins.php
php tests/locale.php
php tests/themes.php
php tests/toast.php
php tests/dialog.php
php tests/plugin-updates.php
php tests/forms.php
php tests/mail.php
php tests/submissions.php
php tests/seo.php
php tests/brand.php
```

`plugins.php` создаёт временный сайт из skeleton, копирует пример `hello` и набор заведомо сломанных плагинов и проверяет обнаружение, валидацию, install-хуки, маршруты админки и сайта, CSRF, статику и поведение без `plugins/`. `locale.php` — службы, хуки, язык запроса, переводы страниц и hreflang на тестовых плагинах. `themes.php` — страницы без `og_*`, 404 из `404.php` темы, сверка кеша страниц и меню с файлами, `media/`, `MenuRenderer` и меню темы-примера. `toast.php` — заголовок `HX-Trigger` тостов админки (только ASCII, кириллица и эмодзи не искажаются). `dialog.php` — `dialog.js` подключён в админке и у inline-edit темы-примера, в шаблонах и JS ядра нет браузерных `confirm()` / `prompt()` / `alert()` вне откатов, удаление меню подтверждается через `data-mc-confirm`. `plugin-updates.php` — обновление плагинов с подменённой сетью: `repository` и разрешённые хосты, редиректы, сравнение версий и совместимость с ядром, кеш и TTL, проверка архива (zip-slip, лишние папки, симлинки, неверная версия), замена папки с резервной копией, `onInstall` и откат, кнопки и CSRF на «Системе». `forms.php` — приём заявок: флажки (снятый — `false`, отмеченный — `true`, обязательный требует отметки, группы — списки), старый и новый `forms.js`, отправка без JS, письмо и «Заявки». `mail.php` — исходящая почта: обычный текст становится HTML (экранирование, переносы, ссылки), готовый HTML и текстовая альтернатива, `SMTP_BCC` без дубля To. `submissions.php` — вкладки форм, столбцы (плагин, настройка, сброс, пропуск), страницы списка, фильтр почты, CSRF и экранирование; заявки в фикстурах синтетические. `seo.php` — `/sitemap.xml`, `/robots.txt`, `/llms.txt`: отбор страниц, настройки `seo`, hreflang при службе locale, фильтры плагинов. `brand.php` — байты утверждённых PNG, закрытый каталог `branding/` и разметка шапки с формой входа. Папки `tests/`, `scripts/` и `branding/` в release zip не попадают.
