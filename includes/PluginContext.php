<?php

require_once __DIR__ . '/Session.php';

/**
 * API, которое ядро передаёт плагину. Точка входа плагина получает этот объект:
 *
 *     return static function (PluginContext $plugin): void {
 *         $plugin->adminRoute('GET', '/', fn(PluginRequest $r, PluginContext $p) => $p->render('admin'));
 *     };
 */
final class PluginContext
{
    /** @var list<array{area: string, method: string, regex: string, names: list<string>, pathParams: list<string>, handler: callable, options: array<string, mixed>}> */
    private array $routes = [];

    /** @var list<callable> */
    private array $installHooks = [];

    private ?Closure $adminRenderer = null;

    private ?Closure $publicRenderer = null;

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $info результат PluginManager::discover() для плагина
     */
    public function __construct(
        private array $config,
        private array $info,
        private PluginManager $manager,
    ) {
    }

    // ---------- сведения о плагине и сайте ----------

    public function id(): string
    {
        return (string) $this->info['id'];
    }

    public function name(): string
    {
        return (string) $this->info['name'];
    }

    public function version(): string
    {
        return (string) $this->info['version'];
    }

    /** @return array<string, mixed> */
    public function manifest(): array
    {
        return (array) ($this->info['manifest'] ?? []);
    }

    /** Абсолютный путь к папке плагина (код, только чтение). */
    public function dir(): string
    {
        return (string) $this->info['dir'];
    }

    /** Абсолютный путь к данным плагина: plugins-data/{id}/ (создаётся ядром; путь из plugin_data_path). */
    public function dataDir(): string
    {
        return (string) $this->info['data_dir'];
    }

    public function prefix(): ?string
    {
        return $this->info['prefix'] ?? null;
    }

    public function coreVersion(): string
    {
        return Version::current();
    }

    /** Значение конфига сайта (без аргумента — весь массив). */
    public function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->config;
        }

        return $this->config[$key] ?? $default;
    }

    /** Путь из конфига: site_path, content_path, themes_path, cache_path, plugins_path, … */
    public function path(string $key): string
    {
        return rtrim((string) ($this->config[$key] ?? ''), '/');
    }

    public function isAdmin(): bool
    {
        Session::startIfCookie();

        return !empty($_SESSION['admin_authenticated']);
    }

    // ---------- URL ----------

    public function adminUrl(string $path = '/'): string
    {
        return '/admin-panel/plugins/' . $this->id() . self::joinPath($path);
    }

    /**
     * Адрес страницы плагина на сайте. На публичных страницах проходит через фильтр «url»;
     * $locale — язык ссылки, по умолчанию текущий.
     * В админке фильтры не работают — адрес как есть.
     */
    public function publicUrl(string $path = '/', ?string $locale = null): string
    {
        $prefix = $this->prefix();
        if ($prefix === null) {
            throw new LogicException('У плагина нет public.prefix в plugin.json');
        }

        return SiteLocale::url('/' . $prefix . self::joinPath($path), $locale, 'plugin');
    }

    /** Абсолютный адрес по пути сайта (схема и хост текущего запроса), как для canonical и hreflang. */
    public function absoluteUrl(string $path): string
    {
        return SiteLocale::absolute($path);
    }

    // ---------- язык ----------

    /** Язык текущего запроса (без службы locale — всегда основной, «ru»). */
    public function locale(): string
    {
        return SiteLocale::current();
    }

    public function defaultLocale(): string
    {
        return SiteLocale::default();
    }

    /** @return list<string> языки сайта, первым — основной */
    public function locales(): array
    {
        return SiteLocale::locales();
    }

    /**
     * Значение для текущего языка из массива ['ru' => …, 'en' => …] — см. SiteLocale::localized().
     *
     * @param array<string, mixed> $values
     */
    public function localized(array $values, ?string $locale = null): mixed
    {
        return SiteLocale::localized($values, $locale);
    }

    // ---------- службы и хуки ----------

    /**
     * Предоставить службу другим плагинам. Имя должно быть в plugin.json "provides".
     * Вызывайте в точке входа: ядро загружает плагин-владелец при первом обращении к службе.
     */
    public function provide(string $name, object $service): void
    {
        $this->manager->registerService($this->id(), $name, $service);
    }

    /**
     * Служба другого плагина или null, если её нет. Вызывайте в обработчиках, а не в точке
     * входа: так порядок загрузки плагинов не важен.
     */
    public function service(string $name): ?object
    {
        return $this->manager->service($name);
    }

    /**
     * Событие публичной части. Хук должен быть в plugin.json "hooks".
     * request — function (SiteRequest $request): void, до маршрутизации (админка не затрагивается).
     */
    public function on(string $event, callable $handler, int $priority = 10): void
    {
        if ((PluginManager::HOOKS[$event] ?? null) !== 'event') {
            throw new InvalidArgumentException('«' . $event . '» — не событие; для фильтров используйте filter()');
        }
        $this->manager->registerHook($this->id(), $event, $handler, $priority);
    }

    /**
     * Фильтр публичной части: function (mixed $value, array $context): mixed — вернуть значение того же типа.
     * url (string), menu (array меню), head (string HTML в <head>), output (string HTML страницы).
     * Хук должен быть в plugin.json "hooks".
     */
    public function filter(string $name, callable $handler, int $priority = 10): void
    {
        if ((PluginManager::HOOKS[$name] ?? null) !== 'filter') {
            throw new InvalidArgumentException('«' . $name . '» — не фильтр; для событий используйте on()');
        }
        $this->manager->registerHook($this->id(), $name, $handler, $priority);
    }

    /** URL статики из assets/ плагина с ?v={версия} для кеширования. */
    public function assetUrl(string $path): string
    {
        $path = ltrim($path, '/');
        if (!PluginManager::isSafeRelativePath($path)) {
            throw new InvalidArgumentException('Некорректный путь статики: ' . $path);
        }

        return PluginManager::assetsBase() . $this->id() . '/' . $path . '?v=' . rawurlencode($this->version());
    }

    /**
     * Служебный путь ядра (см. Router::isSystemPath): статика, админка, закрытые каталоги,
     * служебные файлы. Обычная страница — false.
     */
    public function isSystemPath(string $path): bool
    {
        return Router::isSystemPath($path);
    }

    // ---------- регистрация ----------

    /**
     * Маршрут админки: /admin-panel/plugins/{id}{pattern}. Только после входа; CSRF на POST/PUT/PATCH/DELETE
     * проверяет ядро (поле _csrf или заголовок X-CSRF-Token).
     *
     * Шаблон: "/", "/items/{id}", "/files/{path*}" ({name} — [A-Za-z0-9_-]+, {name*} — путь).
     * Обработчик: function (PluginRequest $request, PluginContext $plugin): void
     */
    public function adminRoute(string $method, string $pattern, callable $handler): void
    {
        $this->addRoute('admin', $method, $pattern, $handler, []);
    }

    /**
     * Публичный маршрут: /{prefix}{pattern}. Требует public.prefix в plugin.json.
     * CSRF на небезопасных методах проверяется по умолчанию; отключить: ['csrf' => false].
     *
     * @param array{csrf?: bool} $options
     */
    public function publicRoute(string $method, string $pattern, callable $handler, array $options = []): void
    {
        if ($this->prefix() === null) {
            throw new LogicException('publicRoute требует public.prefix в plugin.json');
        }
        $this->addRoute('public', $method, $pattern, $handler, $options);
    }

    /**
     * Хук установки/обновления: function (?string $from, string $to, PluginContext $plugin): void.
     * Вызывается один раз при первой загрузке новой версии (from = null — первая установка).
     * Должен быть идемпотентным. Установленная версия хранится в plugins-data/{id}/.plugin-state.json.
     */
    public function onInstall(callable $hook): void
    {
        $this->installHooks[] = $hook;
    }

    /** @internal */
    public function installHooks(): array
    {
        return $this->installHooks;
    }

    /**
     * @internal
     * @return array{handler: callable, params: array<string, string>, options: array<string, mixed>}|array{allowed: list<string>}|null
     */
    public function matchRoute(string $area, string $method, string $path): ?array
    {
        $path = self::normalizeRoutePath($path);
        $allowed = [];
        foreach ($this->routes as $route) {
            if ($route['area'] !== $area || !preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            $params = [];
            foreach ($route['names'] as $i => $name) {
                $value = rawurldecode($m[$i + 1]);
                $isPath = in_array($name, $route['pathParams'], true);
                if (str_contains($value, "\0") || ($isPath ? !PluginManager::isSafeRelativePath($value) : (str_contains($value, '/') || str_contains($value, '..')))) {
                    return null;
                }
                $params[$name] = $value;
            }

            return ['handler' => $route['handler'], 'params' => $params, 'options' => $route['options']];
        }

        return $allowed !== [] ? ['allowed' => array_values(array_unique($allowed))] : null;
    }

    /** @internal */
    public function setAdminRenderer(Closure $renderer): void
    {
        $this->adminRenderer = $renderer;
    }

    /** @internal */
    public function setPublicRenderer(Closure $renderer): void
    {
        $this->publicRenderer = $renderer;
    }

    // ---------- ответы ----------

    /**
     * Шаблон плагина (templates/{name}.php) внутри layout админки.
     *
     * @param array<string, mixed> $data переменные шаблона; $plugin доступен всегда
     * @param array{title?: string, fullscreen?: bool, styles?: list<string>, scripts?: list<string>, scripts_after_alpine?: list<string>, status?: int} $options
     *        fullscreen — редактор на всю ширину/высоту окна под шапкой админки;
     *        styles/scripts — URL (обычно $plugin->assetUrl(...)) для <head>; scripts подключаются
     *        до Alpine.js (компоненты регистрируйте в document.addEventListener('alpine:init', …)),
     *        scripts_after_alpine — после него (как в 0.3)
     */
    public function render(string $template, array $data = [], array $options = []): void
    {
        if ($this->adminRenderer === null) {
            throw new LogicException('render() доступен только в маршрутах админки');
        }
        $html = $this->partial($template, $data);
        ($this->adminRenderer)($html, $options);
    }

    /**
     * Шаблон плагина внутри шаблона активной темы (шапка, меню, подвал).
     * HTML попадает в $blocks['content'] шаблона темы.
     *
     * @param array{title?: string, description?: string, template?: string, scripts?: list<string>, head_scripts?: list<string>, styles?: list<string>, hero?: string, menu_location?: string, status?: int, vars?: array<string, mixed>, alternates?: bool|array<string, string>} $options
     *        template — шаблон темы (по умолчанию default); scripts — /plugins-assets/{id}/...js в конце страницы;
     *        styles — CSS и head_scripts — JS (defer, до Alpine.js темы) в <head> через site-chrome.php;
     *        vars — доступны шаблону темы как $pluginVars;
     *        alternates — переводы страницы для hreflang: true — на всех языках сайта по тому же пути,
     *        ['en' => '/en/…'] — явно, false/нет — без hreflang
     */
    public function renderPublic(string $template, array $data = [], array $options = []): void
    {
        if ($this->publicRenderer === null) {
            throw new LogicException('renderPublic() доступен только в публичных маршрутах');
        }
        $html = $this->partial($template, $data);
        ($this->publicRenderer)($html, $options);
    }

    /** Отрендерить templates/{name}.php плагина в строку. */
    public function partial(string $template, array $data = []): string
    {
        $file = $this->templatePath($template);
        $__data = $data + ['plugin' => $this];

        return (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;

                return (string) ob_get_clean();
            } catch (Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        })($file, $__data);
    }

    public function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function jsonError(string $message, int $status = 400, array $extra = []): void
    {
        $this->json(['ok' => false, 'error' => $message] + $extra, $status);
    }

    /** Ответ как есть (без layout). */
    public function raw(string $body, string $contentType = 'text/plain; charset=UTF-8', int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        echo $body;
    }

    public function redirect(string $url, int $status = 302): void
    {
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            throw new InvalidArgumentException('Разрешены только относительные редиректы внутри сайта');
        }
        http_response_code($status);
        header('Location: ' . $url);
    }

    public function notFound(string $message = 'Не найдено'): void
    {
        $this->raw($message, 'text/plain; charset=UTF-8', 404);
    }

    /**
     * Отдать файл из папки плагина или из его plugins-data (nosniff, ETag, CSP для SVG).
     *
     * @param array{cache?: string, download?: string, type?: string} $options
     */
    public function sendFile(string $absolutePath, array $options = []): int
    {
        $real = realpath($absolutePath);
        $roots = array_filter([realpath($this->dir()), realpath($this->dataDir())]);
        $inside = false;
        foreach ($roots as $root) {
            if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                $inside = true;
            }
        }
        if (!$inside || !is_file((string) $real)) {
            $this->notFound();

            return 404;
        }

        $ext = strtolower(pathinfo((string) $real, PATHINFO_EXTENSION));
        $type = $options['type'] ?? (PluginManager::ASSET_TYPES[$ext] ?? ($ext === 'json' ? 'application/json; charset=UTF-8' : 'application/octet-stream'));

        return PluginManager::sendFile((string) $real, $type, $options);
    }

    // ---------- CSRF ----------

    public function csrfToken(): string
    {
        return Csrf::token();
    }

    public function csrfField(): string
    {
        return Csrf::field();
    }

    public function csrfValid(PluginRequest $request): bool
    {
        return Csrf::validate($request->csrfToken());
    }

    // ---------- формы, почта, заявки, окружение ----------

    /** Имя поля-ловушки (honeypot) форм ядра: непустое значение — бот. */
    public function honeypotName(): string
    {
        return Form::honeypotName();
    }

    /**
     * Ограничение частоты: true — попытка учтена, false — лимит исчерпан. Не больше $limit попыток
     * за $windowSec секунд на ключ. Ключ свой у каждого плагина (ядро добавляет id плагина).
     */
    public function rateLimit(string $key, int $limit, int $windowSec): bool
    {
        if ($key === '' || $limit < 1 || $windowSec < 1) {
            throw new InvalidArgumentException('rateLimit(): нужен непустой ключ, limit и windowSec ≥ 1');
        }

        return (new RateLimiter($this->path('cache_path'), $limit, $windowSec))
            ->hit('plugin_' . $this->id() . '_' . hash('sha256', $key));
    }

    /**
     * Письмо через SMTP из настроек ядра (.env). Получатель обязателен — SMTP_TO не подставляется.
     * Скрытая копия из SMTP_BCC добавляется ко всем письмам; адрес, совпадающий с $to, не дублируется.
     * $replyTo — заголовок Reply-To.
     * Без ключа html аргумент $body — обычный текст: ядро собирает HTML, текстовая альтернатива равна $body.
     * Готовый HTML — $options['html'] (как есть). Текстовая альтернатива — $options['text'], если ключ передан;
     * иначе непустой $body; иначе текст собирается из HTML.
     * Некорректный адрес или тип html/text/embed — InvalidArgumentException, ошибка отправки — RuntimeException.
     * options['embed'] — inline CID (с 0.8.6): list of {cid, type, path|data, name?}; в HTML — src="cid:…".
     *
     * @param array{html?: string, text?: string, embed?: list<array{cid: string, type: string, name?: string, path?: string, data?: string}>} $options
     */
    public function mail(string $subject, string $body, string $to, ?string $replyTo = null, array $options = []): void
    {
        if (!self::isEmail($to)) {
            throw new InvalidArgumentException('mail(): некорректный адрес получателя');
        }
        if ($replyTo !== null && !self::isEmail($replyTo)) {
            throw new InvalidArgumentException('mail(): некорректный адрес Reply-To');
        }
        foreach (['html', 'text'] as $key) {
            if (array_key_exists($key, $options) && !is_string($options[$key])) {
                throw new InvalidArgumentException('mail(): параметр ' . $key . ' должен быть строкой');
            }
        }
        (new Mailer($this->config))->send($subject, $body, $to, null, $replyTo, $options);
    }

    /** Заявки в разделе «Заявки» админки, включая регистрацию вкладки и столбцов. */
    public function submissions(): PluginSubmissions
    {
        return new PluginSubmissions(new SubmissionStore($this->config), $this->manager, $this->id());
    }

    /**
     * Страницы сайта: загрузка, создание, частичное обновление front matter, удаление.
     * Для записи своих ключей в Markdown без затирания содержимого и чужих полей.
     */
    public function pages(): PluginPages
    {
        return new PluginPages($this->config, $this->manager, $this->id());
    }

    /**
     * Поле редактора страницы ядра. Нужен `"page_fields": true` в plugin.json.
     * Значение пишется в front matter под $key. Вызывать из точки входа на каждый boot.
     *
     * @param array{
     *   type?: string,
     *   label?: string|array<string, string>,
     *   hint?: string|array<string, string>,
     *   placement?: string,
     *   options?: array<string, string|array<string, string>>,
     *   default?: mixed,
     *   show_when?: array{template?: string|list<string>, section?: string|list<string>},
     *   validate?: callable,
     *   translatable?: bool
     * } $spec
     *
     * translatable (с 0.9.0): true — на странице перевода значение поля берётся из файла перевода.
     * По умолчанию (false) поле общее: перевод показывает значение из оригинала.
     */
    public function registerPageField(string $key, array $spec): void
    {
        $this->manager->registerPageField($this->id(), $key, $spec);
    }

    /**
     * Панель в редакторе страницы (HTML от callable render). Нужен `"page_fields": true`.
     * Тяжёлые действия (загрузка файлов, DnD) делайте через adminRoute плагина.
     *
     * @param array{
     *   label?: string|array<string, string>,
     *   placement?: string,
     *   show_when?: array{template?: string|list<string>, section?: string|list<string>},
     *   render: callable
     * } $spec
     */
    public function registerPagePanel(string $id, array $spec): void
    {
        $this->manager->registerPagePanel($this->id(), $id, $spec);
    }

    /** Значение из .env сайта (null — нет ключа). */
    public function env(string $key): ?string
    {
        return Env::get($key);
    }

    private static function isEmail(string $value): bool
    {
        return $value !== '' && !preg_match('/[\r\n,;]/', $value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    // ---------- данные плагина (plugins-data/{id}/) ----------

    /** Абсолютный путь внутри dataDir(); относительный путь без "..", без скрытых сегментов. */
    public function dataPath(string $relative): string
    {
        $relative = ltrim($relative, '/');
        if (!PluginManager::isSafeRelativePath($relative)) {
            throw new InvalidArgumentException('Некорректный путь данных: ' . $relative);
        }

        return $this->dataDir() . '/' . $relative;
    }

    /** Атомарная по блокировке запись (FileWriter, flock); папки создаются. */
    public function writeFile(string $relative, string $content): void
    {
        FileWriter::write($this->dataPath($relative), $content);
    }

    public function readFile(string $relative): ?string
    {
        $path = $this->dataPath($relative);
        if (!is_file($path)) {
            return null;
        }
        $content = file_get_contents($path);

        return $content === false ? null : $content;
    }

    public function writeJson(string $relative, mixed $data): void
    {
        $this->writeFile($relative, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    }

    public function readJson(string $relative, mixed $default = null): mixed
    {
        $raw = $this->readFile($relative);
        if ($raw === null) {
            return $default;
        }
        $data = json_decode($raw, true);

        return $data === null && trim($raw) !== 'null' ? $default : $data;
    }

    /**
     * Строгое чтение JSON: нет файла — $default; файл не читается, не JSON или верхний уровень
     * не объект/массив — PluginDataException с именем файла (plugins-data/{id}/{путь}).
     * Ничего не записывает: повреждённый файл остаётся как есть, решать — администратору.
     * В отличие от readJson(), не подменяет повреждённые данные значением по умолчанию.
     *
     * @param array<mixed>|null $default
     * @return array<mixed>|null
     */
    public function readJsonStrict(string $relative, ?array $default = []): ?array
    {
        $path = $this->dataPath($relative);
        // Подпись из реального каталога (plugins-data или старый plugin-data в site.php)
        $name = basename(dirname($this->dataDir())) . '/' . $this->id() . '/' . ltrim($relative, '/');
        if (!file_exists($path)) {
            return $default;
        }
        $raw = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if ($raw === false) {
            throw new PluginDataException('Файл ' . $name . ' не читается. Проверьте права доступа.', $relative);
        }
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new PluginDataException('Файл ' . $name . ' повреждён (не JSON: ' . $e->getMessage() . '). Файл не изменён — восстановите его из резервной копии.', $relative, $e);
        }
        if (!is_array($data)) {
            throw new PluginDataException('Файл ' . $name . ' повреждён (ожидается JSON-объект или массив, а не ' . get_debug_type($data) . '). Файл не изменён — восстановите его из резервной копии.', $relative);
        }

        return $data;
    }

    public function deleteFile(string $relative): bool
    {
        $path = $this->dataPath($relative);

        return is_file($path) && unlink($path);
    }

    // ---------- helpers ----------

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private function addRoute(string $area, string $method, string $pattern, callable $handler, array $options): void
    {
        $method = strtoupper(trim($method));
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('Метод не поддерживается: ' . $method);
        }
        $pattern = self::normalizeRoutePath($pattern);
        $names = [];
        $pathParams = [];
        $regex = preg_replace_callback(
            '/\\\\\{([a-zA-Z_][a-zA-Z0-9_]*)(\\\\\*)?\\\\\}/',
            static function (array $m) use (&$names, &$pathParams): string {
                $names[] = $m[1];
                if (!empty($m[2])) {
                    $pathParams[] = $m[1];
                }

                return !empty($m[2]) ? '([A-Za-z0-9_.\/%-]+)' : '([A-Za-z0-9_%.-]+)';
            },
            preg_quote($pattern, '#')
        );
        $this->routes[] = [
            'area' => $area,
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'names' => $names,
            'pathParams' => $pathParams,
            'handler' => $handler,
            'options' => $options,
        ];
    }

    private static function normalizeRoutePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path;
    }

    private static function joinPath(string $path): string
    {
        $path = trim($path, '/');

        return $path === '' ? '' : '/' . $path;
    }

    private function templatePath(string $template): string
    {
        $template = preg_replace('/\.php$/', '', trim($template, '/')) ?? '';
        if ($template === '' || !PluginManager::isSafeRelativePath($template . '.php')) {
            throw new InvalidArgumentException('Некорректное имя шаблона: ' . $template);
        }
        $base = realpath($this->dir() . '/templates');
        $file = $base !== false ? realpath($base . '/' . $template . '.php') : false;
        if ($file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Шаблон плагина не найден: templates/' . $template . '.php');
        }

        return $file;
    }
}
