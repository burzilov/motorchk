<?php

/**
 * Общие поля перевода (с 0.9.0): php tests/shared-fields.php
 *
 * Перевод Markdown-страницы отличается от оригинала только переводимыми полями
 * (title, description, og_title, og_description, поля плагинов с translatable: true) и текстом.
 * Остальной front matter берётся из оригинала, даже если в переводе другие или пустые значения.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$corePath = dirname(__DIR__);
require_once $corePath . '/vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($corePath): void {
    $file = $corePath . '/includes/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

ob_start();
Env::set('APP_SECRET', 'shared-fields-test-secret');
$failures = 0;
$passed = 0;

function out(string $text): void
{
    fwrite(STDOUT, $text);
}

function check(bool $ok, string $name, string $details = ''): void
{
    global $failures, $passed;
    if ($ok) {
        $passed++;
        out("  ok   {$name}\n");
    } else {
        $failures++;
        out("  FAIL {$name}" . ($details !== '' ? " — {$details}" : '') . "\n");
    }
}

function sf_copy(string $from, string $to): void
{
    if (is_dir($from)) {
        @mkdir($to, 0775, true);
        foreach (scandir($from) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                sf_copy($from . '/' . $item, $to . '/' . $item);
            }
        }
        return;
    }
    copy($from, $to);
}

function sf_rm(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $item) {
        if ($item !== '.' && $item !== '..') {
            sf_rm($path . '/' . $item);
        }
    }
    rmdir($path);
}

function sf_capture(callable $fn): array
{
    http_response_code(200);
    ob_start();
    try {
        $fn();
    } finally {
        $body = (string) ob_get_clean();
    }

    return [http_response_code(), $body];
}

/** @return array<string, mixed> */
function sf_json(string $body): array
{
    $data = json_decode(trim($body), true);

    return is_array($data) ? $data : [];
}

$site = sys_get_temp_dir() . '/motorchk-shared-fields-' . getmypid();
sf_rm($site);
mkdir($site, 0775, true);
foreach (['content', 'themes', 'config'] as $dir) {
    sf_copy($corePath . '/skeleton/' . $dir, $site . '/' . $dir);
}
@mkdir($site . '/cache', 0775, true);
@mkdir($site . '/content/items', 0775, true);
file_put_contents($site . '/cache/update-check.json', json_encode(['checked_at' => time() + 3600, 'current' => Version::current(), 'update' => null]));

$dump = <<<'PHP'
<?php
echo json_encode([
    'fm' => $frontMatter,
    'blocks' => $blocks,
    'content_locale' => $contentLocale ?? null,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
PHP;
file_put_contents($site . '/themes/example/dump.php', $dump);
file_put_contents($site . '/themes/example/altdump.php', $dump);

// изделие: в переводе старые фото и ссылка, свой порядок, свой шаблон
file_put_contents($site . '/content/items/catcher.md', <<<'MD'
---
title: Ловушка
description: Описание
published: true
template: dump
images:
  - /media/new-1.webp
  - /media/new-2.webp
customizer: /customizer/blix/catcher
order: 5
group: 1
og_image: /media/new-og.webp
note: Заметка
caption: Подпись
---

## block: content

Русский текст
MD);
file_put_contents($site . '/content/items/catcher.en.md', <<<'MD'
---
title: Catcher
description: Description
og_title: Catcher OG
published: true
template: altdump
images:
  - /media/old-1.webp
customizer: /customizer/ultra/catcher
order: 9
group: 2
note: Note
---

## block: content

English text
MD);

// в оригинале нет фото и ссылки — пустое значение оригинала тоже общее
file_put_contents($site . '/content/items/plain.md', <<<'MD'
---
title: Простое
published: true
template: dump
---

## block: content

Русский
MD);
file_put_contents($site . '/content/items/plain.en.md', <<<'MD'
---
title: Plain
published: true
images:
  - /media/en-only.webp
customizer: /customizer/ultra/catcher
---

## block: content

English
MD);

// перевод без description — текст берётся из оригинала
file_put_contents($site . '/content/items/nodesc.md', "---\ntitle: Без описания\ndescription: Русское описание\npublished: true\ntemplate: dump\n---\n\n## block: content\n\nРусский\n");
file_put_contents($site . '/content/items/nodesc.en.md', "---\ntitle: No description\npublished: true\n---\n\n## block: content\n\nEnglish\n");

// перевод снят с публикации
file_put_contents($site . '/content/items/draft.md', "---\ntitle: Черновик\npublished: true\ntemplate: dump\ncustomizer: /ru\n---\n\n## block: content\n\nРусский\n");
file_put_contents($site . '/content/items/draft.en.md', "---\ntitle: Draft\npublished: false\ncustomizer: /en\n---\n\n## block: content\n\nEnglish\n");

// оригинал закрыт от индексации, в переводе — нет
file_put_contents($site . '/content/items/hidden.md', "---\ntitle: Скрытое\npublished: true\ntemplate: dump\nnoindex: true\n---\n\n## block: content\n\nРусский\n");
file_put_contents($site . '/content/items/hidden.en.md', "---\ntitle: Hidden\npublished: true\n---\n\n## block: content\n\nEnglish\n");

$config = [
    'site_path' => $site, 'core_path' => $corePath, 'base_path' => $site,
    'content_path' => $site . '/content', 'cache_path' => $site . '/cache', 'themes_path' => $site . '/themes',
    'forms_path' => $site . '/content/forms', 'submissions_path' => $site . '/submissions',
    'admin_templates_path' => $corePath . '/admin-panel/templates', 'menu_file' => $site . '/content/_menus.yaml',
    'skeleton_path' => $corePath . '/skeleton', 'plugins_path' => $site . '/plugins',
    'plugin_data_path' => $site . '/plugins-data', 'installed' => true,
];
$_SESSION = [];
$_GET = $_POST = $_FILES = $_COOKIE = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'example.test';
$public = static fn(string $uri): array => sf_capture(fn() => (new Router($config))->dispatchPublic($uri));

$plugin = static function (string $id, array $manifest, string $entry) use ($site): void {
    $dir = $site . '/plugins/' . $id;
    @mkdir($dir, 0775, true);
    file_put_contents($dir . '/plugin.json', json_encode($manifest + ['id' => $id, 'name' => $id, 'version' => '1.0.0', 'core' => '>=0.5.0'], JSON_UNESCAPED_SLASHES));
    file_put_contents($dir . '/plugin.php', $entry);
};

out("motorchk shared translation fields tests (core v" . Version::current() . ")\n");

$plugin('langs', ['provides' => ['locale'], 'hooks' => ['request']], <<<'PHP'
<?php
namespace SharedLangs;
if (!class_exists(Service::class, false)) :
class Service implements \LocaleProvider
{
    public function locales(): array { return ['ru', 'en']; }
    public function defaultLocale(): string { return 'ru'; }
    public function url(string $path, ?string $locale = null): string
    {
        $locale ??= \SiteLocale::current();
        return $locale === 'en' && !str_starts_with($path, '/en') ? '/en' . ($path === '/' ? '/' : $path) : $path;
    }
}
endif;
return static function (\PluginContext $plugin): void {
    $plugin->provide('locale', new Service());
    $plugin->on('request', static function (\SiteRequest $r): void {
        $path = $r->path();
        if ($path === '/en' || str_starts_with($path, '/en/')) {
            \SiteLocale::set('en');
            $r->setPath(substr($path, 3) === '' ? '/' : substr($path, 3));
        }
    });
};
PHP);
$plugin('fields', ['page_fields' => true], <<<'PHP'
<?php
return static function (\PluginContext $plugin): void {
    $plugin->registerPageField('note', ['type' => 'text', 'label' => 'Заметка', 'translatable' => true]);
    $plugin->registerPageField('caption', ['type' => 'text', 'label' => 'Подпись']);
    $plugin->registerPageField('customizer', ['type' => 'url', 'label' => 'Ссылка']);
};
PHP);

[$st, $body] = $public('/items/catcher');
$ru = sf_json($body);
check($st === 200 && ($ru['fm']['customizer'] ?? null) === '/customizer/blix/catcher', 'оригинал /items/catcher без изменений');

[$st, $body] = $public('/en/items/catcher');
$en = sf_json($body);
$fm = $en['fm'] ?? [];
check($st === 200, '/en/items/catcher — 200', (string) $st);
check(($fm['title'] ?? null) === 'Catcher' && ($fm['description'] ?? null) === 'Description' && ($fm['og_title'] ?? null) === 'Catcher OG', 'переводимые title, description, og_title — из перевода', json_encode($fm, JSON_UNESCAPED_UNICODE));
check(($fm['images'] ?? null) === ['/media/new-1.webp', '/media/new-2.webp'], 'images — из оригинала', json_encode($fm['images'] ?? null));
check(($fm['customizer'] ?? null) === '/customizer/blix/catcher', 'customizer — из оригинала', (string) ($fm['customizer'] ?? ''));
check(($fm['order'] ?? null) === 5 && ($fm['group'] ?? null) === 1 && ($fm['og_image'] ?? null) === '/media/new-og.webp', 'order, group, og_image — из оригинала');
check(($fm['template'] ?? null) === 'dump', 'template — из оригинала (шаблон перевода не используется)');
check(($fm['note'] ?? null) === 'Note', 'поле плагина с translatable: true — из перевода', (string) ($fm['note'] ?? ''));
check(($fm['caption'] ?? null) === 'Подпись', 'поле плагина без translatable — из оригинала', (string) ($fm['caption'] ?? ''));
check(($fm['locale'] ?? null) === 'en' && ($en['content_locale'] ?? null) === 'en', 'locale перевода сохранён');
check(str_contains(json_encode($en['blocks'] ?? [], JSON_UNESCAPED_UNICODE), 'English text') && !str_contains(json_encode($en['blocks'] ?? [], JSON_UNESCAPED_UNICODE), 'Русский текст'), 'текст — из перевода');
check(($fm['published'] ?? null) === true, 'published перевода сохранён');

[$st, $body] = $public('/en/items/plain');
$fm = sf_json($body)['fm'] ?? [];
check($st === 200 && ($fm['title'] ?? null) === 'Plain' && !isset($fm['images']) && !isset($fm['customizer']), 'пустое значение оригинала общее: фото и ссылка только из перевода не показываются', json_encode($fm, JSON_UNESCAPED_UNICODE));

[$st, $body] = $public('/en/items/nodesc');
$fm = sf_json($body)['fm'] ?? [];
check($st === 200 && ($fm['description'] ?? null) === 'Русское описание', 'переводимое поле, которого нет в переводе, — из оригинала', json_encode($fm, JSON_UNESCAPED_UNICODE));

[$st, $body] = $public('/en/items/draft');
$fm = sf_json($body)['fm'] ?? [];
check($st === 200 && ($fm['title'] ?? null) === 'Черновик' && ($fm['locale'] ?? null) !== 'en', 'неопубликованный перевод — показывается оригинал, как раньше', json_encode($fm, JSON_UNESCAPED_UNICODE));

[$st, $body] = $public('/en/items/hidden');
[$st2, $map] = $public('/sitemap.xml');
check($st2 === 200 && !str_contains($map, '/items/hidden'), 'sitemap: noindex оригинала действует и для перевода');

// предпросмотр черновика
file_put_contents($site . '/content/items/prev.md', "---\ntitle: Предпросмотр\npublished: false\ntemplate: dump\ncustomizer: /ru-prev\n---\n\n## block: content\n\nРусский\n");
file_put_contents($site . '/content/items/prev.en.md', "---\ntitle: Preview\npublished: true\ncustomizer: /en-prev\n---\n\n## block: content\n\nEnglish\n");
$_SESSION = ['admin_authenticated' => true];
$_GET = ['preview' => '1'];
[$st, $body] = $public('/en/items/prev');
$_GET = [];
$_SESSION = [];
$fm = sf_json($body)['fm'] ?? [];
check($st === 200 && ($fm['title'] ?? null) === 'Preview' && ($fm['customizer'] ?? null) === '/ru-prev', 'предпросмотр перевода: общие поля из оригинала', $st . ' ' . json_encode($fm, JSON_UNESCAPED_UNICODE));

// без службы locale файлы *.en.md — обычные страницы
check(PageFields::translatableKeys([['key' => 'note', 'translatable' => true], ['key' => 'caption', 'translatable' => false]]) === ['title', 'description', 'og_title', 'og_description', 'note'], 'translatableKeys(): ключи ядра + поля плагинов');
$bad = false;
try {
    PageFields::normalizeField('x', 'k', ['type' => 'text', 'translatable' => 'yes']);
} catch (InvalidArgumentException) {
    $bad = true;
}
check($bad, 'translatable не bool — ошибка регистрации');

ob_end_clean();
sf_rm($site);
out("\n{$passed} passed, {$failures} failed\n");
exit($failures === 0 ? 0 : 1);
