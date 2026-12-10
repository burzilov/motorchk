<?php

/**
 * Адрес (slug) страницы и копия страницы (PageWriter / PluginPages::duplicate): php tests/pages.php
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
Env::set('APP_SECRET', 'pages-test-secret');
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
        return;
    }
    $failures++;
    out("  FAIL {$name}" . ($details !== '' ? " — {$details}" : '') . "\n");
}

function pg_rm(string $path): void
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
            pg_rm($path . '/' . $item);
        }
    }
    rmdir($path);
}

/** Сообщение исключения или '' — без исключения. */
function pg_error(callable $fn): string
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e->getMessage();
    }

    return '';
}

out("pages tests (core " . Version::current() . ")\n");

// формат адреса
check(Slugifier::isValidLeaf('neck-guard') && Slugifier::isValidLeaf('p6') && Slugifier::isValidLeaf('ng2-pro-2'), 'адрес: латиница, цифры, дефис');
check(!Slugifier::isValidLeaf('neck_guard') && !Slugifier::isValidLeaf('-a') && !Slugifier::isValidLeaf('a-') && !Slugifier::isValidLeaf('a--b')
    && !Slugifier::isValidLeaf('A') && !Slugifier::isValidLeaf('а') && !Slugifier::isValidLeaf('a.b') && !Slugifier::isValidLeaf(''), 'адрес: без _, крайних и двойных дефисов, заглавных, кириллицы, точки');
check(Slugifier::isValidLeaf(Slugifier::slugify('Щиток P6 PRO / JR')), 'slugify() даёт допустимый адрес');
check(Slugifier::LEAF_HINT === 'Латиница в нижнем регистре, цифры и дефис', 'подсказка к адресу');
foreach (['create.php', 'edit.php'] as $tpl) {
    $src = (string) file_get_contents($corePath . '/admin-panel/templates/pages/' . $tpl);
    check(str_contains($src, '>Адрес (slug)</label>') && str_contains($src, 'Slugifier::LEAF_HINT') && !str_contains($src, 'Часть адреса'), 'шаблон ' . $tpl . ': «Адрес (slug)» и подсказка');
}

$site = sys_get_temp_dir() . '/motorchk-pages-test-' . getmypid();
pg_rm($site);
mkdir($site . '/content/catalog', 0775, true);
mkdir($site . '/cache', 0775, true);
$config = [
    'site_path' => $site,
    'core_path' => $corePath,
    'base_path' => $site,
    'content_path' => $site . '/content',
    'cache_path' => $site . '/cache',
    'themes_path' => $site . '/themes',
    'forms_path' => $site . '/content/forms',
    'submissions_path' => $site . '/submissions',
    'admin_templates_path' => $corePath . '/admin-panel/templates',
    'plugins_path' => $site . '/plugins',
    'plugin_data_path' => $site . '/plugins-data',
    'installed' => true,
];
$renderer = new MarkdownRenderer();

try {
    $pages = new PluginPages($config, new PluginManager($config), 'pages-test');
    file_put_contents($site . '/content/catalog.md', "---\ntitle: Каталог\ntemplate: catalog\npublished: true\n---\n\nРаздел\n");

    // сообщения об адресе
    check(pg_error(static fn() => $pages->create('X', 'Bad_Slug', 'catalog')) === 'Некорректный адрес', 'create: некорректный адрес');
    $item = $pages->create('Изделие', 'item', 'catalog', 'product');
    check($item === 'catalog/item', 'create: страница создана');
    check(pg_error(static fn() => $pages->create('Ещё', 'item', 'catalog')) === 'Адрес уже занят', 'create: адрес уже занят');

    // старый адрес с «_» сохраняется, пока его не меняют
    file_put_contents($site . '/content/catalog/old_item.md', "---\ntitle: Old\nslug: catalog/old_item\nparent: catalog\npublished: true\n---\n\nТекст\n");
    $writer = new PageWriter($config, new Cache($site . '/cache'), new PageLoader($config, new Cache($site . '/cache'), $renderer),
        new PageTree($config, new Cache($site . '/cache'), new PageLoader($config, new Cache($site . '/cache'), $renderer), $renderer), $renderer);
    check(pg_error(static fn() => $writer->save('catalog/old_item', ['title' => 'Old 2'])) === '', 'save: старый адрес с «_» без изменения адреса сохраняется');
    check(pg_error(static fn() => $writer->save('catalog/old_item', ['title' => 'Old 3', 'leaf_slug' => 'new_item'])) === 'Некорректный адрес', 'save: новый адрес проверяется');
    check(pg_error(static fn() => $writer->save('catalog/old_item', ['title' => 'Old 4', 'leaf_slug' => 'item'])) === 'Целевой адрес уже занят', 'save: целевой адрес уже занят');

    // копия страницы
    $srcFile = $site . '/content/catalog/p6.md';
    file_put_contents($srcFile, <<<'MD'
---
title: 'P6 PRO'
slug: catalog/p6
parent: catalog
order: 10
group: 1
template: product
published: true
description: 'Щитки P6'
images:
  - products/p6-1.webp
customizer: /customizer/blix/pads
menu: main
created_at: '2020-01-01T00:00:00+00:00'
updated_at: '2020-01-01T00:00:00+00:00'
---

## block: content

- Пункт **жирный**

## block: extra

Доп. блок
MD);
    file_put_contents($site . '/content/catalog/p6.en.md', "---\ntitle: P6 PRO EN\npublished: true\nimages:\n  - products/p6-en.webp\ncustomizer: /customizer/blix/pads\n---\n\n## block: content\n\n- Item EN\n");
    file_put_contents($site . '/content/catalog/p5.md', "---\ntitle: P5\nslug: catalog/p5\nparent: catalog\npublished: true\n---\n\nText\n");
    file_put_contents($site . '/content/catalog/p5.fr.md', "---\ntitle: P5 FR\npublished: false\n---\n\nTexte\n");

    $copy = $pages->duplicate('catalog/p6', 'P6 PRO копия', 'p6-copy', ['titles' => ['en' => 'P6 copy EN'], 'meta' => ['images' => null, 'order' => 40]]);
    check($copy === 'catalog/p6-copy', 'duplicate: полный адрес копии', $copy);
    $c = $renderer->parseFile($site . '/content/catalog/p6-copy.md');
    $fm = $c['front_matter'];
    check(($fm['title'] ?? '') === 'P6 PRO копия' && ($fm['slug'] ?? '') === 'catalog/p6-copy' && ($fm['parent'] ?? '') === 'catalog', 'duplicate: заголовок, slug, parent');
    check(($fm['published'] ?? null) === false, 'duplicate: копия — черновик');
    check(!array_key_exists('images', $fm) && ($fm['order'] ?? null) === 40, 'duplicate: meta — null убирает ключ, значение задаёт');
    check(($fm['customizer'] ?? '') === '/customizer/blix/pads' && ($fm['group'] ?? null) === 1 && ($fm['description'] ?? '') === 'Щитки P6' && ($fm['template'] ?? '') === 'product', 'duplicate: остальные поля скопированы');
    check(!array_key_exists('menu', $fm), 'duplicate: menu не копируется');
    check(($fm['created_at'] ?? '') !== '2020-01-01T00:00:00+00:00' && ($fm['updated_at'] ?? '') === ($fm['created_at'] ?? 'x'), 'duplicate: новые created_at/updated_at');
    check(($c['blocks'] ?? []) === ($renderer->parseFile($srcFile)['blocks'] ?? null), 'duplicate: блоки текста скопированы');
    $e = $renderer->parseFile($site . '/content/catalog/p6-copy.en.md');
    check(($e['front_matter']['title'] ?? '') === 'P6 copy EN' && !array_key_exists('images', $e['front_matter']) && ($e['front_matter']['customizer'] ?? '') === '/customizer/blix/pads', 'duplicate: перевод — свой заголовок, meta применена');
    check(($e['front_matter']['published'] ?? null) === true && !array_key_exists('slug', $e['front_matter']), 'duplicate: перевод сохраняет published, slug не добавляется');
    check(str_contains((string) ($e['blocks']['content'] ?? ''), 'Item EN'), 'duplicate: текст перевода скопирован');
    $orig = $renderer->parseFile($srcFile)['front_matter'];
    check(($orig['title'] ?? '') === 'P6 PRO' && ($orig['images'][0] ?? '') === 'products/p6-1.webp' && !empty($orig['published']), 'duplicate: оригинал не изменён');
    $loaded = $pages->load('catalog/p6-copy');
    check(($loaded['front_matter']['title'] ?? '') === 'P6 PRO копия', 'duplicate: копия загружается (кеш сброшен)');
    $children = array_map(static fn(array $p): string => (string) ($p['front_matter']['slug'] ?? $p['slug'] ?? ''), $pages->children('catalog'));
    check(in_array('catalog/p6-copy', $children, true) && !in_array('catalog/p6-copy.en', $children, true), 'duplicate: копия в дереве, перевод — не отдельная страница');

    // перевод: список языков и правка front matter перевода
    check($pages->translations('catalog/p6') === ['en'] && $pages->translations('catalog/p6-copy') === ['en'] && $pages->translations('catalog/item') === [], 'translations(): языки переводов по файлам');
    $pages->updateMeta('catalog/p6-copy', ['rows' => [1 => ['series' => 'x']]], 'en');
    $en2 = $renderer->parseFile($site . '/content/catalog/p6-copy.en.md')['front_matter'];
    check(($en2['rows'][1]['series'] ?? '') === 'x' && !array_key_exists('slug', $en2) && ($en2['title'] ?? '') === 'P6 copy EN', 'updateMeta(locale): пишет в перевод, slug не добавляет');
    check(!array_key_exists('rows', $renderer->parseFile($site . '/content/catalog/p6-copy.md')['front_matter']), 'updateMeta(locale): основной файл не тронут');
    check(pg_error(static fn() => $pages->updateMeta('catalog/p6-copy', ['a' => 1], '../x')) !== '' && pg_error(static fn() => $pages->updateMeta('catalog/item', ['a' => 1], 'en')) === 'Страница не найдена', 'updateMeta(locale): код языка и наличие файла проверяются');

    // перевод без своего заголовка, любой язык
    $pages->duplicate('catalog/p5', 'P5 копия', 'p5-copy');
    $fr = $renderer->parseFile($site . '/content/catalog/p5-copy.fr.md')['front_matter'];
    check(($fr['title'] ?? '') === 'P5 FR' && ($fr['published'] ?? null) === false, 'duplicate: без заголовка перевода — заголовок оригинала перевода');

    // занятость адреса и ошибки
    check(pg_error(static fn() => $pages->duplicate('catalog/p6', 'X', 'p5')) === 'Адрес уже занят', 'duplicate: занят .md');
    file_put_contents($site . '/content/catalog/ghost.en.md', "---\ntitle: Ghost\n---\n");
    check(pg_error(static fn() => $pages->duplicate('catalog/p6', 'X', 'ghost')) === 'Адрес уже занят', 'duplicate: занят только перевод .en.md');
    check(pg_error(static fn() => $pages->duplicate('catalog/p6', 'X', 'Bad_1')) === 'Некорректный адрес', 'duplicate: некорректный адрес');
    check(pg_error(static fn() => $pages->duplicate('catalog/p6', '  ', 'okay')) === 'Укажите заголовок', 'duplicate: пустой заголовок');
    check(pg_error(static fn() => $pages->duplicate('catalog/none', 'X', 'okay')) === 'Страница не найдена', 'duplicate: нет оригинала');
    check(pg_error(static fn() => $pages->duplicate('index', 'X', 'okay')) !== '', 'duplicate: главную нельзя');
    check(str_contains(pg_error(static fn() => $pages->duplicate('catalog/p6', 'X', 'okay', ['meta' => ['slug' => 'x']])), 'slug'), 'duplicate: meta не меняет slug');

    // откат: запись перевода сорвалась — основной файл копии удалён
    mkdir($site . '/content/catalog/broken.en.md');
    set_error_handler(static fn(): bool => true);
    try {
        $err = pg_error(static fn() => $pages->duplicate('catalog/p6', 'Broken', 'broken'));
    } finally {
        restore_error_handler();
    }
    check($err !== '' && !is_file($site . '/content/catalog/broken.md'), 'duplicate: откат при сбое на полпути', $err);
    check(is_file($srcFile) && is_file($site . '/content/catalog/p6.en.md'), 'duplicate: после сбоя оригинал на месте');
} finally {
    pg_rm($site);
}

out("\n{$passed} passed, {$failures} failed\n");
exit($failures > 0 ? 1 : 0);
