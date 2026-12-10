<?php

/**
 * Диалоги админки (dialog.js) без браузера: php tests/dialog.php
 * Проверяет подключение скрипта, API и что в ядре не осталось голых confirm()/prompt()/alert().
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$corePath = dirname(__DIR__);
$failures = 0;
$passed = 0;

function check(bool $ok, string $name, string $details = ''): void
{
    global $failures, $passed;
    if ($ok) {
        $passed++;
        fwrite(STDOUT, "  ok   {$name}\n");
        return;
    }
    $failures++;
    fwrite(STDOUT, "  FAIL {$name}" . ($details !== '' ? " — {$details}" : '') . "\n");
}

fwrite(STDOUT, "dialog.js\n");

$js = (string) file_get_contents($corePath . '/assets/js/dialog.js');
check($js !== '', 'assets/js/dialog.js есть');
foreach (['M.confirm = confirm', 'M.prompt = prompt', 'M.alert = alert', 'showModal', "'htmx:confirm'", 'data-mc-confirm', 'mc-confirm mc-dialog'] as $needle) {
    check(str_contains($js, $needle), "dialog.js содержит {$needle}");
}
check(str_contains($js, 'window.confirm(') && str_contains($js, 'window.prompt(') && str_contains($js, 'window.alert('), 'dialog.js откатывается к окнам браузера без <dialog>');
check(!preg_match('/<svg|\.svg\b/i', $js), 'dialog.js без SVG');

$layout = (string) file_get_contents($corePath . '/admin-panel/templates/layout.php');
$toastPos = strpos($layout, '/core/assets/js/toast.js');
$dialogPos = strpos($layout, '/core/assets/js/dialog.js');
check($dialogPos !== false, 'layout.php подключает dialog.js');
check($toastPos !== false && $dialogPos !== false && $dialogPos > $toastPos, 'dialog.js после toast.js');
check($dialogPos !== false && strpos($layout, 'alpine.min.js') > $dialogPos, 'dialog.js до Alpine и скриптов плагинов');

$skeleton = (string) file_get_contents($corePath . '/skeleton/themes/example/partials/scripts.php');
$d = strpos($skeleton, 'dialog.js');
$i = strpos($skeleton, 'inline-edit.js');
check($d !== false && $i !== false && $d < $i, 'тема-пример: dialog.js до inline-edit.js');

$menu = (string) file_get_contents($corePath . '/admin-panel/templates/menu/edit.php');
check(str_contains($menu, 'data-mc-confirm=') && str_contains($menu, 'data-mc-confirm-danger'), 'удаление меню — data-mc-confirm');

// В шаблонах и JS ядра нет браузерных окон, кроме откатов (рядом проверка Motorchk.* или внутри dialog.js)
$files = [];
foreach (['admin-panel/templates', 'assets/js', 'skeleton/themes'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($corePath . '/' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $name = $file->getPathname();
        if (preg_match('/\.(php|js)$/', $name) && !str_ends_with($name, '.min.js') && !str_ends_with($name, '/dialog.js')) {
            $files[] = $name;
        }
    }
}
$bare = [];
foreach ($files as $name) {
    foreach (file($name) ?: [] as $n => $line) {
        if (!preg_match('/(?<![\w.$])(?:window\.)?(confirm|prompt|alert)\s*\(/', $line)) {
            continue;
        }
        // откат: строка с окном браузера внутри ветки else после проверки Motorchk.*
        $context = implode('', array_slice(file($name) ?: [], max(0, $n - 4), 5));
        if (str_contains($line, 'window.') && str_contains($context, 'Motorchk')) {
            continue;
        }
        $bare[] = substr($name, strlen($corePath) + 1) . ':' . ($n + 1);
    }
}
check($bare === [], 'нет голых confirm/prompt/alert в ядре', implode(', ', $bare));

$inline = (string) file_get_contents($corePath . '/assets/js/inline-edit.js');
check(str_contains($inline, 'Motorchk.prompt'), 'inline-edit: ссылка через Motorchk.prompt');
check(str_contains($inline, 'addRange'), 'inline-edit: выделение восстанавливается после окна');

fwrite(STDOUT, "\n{$passed} passed, {$failures} failed\n");
exit($failures > 0 ? 1 : 0);
