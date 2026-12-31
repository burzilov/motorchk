<?php

class PageWriter
{
    public function __construct(
        private array $config,
        private Cache $cache,
        private PageLoader $pageLoader,
        private PageTree $pageTree,
        private MarkdownRenderer $renderer,
        private ?MenuWriter $menuWriter = null,
    ) {
    }

    public function setMenuWriter(MenuWriter $menuWriter): void
    {
        $this->menuWriter = $menuWriter;
    }

    public function create(string $title, string $leafSlug, ?string $parent, string $template = 'default'): string
    {
        if (!Slugifier::isValidLeaf($leafSlug)) {
            throw new InvalidArgumentException('Некорректный адрес');
        }

        $fullSlug = Slugifier::buildFullSlug($parent, $leafSlug);
        $filePath = $this->pageLoader->slugToPath($fullSlug);

        if (is_file($filePath)) {
            throw new InvalidArgumentException('Адрес уже занят');
        }

        $now = date('c');
        $frontMatter = [
            'title' => $title,
            'slug' => $fullSlug,
            'parent' => $parent,
            'order' => 0,
            'template' => $template,
            'published' => false,
            'description' => '',
            'og_title' => '',
            'og_description' => '',
            'og_image' => '',
            'scripts' => [],
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $rawBlocks = [
            'content' => "Текст страницы. Замените этот абзац.",
        ];

        FileWriter::write($filePath, $this->renderer->serialize($frontMatter, $rawBlocks));
        $this->invalidateAfterSave($fullSlug, false);

        return $fullSlug;
    }

    public function save(string $slug, array $data, ?string $body = null): void
    {
        $oldSlug = $slug;
        $leafSlug = $data['leaf_slug'] ?? Slugifier::leafFromSlug($slug);
        $parent = $data['parent'] ?? Slugifier::parentFromSlug($slug);

        if ($slug === 'index') {
            $newSlug = 'index';
            $parent = null;
        } else {
            $newSlug = Slugifier::buildFullSlug($parent, $leafSlug);
            // формат проверяется, только если адрес меняют: страницы со старым адресом (с «_») сохраняются как есть
            if ($leafSlug !== Slugifier::leafFromSlug($oldSlug) && !Slugifier::isValidLeaf($leafSlug)) {
                throw new InvalidArgumentException('Некорректный адрес');
            }
        }

        $oldPath = $this->pageLoader->slugToPath($oldSlug);
        if (!is_file($oldPath)) {
            throw new RuntimeException('Страница не найдена');
        }

        $existing = $this->renderer->parseFile($oldPath);
        $frontMatter = $existing['front_matter'];
        $rawBlocks = $body === null
            ? $existing['blocks']
            : $this->renderer->parse($body)['blocks'];

        $frontMatter['title'] = $data['title'] ?? $frontMatter['title'] ?? $newSlug;
        $frontMatter['slug'] = $newSlug;
        $frontMatter['parent'] = $parent;
        if (array_key_exists('order', $data)) {
            $frontMatter['order'] = (int) $data['order'];
        } else {
            $frontMatter['order'] = (int) ($frontMatter['order'] ?? 0);
        }
        $frontMatter['template'] = $data['template'] ?? $frontMatter['template'] ?? 'default';
        $frontMatter['published'] = !empty($data['published']);
        $frontMatter['description'] = $data['description'] ?? $frontMatter['description'] ?? '';
        $frontMatter['og_title'] = $data['og_title'] ?? $frontMatter['og_title'] ?? '';
        $frontMatter['og_description'] = $data['og_description'] ?? $frontMatter['og_description'] ?? '';
        $frontMatter['og_image'] = $data['og_image'] ?? $frontMatter['og_image'] ?? '';
        $frontMatter['scripts'] = PageScripts::normalize($data['scripts'] ?? $frontMatter['scripts'] ?? []);

        if (isset($data['extra']) && is_array($data['extra'])) {
            foreach ($data['extra'] as $key => $value) {
                if (!is_string($key) || PageFields::isReserved($key)) {
                    continue;
                }
                $frontMatter[$key] = $value;
            }
        }

        unset($frontMatter['menu']);
        $frontMatter['updated_at'] = date('c');
        $frontMatter['created_at'] = $frontMatter['created_at'] ?? date('c');

        $originalSlug = $oldSlug;
        if ($newSlug !== $oldSlug) {
            $this->rename($oldSlug, $newSlug);
        }

        $filePath = $this->pageLoader->slugToPath($newSlug);
        FileWriter::write($filePath, $this->renderer->serialize($frontMatter, $rawBlocks));
        $this->invalidateAfterSave($newSlug, true, $originalSlug !== $newSlug ? $originalSlug : null);
    }

    public function saveBlock(string $slug, string $blockName, string $markdown): void
    {
        if (!preg_match('/^\w+$/', $blockName)) {
            throw new InvalidArgumentException('Некорректное имя блока');
        }

        $filePath = $this->pageLoader->slugToPath($slug);
        if (!is_file($filePath)) {
            throw new RuntimeException('Страница не найдена');
        }

        $existing = $this->renderer->parseFile($filePath);
        $frontMatter = $existing['front_matter'];
        $rawBlocks = $existing['blocks'];
        $rawBlocks[$blockName] = $markdown;
        $frontMatter['updated_at'] = date('c');

        FileWriter::write($filePath, $this->renderer->serialize($frontMatter, $rawBlocks));
        $this->invalidateAfterSave($slug, true);
    }

    /**
     * Inline-edit на странице перевода (с 0.10.0): блок пишется в файл перевода {slug}.{язык}.md.
     *
     * Файл перевода есть и опубликован — заменяется (или добавляется) один блок его текста, updated_at;
     * остальной front matter не трогается. Файл есть, но снят с публикации — ошибка, файл не меняется.
     * Файла нет — он создаётся: front matter только published: true, title из оригинала (если есть)
     * и updated_at; текст — все блоки оригинала, чтобы остальные блоки не пропали, с заменённым
     * правленым блоком. Общие поля (фото, ссылки, шаблон…) в перевод не записываются: они берутся из оригинала.
     * Язык должен быть языком перевода из списка службы locale.
     */
    public function saveTranslationBlock(string $slug, string $locale, string $blockName, string $markdown): void
    {
        if (!preg_match('/^\w+$/', $blockName)) {
            throw new InvalidArgumentException('Некорректное имя блока');
        }
        $locale = strtolower(trim($locale));
        if (!preg_match(SiteLocale::PATTERN, $locale) || !in_array($locale, SiteLocale::translationLocales(), true)) {
            throw new InvalidArgumentException('Неизвестный язык страницы');
        }
        $slug = trim($slug, '/');
        if ($slug === '') {
            $slug = 'index';
        }
        foreach (explode('/', $slug) as $segment) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $segment)) {
                throw new InvalidArgumentException('Некорректный адрес страницы');
            }
        }
        if (PageLoader::translationLocale($slug, SiteLocale::translationLocales()) !== null) {
            throw new InvalidArgumentException('Некорректный адрес страницы');
        }

        $originalPath = $this->pageLoader->slugToPath($slug);
        if (!is_file($originalPath)) {
            throw new RuntimeException('Страница не найдена');
        }
        $translationPath = $this->pageLoader->slugToPath($slug, $locale);
        $contentRoot = realpath((string) $this->config['content_path']);
        $dir = realpath(dirname($translationPath));
        if ($contentRoot === false || $dir === false || !str_starts_with($dir . '/', rtrim($contentRoot, '/') . '/')) {
            throw new InvalidArgumentException('Некорректный адрес страницы');
        }
        if (is_link($translationPath)) {
            throw new InvalidArgumentException('Некорректный адрес страницы');
        }

        if (is_file($translationPath)) {
            $existing = $this->renderer->parseFile($translationPath);
            $frontMatter = $existing['front_matter'];
            if (empty($frontMatter['published'])) {
                throw new RuntimeException('Перевод снят с публикации — блок не сохранён. Опубликуйте перевод или правьте файл вручную.');
            }
            $rawBlocks = $existing['blocks'];
        } else {
            $original = $this->renderer->parseFile($originalPath);
            $frontMatter = ['published' => true];
            if (array_key_exists('title', $original['front_matter'])) {
                $frontMatter['title'] = $original['front_matter']['title'];
            }
            $rawBlocks = $original['blocks'];
        }

        $rawBlocks[$blockName] = $markdown;
        $frontMatter['updated_at'] = date('c');

        FileWriter::write($translationPath, $this->renderer->serialize($frontMatter, $rawBlocks));
        $this->cache->delete('page:' . $slug . '@' . $locale);
        $this->invalidateAfterSave($slug, false);
    }

    public function rename(string $oldSlug, string $newSlug): void
    {
        if ($oldSlug === $newSlug) {
            return;
        }

        $oldPath = $this->pageLoader->slugToPath($oldSlug);
        $newPath = $this->pageLoader->slugToPath($newSlug);

        if (!is_file($oldPath)) {
            throw new RuntimeException('Страница не найдена');
        }

        if (is_file($newPath)) {
            throw new InvalidArgumentException('Целевой адрес уже занят');
        }

        $dir = dirname($newPath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать директорию');
        }

        rename($oldPath, $newPath);

        $descendants = $this->pageTree->collectDescendantSlugs($oldSlug);
        foreach ($descendants as $childSlug) {
            $childNewSlug = preg_replace('#^' . preg_quote($oldSlug, '#') . '/#', $newSlug . '/', $childSlug);
            $childOldPath = $this->pageLoader->slugToPath($childSlug);
            $childNewPath = $this->pageLoader->slugToPath($childNewSlug);

            $childDir = dirname($childNewPath);
            if (!is_dir($childDir) && !mkdir($childDir, 0775, true) && !is_dir($childDir)) {
                throw new RuntimeException('Не удалось создать директорию');
            }

            rename($childOldPath, $childNewPath);

            $parsed = $this->renderer->parseFile($childNewPath);
            $fm = $parsed['front_matter'];
            $fm['slug'] = $childNewSlug;
            $fm['parent'] = Slugifier::parentFromSlug($childNewSlug);
            $fm['updated_at'] = date('c');
            FileWriter::write($childNewPath, $this->renderer->serialize($fm, $parsed['blocks']));

            $this->cache->delete('page:' . $childSlug);
            $this->cache->delete('page:' . $childNewSlug);
        }

        if ($this->menuWriter) {
            $this->menuWriter->renameSlug($oldSlug, $newSlug);
            foreach ($descendants as $childSlug) {
                $childNewSlug = preg_replace('#^' . preg_quote($oldSlug, '#') . '/#', $newSlug . '/', $childSlug);
                $this->menuWriter->renameSlug($childSlug, $childNewSlug);
            }
        }

        $this->cache->delete('page:' . $oldSlug);
        $this->cache->delete('page:' . $newSlug);
        $this->cache->delete('pages:tree');
        if ($this->menuWriter) {
            $this->menuWriter->invalidateAllMenuCaches();
        }
    }

    public function delete(string $slug): array
    {
        $deletedSlugs = array_merge([$slug], $this->pageTree->collectDescendantSlugs($slug));

        foreach (array_reverse($deletedSlugs) as $deleteSlug) {
            $path = $this->pageLoader->slugToPath($deleteSlug);
            if (is_file($path)) {
                unlink($path);
            }
            $this->cache->delete('page:' . $deleteSlug);
        }

        $this->cleanupEmptyDirs($this->config['content_path']);

        if ($this->menuWriter) {
            $this->menuWriter->removeSlugs($deletedSlugs);
        }

        $this->cache->delete('pages:tree');
        if ($this->menuWriter) {
            $this->menuWriter->invalidateAllMenuCaches();
        }

        return $deletedSlugs;
    }

    /**
     * Копия страницы под новым адресом: файл основного языка и все его переводы рядом ({slug}.{язык}.md).
     * Копия — черновик (published: false у основного файла; переводы сохраняют свой флаг, но видны,
     * только когда опубликован оригинал), created_at/updated_at — текущее время, menu не копируется.
     * Текст (блоки) и остальной front matter копируются как есть; $options['meta'] — правки для всех
     * копий: ключ → значение, null — убрать ключ. Нельзя: slug, parent, created_at, updated_at.
     * $options['titles'] — заголовки переводов по коду языка (пусто — заголовок перевода оригинала).
     * $options['parent'] — родитель копии (по умолчанию — родитель оригинала).
     * Адрес занят, если есть {адрес}.md или любой {адрес}.{язык}.md. При сбое записи уже созданные файлы удаляются.
     *
     * @param array{meta?: array<string, mixed>, titles?: array<string, string>, parent?: ?string} $options
     */
    public function duplicate(string $sourceSlug, string $title, string $leafSlug, array $options = []): string
    {
        $sourceSlug = trim($sourceSlug, '/');
        if ($sourceSlug === '' || $sourceSlug === 'index') {
            throw new InvalidArgumentException('Главную страницу копировать нельзя');
        }
        $title = trim($title);
        if ($title === '') {
            throw new InvalidArgumentException('Укажите заголовок');
        }
        $leafSlug = trim($leafSlug);
        if (!Slugifier::isValidLeaf($leafSlug)) {
            throw new InvalidArgumentException('Некорректный адрес');
        }
        $meta = (array) ($options['meta'] ?? []);
        foreach (['slug', 'parent', 'created_at', 'updated_at'] as $key) {
            if (array_key_exists($key, $meta)) {
                throw new InvalidArgumentException('duplicate(): нельзя задавать «' . $key . '»');
            }
        }
        $titles = (array) ($options['titles'] ?? []);

        $sourcePath = $this->pageLoader->slugToPath($sourceSlug);
        if (!is_file($sourcePath)) {
            throw new RuntimeException('Страница не найдена');
        }
        $parent = array_key_exists('parent', $options)
            ? (($options['parent'] ?? '') !== '' ? trim((string) $options['parent'], '/') : null)
            : Slugifier::parentFromSlug($sourceSlug);
        $newSlug = Slugifier::buildFullSlug($parent, $leafSlug);
        $newPath = $this->pageLoader->slugToPath($newSlug);
        if (is_file($newPath) || self::translationFiles($newPath) !== []) {
            throw new InvalidArgumentException('Адрес уже занят');
        }

        $now = date('c');
        $build = function (string $path, ?string $locale) use ($title, $titles, $meta, $newSlug, $parent, $now): string {
            $parsed = $this->renderer->parseFile($path);
            $fm = $parsed['front_matter'];
            if ($locale === null) {
                $fm['title'] = $title;
                $fm['slug'] = $newSlug;
                $fm['parent'] = $parent;
                $fm['published'] = false;
            } else {
                $own = trim((string) ($titles[$locale] ?? ''));
                if ($own !== '') {
                    $fm['title'] = $own;
                }
                foreach (['slug' => $newSlug, 'parent' => $parent] as $key => $value) {
                    if (array_key_exists($key, $fm)) {
                        $fm[$key] = $value;
                    }
                }
            }
            unset($fm['menu']);
            foreach ($meta as $key => $value) {
                if (!is_string($key) || $key === '') {
                    continue;
                }
                if ($value === null) {
                    unset($fm[$key]);
                } else {
                    $fm[$key] = $value;
                }
            }
            $fm['created_at'] = $now;
            $fm['updated_at'] = $now;

            return $this->renderer->serialize($fm, $parsed['blocks']);
        };

        // всё содержимое собирается до первой записи: ошибка разбора не оставит половину копии
        $writes = [$newPath => $build($sourcePath, null)];
        foreach (self::translationFiles($sourcePath) as $locale => $path) {
            $writes[substr($newPath, 0, -3) . '.' . $locale . '.md'] = $build($path, $locale);
        }

        $dir = dirname($newPath);
        $createdDir = !is_dir($dir);
        if ($createdDir && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать директорию');
        }
        $written = [];
        try {
            foreach ($writes as $path => $content) {
                if (is_file($path)) {
                    throw new InvalidArgumentException('Адрес уже занят');
                }
                FileWriter::write($path, $content);
                $written[] = $path;
            }
        } catch (Throwable $e) {
            foreach ($written as $path) {
                @unlink($path);
            }
            if ($createdDir) {
                $this->cleanupEmptyDirs($dir);
                @rmdir($dir);
            }
            throw $e;
        }

        foreach (array_keys(self::translationFiles($newPath)) as $locale) {
            $this->cache->delete('page:' . $newSlug . '@' . $locale);
        }
        $this->invalidateAfterSave($newSlug, false);

        return $newSlug;
    }

    /**
     * Коды языков, на которые у страницы есть файл перевода ({slug}.{язык}.md), по алфавиту.
     *
     * @return list<string>
     */
    public function translationLocales(string $slug): array
    {
        return array_keys(self::translationFiles($this->pageLoader->slugToPath(trim($slug, '/'))));
    }

    /**
     * Файлы переводов рядом с файлом страницы: about.md → ['en' => '…/about.en.md'].
     *
     * @return array<string, string>
     */
    private static function translationFiles(string $pagePath): array
    {
        $base = substr($pagePath, 0, -3);
        $out = [];
        foreach (glob(addcslashes($base, '*?[]') . '.*.md') ?: [] as $file) {
            $code = substr($file, strlen($base) + 1, -3);
            if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $code)) {
                $out[$code] = $file;
            }
        }
        ksort($out);

        return $out;
    }

    public function updateSiblingOrder(?string $parent, array $slugsInOrder): void
    {
        $position = 0;
        foreach ($slugsInOrder as $slug) {
            if (!is_string($slug) || $slug === '') {
                continue;
            }

            $nodeParent = Slugifier::parentFromSlug($slug);
            if ($nodeParent !== $parent) {
                continue;
            }

            $this->updateMeta($slug, ['order' => $position * 10]);
            $position++;
        }

        $this->cache->delete('pages:tree');
    }

    /**
     * Частичное обновление front matter: меняются только ключи из $meta.
     * Нельзя менять slug, parent, created_at. Блоки Markdown не затрагиваются.
     * Неизвестные ядру ключи сохраняются — плагины пишут сюда свои поля.
     * $locale (с 0.8.11) — правка файла перевода {slug}.{язык}.md; slug в нём не записывается.
     *
     * @param array<string, mixed> $meta
     */
    public function updateMeta(string $slug, array $meta, ?string $locale = null): void
    {
        if ($meta === []) {
            return;
        }

        $forbidden = ['slug', 'parent', 'created_at'];
        foreach ($forbidden as $key) {
            if (array_key_exists($key, $meta)) {
                throw new InvalidArgumentException('updateMeta(): нельзя менять «' . $key . '»');
            }
        }

        if ($locale !== null && !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $locale)) {
            throw new InvalidArgumentException('updateMeta(): некорректный код языка');
        }
        $path = $this->pageLoader->slugToPath($slug, $locale);
        if (!is_file($path)) {
            throw new RuntimeException('Страница не найдена');
        }

        $fp = fopen($path, 'c+');
        if ($fp === false) {
            throw new RuntimeException('Не удалось открыть файл: ' . $path);
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать файл: ' . $path);
            }

            $raw = stream_get_contents($fp);
            if ($raw === false) {
                throw new RuntimeException('Не удалось прочитать файл: ' . $path);
            }

            $parsed = $this->renderer->parse($raw);
            $frontMatter = $parsed['front_matter'];
            foreach ($meta as $key => $value) {
                if (!is_string($key) || $key === '') {
                    continue;
                }
                if ($value === null) {
                    unset($frontMatter[$key]);
                    continue;
                }
                $frontMatter[$key] = $value;
            }
            $frontMatter['updated_at'] = date('c');
            if ($locale === null) {
                $frontMatter['slug'] = $slug;
            }
            unset($frontMatter['menu']);

            $content = $this->renderer->serialize($frontMatter, $parsed['blocks']);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $content);
            fflush($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }

        if ($locale !== null) {
            $this->cache->delete('page:' . $slug . '@' . $locale);
        }
        $this->invalidateAfterSave($slug, true);
    }

    private function invalidateAfterSave(string $slug, bool $checkMenu, ?string $oldSlug = null): void
    {
        $this->cache->delete('page:' . $slug);
        if ($oldSlug) {
            $this->cache->delete('page:' . $oldSlug);
        }
        $this->cache->delete('pages:tree');
        if ($this->menuWriter) {
            $this->menuWriter->invalidateAllMenuCaches();
        }
    }

    private function cleanupEmptyDirs(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->cleanupEmptyDirs($path);
                if ($this->isDirEmpty($path)) {
                    rmdir($path);
                }
            }
        }
    }

    private function isDirEmpty(string $dir): bool
    {
        $items = scandir($dir);

        return $items !== false && count($items) <= 2;
    }
}
