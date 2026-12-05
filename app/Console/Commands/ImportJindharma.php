<?php

namespace App\Console\Commands;

use App\Models\Album;
use App\Models\AlbumPhoto;
use App\Models\Category;
use App\Models\Content;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\ContentType;
use App\Models\Page;
use App\Models\Saint;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Imports content from the old WordPress site jindharma.com (public REST API).
 *
 *   php artisan jindharma:import posts --page=1 --per=20     (news, in batches)
 *   php artisan jindharma:import pdfs | pages | saints | videos | audio | photos
 *   php artisan jindharma:import all                          (everything, one go)
 *   --download-files   also download PDFs (by default they stay linked to jindharma.com)
 *
 * Safe to run again: every imported item is remembered in storage/app/jindharma-import/map.json
 * and updated instead of duplicated. A copy of the SQLite database is made before the first run.
 */
class ImportJindharma extends Command
{
    protected $signature = 'jindharma:import
        {step=all : posts|pdfs|pages|saints|videos|audio|photos|menu|hero|all}
        {--page=1 : For posts: which batch}
        {--per=20 : For posts: items per batch}
        {--download-files : Also download PDF files (≈1.3 GB) instead of linking to jindharma.com}';

    protected $description = 'Import news, pages, PDFs, saints, videos, audio and photos from jindharma.com';

    private const API = 'https://jindharma.com/wp-json/wp/v2/';
    private const SOURCE_TAG = 'jindharma.com';

    /** Pages handled by their own step (or empty) — not copied as CMS pages. */
    private const SKIP_PAGES = ['home', 'news', 'contact-us', 'pdf', 'pdf-2', 'video-gallery', 'dhyaan-saamaayik', 'audio', 'gallery', 'photo'];

    /** Pages that become Aarti / Stotra (stuti) content instead of CMS pages. */
    private const STUTI_PAGES = ['aaratee', 'abhishek', 'poojan'];

    private array $map = [];
    private string $mapFile;
    private array $typeIds = [];
    private array $catIds = [];

    public function handle(): int
    {
        @set_time_limit(0);
        $this->mapFile = storage_path('app/jindharma-import/map.json');
        File::ensureDirectoryExists(dirname($this->mapFile));
        $this->map = File::exists($this->mapFile) ? (json_decode(File::get($this->mapFile), true) ?: []) : [];
        $this->backupDatabaseOnce();

        $this->typeIds = ContentType::pluck('id', 'slug')->all();
        $this->catIds = Category::pluck('id', 'slug')->all();

        $step = $this->argument('step');
        $steps = $step === 'all' ? ['posts', 'pdfs', 'pages', 'saints', 'videos', 'audio', 'photos'] : [$step];

        foreach ($steps as $s) {
            $method = 'import' . ucfirst($s);
            if (!method_exists($this, $method)) {
                $this->error("Unknown step: {$s}");
                return self::FAILURE;
            }
            $this->info("== {$s} ==");
            $this->$method($step === 'all');
            $this->saveMap();
        }

        $this->info('Done.');
        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ steps

    /** WordPress posts → News (समाचार) */
    private function importPosts(bool $all = false): void
    {
        $per = max(1, min(100, (int) $this->option('per')));
        $page = max(1, (int) $this->option('page'));

        do {
            [$posts, $totalPages, $total] = $this->wpPaged('posts', ['per_page' => $per, 'page' => $page, '_embed' => 'wp:featuredmedia', 'orderby' => 'date', 'order' => 'desc']);
            $this->line("posts batch {$page}/{$totalPages} (total {$total})");

            foreach ($posts as $p) {
                $title = $this->plain($p['title']['rendered'] ?? '');
                [$html, $videos, $pdfs, $firstImg] = $this->clean($p['content']['rendered'] ?? '', 'news');
                $featured = $this->featuredFromEmbed($p, 'news') ?? $firstImg;

                $content = $this->upsertContent('post:' . $p['id'], [
                    'content_type_id' => $this->typeIds['news'] ?? null,
                    'category_id' => $this->newsCategory($title . ' ' . strip_tags($html)),
                    'title' => ['hi' => $title],
                    'slug' => $this->slug($title, 'news', $p['id']),
                    'publish_date' => substr($p['date'] ?? now(), 0, 10),
                    'short_description' => ['hi' => Str::limit($this->plain($p['excerpt']['rendered'] ?? strip_tags($html)), 220)],
                    'full_description' => ['hi' => $html],
                    'featured_image' => $featured,
                    'videos' => $videos ?: null,
                    'pdfs' => $pdfs ?: null,
                ]);
                $this->line("  ✓ news #{$content->id} {$title}");
            }
            $page++;
        } while ($all && $page <= $totalPages);

        if (!$all && $page <= $totalPages) {
            $this->warn("More posts left: run again with --page={$page}");
        }
    }

    /** Every PDF in the WordPress media library → PDF library (as granth / stuti / bhajan) */
    private function importPdfs(bool $all = false): void
    {
        // Titles people see on the old PDF pages are better than file names
        $linkTitles = [];
        foreach ($this->wpAll('pages', ['_fields' => 'id,content']) as $pg) {
            $dom = $this->dom($pg['content']['rendered'] ?? '');
            $heading = null;
            foreach ((new \DOMXPath($dom))->query('//h1|//h2|//h3|//h4|//h5|//h6|//a[@href]') as $el) {
                $text = trim(preg_replace('/\s+/u', ' ', $el->textContent));
                if ($el->tagName !== 'a') {
                    $heading = $text !== '' ? $text : $heading;
                    continue;
                }
                $href = $this->absUrl($el->getAttribute('href'));
                if (!preg_match('/\.pdf(\?|$)/i', $href)) continue;
                $key = $this->normUrl($href);
                $good = $heading ?? (!$this->isGenericText($text) && !$this->looksLikeFileName($text, $href) ? $text : null);
                if ($good && !isset($linkTitles[$key])) {
                    $linkTitles[$key] = $good;
                }
            }
        }

        foreach ($this->wpAll('media', ['mime_type' => 'application/pdf', '_fields' => 'id,date,title,source_url,media_details']) as $m) {
            $url = $m['source_url'];
            $title = $linkTitles[$this->normUrl($url)] ?? $this->titleFromFile($this->plain($m['title']['rendered'] ?? '') ?: basename($url));
            $size = isset($m['media_details']['filesize']) ? $this->human($m['media_details']['filesize']) : null;
            $fileUrl = $this->option('download-files') ? ($this->download($url, 'pdf') ?? $url) : $url;
            $type = $this->guessType($title);

            $c = $this->upsertContent('pdf:' . $m['id'], [
                'content_type_id' => $this->typeIds[$type] ?? $this->typeIds['granth'],
                'category_id' => null,
                'title' => ['hi' => $title],
                'slug' => $this->slug($title, 'pdf', $m['id']),
                'publish_date' => substr($m['date'] ?? now(), 0, 10),
                'short_description' => ['hi' => $title . ' — PDF'],
                'full_description' => ['hi' => '<p>' . e($title) . '</p>'],
                'pdfs' => [['title' => $title, 'url' => $fileUrl, 'size' => $size]],
            ]);
            $this->line("  ✓ pdf #{$c->id} [{$type}] {$title}");
        }
    }

    /** Text pages → CMS pages (/pages/{slug}); आरती, अभिषेक, पूजन → Aarti / Stotra */
    private function importPages(bool $all = false): void
    {
        foreach ($this->wpAll('pages', ['_fields' => 'id,slug,date,title,content']) as $pg) {
            $slug = urldecode($pg['slug']);
            $title = $this->plain($pg['title']['rendered'] ?? '');
            if (in_array($slug, self::SKIP_PAGES, true) || $this->isSaintPage($title)) {
                continue;
            }
            [$html, $videos, $pdfs, $firstImg] = $this->clean($pg['content']['rendered'] ?? '', 'pages');
            if (mb_strlen(trim(strip_tags($html))) < 40 && !$pdfs && !$firstImg) {
                $this->line("  – skipped (empty): {$title}");
                continue;
            }

            if (in_array($slug, self::STUTI_PAGES, true)) {
                $c = $this->upsertContent('page:' . $pg['id'], [
                    'content_type_id' => $this->typeIds['stuti'] ?? $this->typeIds['bhajan'],
                    'title' => ['hi' => $title],
                    'slug' => $this->slug($title, 'stuti', $pg['id']),
                    'publish_date' => substr($pg['date'] ?? now(), 0, 10),
                    'short_description' => ['hi' => Str::limit($this->plain(strip_tags($html)), 220)],
                    'full_description' => ['hi' => $html],
                    'featured_image' => $firstImg,
                    'videos' => $videos ?: null,
                    'pdfs' => $pdfs ?: null,
                ]);
                $this->line("  ✓ stuti #{$c->id} {$title}");
                continue;
            }

            $key = 'page:' . $pg['id'];
            $data = [
                'title' => ['hi' => $title],
                'slug' => preg_match('/^[a-z0-9-]+$/', $slug) ? Str::limit($slug, 60, '') : $this->slug($title, 'page', $pg['id']),
                'content' => ['hi' => $html],
                'featured_image' => $firstImg,
                'is_active' => true,
                'show_on_website' => true,
            ];
            $page = isset($this->map[$key]) ? Page::find($this->map[$key]) : null;
            if ($page) {
                $page->fill($data)->save();
            } else {
                if (Page::where('slug', $data['slug'])->exists()) {
                    $data['slug'] .= '-' . $pg['id'];
                }
                $page = Page::create($data);
                $this->map[$key] = $page->id;
            }
            $this->line("  ✓ page #{$page->id} /pages/{$page->slug} {$title}");
        }
    }

    /** Saint profile pages → संत */
    private function importSaints(bool $all = false): void
    {
        foreach ($this->wpAll('pages', ['_fields' => 'id,slug,title,content']) as $pg) {
            $name = $this->plain($pg['title']['rendered'] ?? '');
            if (!$this->isSaintPage($name)) {
                continue;
            }
            [$html, , , $photo] = $this->clean($pg['content']['rendered'] ?? '', 'saints');
            $key = 'saint:' . $pg['id'];

            // Never overwrite a saint that already exists on the new site (e.g. Acharya Vidyasagar Ji)
            $core = preg_replace('/[^a-z]/', '', str_ireplace(['param', 'pujya', 'shri', 'maharaj', 'acharya', 'muni', '108', ' ji'], '', Str::lower($name)));
            $existing = (!isset($this->map[$key]) && strlen($core) >= 6)
                ? Saint::all()->first(fn($s) => str_contains(preg_replace('/[^a-z]/', '', Str::lower($s->getLocalized('name', 'en'))), $core))
                : null;
            if ($existing) {
                $this->line("  = exists, not changed: {$name}");
                continue;
            }

            $data = [
                'name' => ['hi' => $name, 'en' => $name],
                'title' => ['hi' => 'परम पूज्य', 'en' => 'Param Pujya'],
                'photo' => $photo,
                'introduction' => ['hi' => Str::limit($this->plain(strip_tags($html)), 400)],
                'biography' => ['hi' => $html],
                'is_active' => true,
                'show_on_website' => true,
                'slug' => Str::slug($name),
            ];
            $saint = isset($this->map[$key]) ? Saint::find($this->map[$key]) : null;
            if ($saint) {
                $saint->fill($data)->save();
            } else {
                $saint = Saint::create($data);
                $this->map[$key] = $saint->id;
            }
            $this->line("  ✓ saint #{$saint->id} {$name}");
        }
    }

    /** YouTube videos on "Video Gallery" and "ध्यान / सामायिक" → videos (as pravachan) */
    private function importVideos(bool $all = false): void
    {
        foreach ($this->wpAll('pages', ['_fields' => 'id,slug,content', 'slug' => 'video-gallery,dhyaan-saamaayik']) as $pg) {
            $ids = $this->youtubeIds($pg['content']['rendered'] ?? '');
            $this->line('  ' . urldecode($pg['slug']) . ': ' . count($ids) . ' videos');
            foreach ($ids as $yt) {
                $title = $this->youtubeTitle($yt) ?? ('वीडियो ' . $yt);
                $c = $this->upsertContent('yt:' . $yt, [
                    'content_type_id' => $this->typeIds['pravachan'] ?? null,
                    'category_id' => urldecode($pg['slug']) === 'dhyaan-saamaayik' ? ($this->catIds['adhyatma'] ?? null) : null,
                    'title' => ['hi' => $title],
                    'slug' => $this->slug($title, 'video', $yt),
                    'short_description' => ['hi' => $title],
                    'full_description' => ['hi' => '<div class="ratio ratio-16x9"><iframe src="https://www.youtube.com/embed/' . $yt . '" title="' . e($title) . '" allowfullscreen loading="lazy"></iframe></div>'],
                    'featured_image' => 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg',
                    'videos' => ['https://www.youtube.com/watch?v=' . $yt],
                ]);
                $this->line("  ✓ video #{$c->id} {$title}");
            }
        }
    }

    /** MP3 files on the "Audio" page → भजन (audio downloaded) */
    private function importAudio(bool $all = false): void
    {
        $titles = [];
        foreach ($this->wpAll('pages', ['_fields' => 'id,content', 'slug' => 'audio']) as $pg) {
            foreach ($this->links($pg['content']['rendered'] ?? '') as [$href, $text]) {
                if (preg_match('/\.mp3(\?|$)/i', $href) && $text !== '' && !preg_match('#^https?://#', $text)) {
                    $titles[$this->normUrl($href)] = $text;
                }
            }
        }
        foreach ($this->wpAll('media', ['media_type' => 'audio', '_fields' => 'id,date,title,source_url']) as $m) {
            $title = $titles[$this->normUrl($m['source_url'])] ?? ($this->plain($m['title']['rendered'] ?? '') ?: $this->titleFromFile(basename($m['source_url'])));
            if (preg_match('/^audio\s*\d*\s*\((\d+)\)$/i', $title, $mm)) {
                $title = 'ऑडियो ' . $mm[1]; // the old site has no names for these files
            }
            $file = $this->download($m['source_url'], 'audio') ?? $m['source_url'];
            $c = $this->upsertContent('audio:' . $m['id'], [
                'content_type_id' => $this->typeIds['bhajan'] ?? null,
                'title' => ['hi' => $title],
                'slug' => $this->slug($title, 'audio', $m['id']),
                'publish_date' => substr($m['date'] ?? now(), 0, 10),
                'short_description' => ['hi' => $title],
                'full_description' => ['hi' => '<p>' . e($title) . '</p>'],
                'audios' => [$file],
            ]);
            $this->line("  ✓ audio #{$c->id} {$title}");
        }
    }

    /** "Photo" page → one photo album */
    private function importPhotos(bool $all = false): void
    {
        foreach ($this->wpAll('pages', ['_fields' => 'id,content', 'slug' => 'photo']) as $pg) {
            $dom = $this->dom($pg['content']['rendered'] ?? '');
            $srcs = [];
            foreach ($dom->getElementsByTagName('img') as $img) {
                $srcs[] = $img;
            }
            if (!$srcs) continue;

            $key = 'album:' . $pg['id'];
            $album = isset($this->map[$key]) ? Album::find($this->map[$key]) : null;
            if (!$album) {
                $album = Album::create([
                    'name' => ['hi' => 'जिनधर्म डॉट कॉम फोटो संग्रह', 'en' => 'Jindharma.com photos'],
                    'category' => ['hi' => 'फोटो संग्रह'],
                    'cover_image' => null,
                    'is_active' => true,
                    'show_on_website' => true,
                ]);
                $this->map[$key] = $album->id;
            }
            foreach ($srcs as $i => $img) {
                $local = $this->downloadImage($img, 'photos');
                if (!$local) continue;
                AlbumPhoto::firstOrCreate(['album_id' => $album->id, 'photo_path' => $local], ['caption' => ['hi' => ''], 'is_active' => true, 'display_order' => $i + 1]);
                if (!$album->cover_image) {
                    $album->cover_image = $local;
                    $album->save();
                }
            }
            $this->line("  ✓ album #{$album->id} with " . count($srcs) . ' photos');
        }
    }

    /**
     * Put the imported pages into the header menu, under the sections they belong to.
     * Safe to run again: an item whose URL is already in the menu is left alone.
     */
    private function importMenu(bool $all = false): void
    {
        $menu = Menu::where('location', 'header')->first();
        if (!$menu) {
            $this->warn('No header menu found.');
            return;
        }
        $items = MenuItem::where('menu_id', $menu->id)->get();
        $parentByUrl = fn(array $urls) => $items->whereNull('parent_id')->first(fn($i) => in_array($i->url, $urls, true));
        $pageUrl = function (string $slug): ?string {
            $page = Page::where('slug', $slug)->first();
            return $page ? '/pages/' . $page->slug : null;
        };
        $pageUrlById = function (int $wpId): ?string {
            $id = $this->map['page:' . $wpId] ?? null;
            $page = $id ? Page::find($id) : null;
            return $page ? '/pages/' . $page->slug : null;
        };

        // [parent URL(s), [hi, en, url], ...] — "first" items go at the top of an empty dropdown
        $plan = [
            [['/granths', '/granth'], [
                ['प्रवचन (लिखित)', 'Written Pravachans', $pageUrl('pravachan')],
                ['आलेख', 'Articles', $pageUrl('article')],
                ['कविताएँ / भजन / हाइकू', 'Poems & Haiku', $pageUrl('aahardaan')],
                ['पंचकल्याणक विधान', 'Panchkalyanak Vidhan', $pageUrl('panchakalyaanak-vidhaan')],
                ['सूतक नियम', 'Sutak Rules', $pageUrl('sootak-sudhar')],
                ['ज्योतिष एवं वास्तु', 'Jyotish & Vastu', $pageUrl('jyotish-vastushastra')],
                ['जैन शब्दकोश', 'Jain Dictionary', $pageUrl('jain-dictionary')],
                ['पाठशाला', 'Pathshala', $pageUrl('pathshala')],
            ], null],
            [['/sants', '/sant'], [
                ['साधु परिचय', 'Sadhu Introduction', $pageUrl('sadhu-introduction')],
                ['जीवन परिचय', 'Jivan Parichay', $pageUrl('jivan-parichay')],
            ], ['सभी संत', 'All Saints', '/sants']],
            [['/events'], [
                ['कार्यक्रम मेमोरी', 'Event Memories', $pageUrl('karyakram-memory')],
                ['कार्यक्रम मेमोरी 2', 'Event Memories 2', $pageUrl('karyakram-memory-2')],
                ['कार्यक्रम मेमोरी 3', 'Event Memories 3', $pageUrlById(27602)],
                ['गुरुचरण चिह्न प्रतिष्ठा महोत्सव', 'Gurucharan Chinh Pratishtha', $pageUrlById(30428)],
                ['महावीर जन्म कल्याणक महोत्सव', 'Mahavir Janm Kalyanak', $pageUrlById(30341)],
            ], ['सभी कार्यक्रम', 'All Events', '/events']],
        ];

        foreach ($plan as [$parentUrls, $children, $first]) {
            $parent = $parentByUrl($parentUrls);
            if (!$parent) {
                $this->warn('  ! menu section not found: ' . implode(', ', $parentUrls));
                continue;
            }
            $existing = MenuItem::where('parent_id', $parent->id)->pluck('url')->all();
            $order = (int) MenuItem::where('parent_id', $parent->id)->max('display_order');

            // A section that had no dropdown gets an "All …" link first, so its own page stays reachable
            if ($first && !$existing) {
                MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $parent->id, 'label' => ['hi' => $first[0], 'en' => $first[1]], 'url' => $first[2], 'type' => 'internal', 'target' => '_self', 'display_order' => ++$order]);
                $existing[] = $first[2];
                $this->line("  ✓ {$first[0]}");
            }
            foreach ($children as [$hi, $en, $url]) {
                if (!$url || in_array($url, $existing, true)) {
                    continue;
                }
                MenuItem::create(['menu_id' => $menu->id, 'parent_id' => $parent->id, 'label' => ['hi' => $hi, 'en' => $en], 'url' => $url, 'type' => 'internal', 'target' => '_self', 'display_order' => ++$order]);
                $existing[] = $url;
                $this->line("  ✓ {$hi} → {$url}");
            }
        }
    }

    /** Home page hero photo of Acharya Shri Vidyasagar Ji (from the jindharma.com media library) */
    private function importHero(bool $all = false): void
    {
        $url = 'https://jindharma.com/wp-content/uploads/2023/11/WhatsApp-Image-2023-10-29-at-5.21.01-PM.jpeg';
        $local = $this->download($url, 'site');
        $this->line($local ? "  ✓ hero image: {$local}" : '  ! hero image could not be downloaded');
    }

    // ---------------------------------------------------------------- helpers

    private function upsertContent(string $key, array $data): Content
    {
        $data += [
            'publish_date' => now()->toDateString(),
            'status' => 'published',
            'is_active' => true,
            'show_on_website' => true,
            'tags' => [self::SOURCE_TAG],
        ];
        $c = isset($this->map[$key]) ? Content::withTrashed()->find($this->map[$key]) : null;
        if ($c) {
            if (Content::withTrashed()->where('slug', $data['slug'])->where('id', '!=', $c->id)->exists()) {
                unset($data['slug']);
            }
            $c->fill($data)->save();
            return $c;
        }
        while (Content::withTrashed()->where('slug', $data['slug'])->exists()) {
            $data['slug'] .= '-' . Str::lower(Str::random(3));
        }
        $c = Content::create($data);
        $this->map[$key] = $c->id;
        return $c;
    }

    /** GET a WordPress endpoint page: [items, totalPages, total] */
    private function wpPaged(string $endpoint, array $query): array
    {
        $res = $this->httpGet(self::API . $endpoint . '?' . http_build_query($query), 3);
        if ($res['status'] === 400) { // past the last page
            return [[], 0, 0];
        }
        if ($res['status'] !== 200) {
            throw new \RuntimeException("jindharma.com API {$endpoint} answered HTTP {$res['status']}");
        }
        return [json_decode($res['body'], true) ?: [], (int) ($res['headers']['x-wp-totalpages'] ?? 1) ?: 1, (int) ($res['headers']['x-wp-total'] ?? 0)];
    }

    /**
     * Plain curl GET (the project has no Guzzle). With $sink the body is streamed into that file.
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function httpGet(string $url, int $tries = 2, ?string $sink = null, int $timeout = 90): array
    {
        $last = ['status' => 0, 'headers' => [], 'body' => ''];
        for ($i = 0; $i < $tries; $i++) {
            $headers = [];
            $ch = curl_init($url);
            $fh = $sink ? fopen($sink, 'wb') : null;
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Jindharm importer)',
                CURLOPT_HTTPHEADER => ['Accept: application/json, */*'],
                CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$headers) {
                    if (str_contains($h, ':')) {
                        [$k, $v] = explode(':', $h, 2);
                        $headers[strtolower(trim($k))] = trim($v);
                    }
                    return strlen($h);
                },
            ]);
            if ($fh) {
                curl_setopt($ch, CURLOPT_FILE, $fh);
            } else {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            }
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($fh) fclose($fh);
            $last = ['status' => $status, 'headers' => $headers, 'body' => is_string($body) ? $body : '', 'error' => $err];
            if ($status >= 200 && $status < 500 && $status !== 429) {
                return $last;
            }
            sleep(2);
        }
        return $last;
    }

    private function wpAll(string $endpoint, array $query = []): array
    {
        $out = [];
        $page = 1;
        do {
            [$items, $pages] = $this->wpPaged($endpoint, $query + ['per_page' => 100, 'page' => $page]);
            $out = array_merge($out, $items);
            $page++;
        } while ($page <= $pages);
        return $out;
    }

    /** Download a file into storage/app/public/jindharma/{folder}; returns "/storage/jindharma/..." */
    private function download(string $url, string $folder): ?string
    {
        $url = $this->absUrl($url);
        $mkey = 'file:' . $this->normUrl($url);
        if (isset($this->map[$mkey]) && File::exists(public_path(ltrim($this->map[$mkey], '/')))) {
            return $this->map[$mkey];
        }
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $ext = Str::lower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'bin';
        $name = substr(md5($url), 0, 8) . '-' . (Str::slug(pathinfo(rawurldecode($path), PATHINFO_FILENAME)) ?: 'file');
        $rel = 'jindharma/' . $folder . '/' . Str::limit($name, 80, '') . '.' . $ext;
        $abs = storage_path('app/public/' . $rel);
        File::ensureDirectoryExists(dirname($abs));
        $res = $this->httpGet($this->encodeUrl($url), 2, $abs, 900);
        if ($res['status'] !== 200 || !File::exists($abs) || File::size($abs) === 0) {
            File::delete($abs);
            $this->warn("    ! download failed ({$res['status']}): {$url}");
            return null;
        }
        return $this->map[$mkey] = '/storage/' . $rel;
    }

    /**
     * Clean WordPress/Elementor HTML for the new site:
     * removes scripts, styles, classes and builder wrappers; downloads images;
     * turns YouTube embeds into a responsive player; collects YouTube + PDF links.
     *
     * @return array{0: string, 1: string[], 2: array, 3: ?string} [html, youtubeUrls, pdfs, firstImage]
     */
    private function clean(string $html, string $folder): array
    {
        $dom = $this->dom($html);
        $root = $dom->getElementById('__root');
        $xp = new \DOMXPath($dom);
        $videos = [];
        $pdfs = [];
        $first = null;

        foreach (iterator_to_array($xp->query('//script|//style|//noscript|//input|//button|//select|//textarea|//svg|//link|//meta')) as $n) {
            $n->parentNode?->removeChild($n);
        }
        // Galleries (Photo Gallery plugin) sit inside <form>: keep what is inside, drop the form itself
        foreach (iterator_to_array($xp->query('//form')) as $f) {
            while ($f->firstChild) $f->parentNode->insertBefore($f->firstChild, $f);
            $f->parentNode->removeChild($f);
        }

        // Elementor video widgets keep the YouTube link in data-settings, not in an <iframe>
        foreach (iterator_to_array($xp->query("//*[@data-settings][contains(@data-settings, 'youtu')]")) as $w) {
            $ids = $this->youtubeIds($w->getAttribute('data-settings'));
            if (!$ids || !$w->parentNode) continue;
            $frag = $dom->createDocumentFragment();
            foreach ($ids as $id) {
                $videos[] = 'https://www.youtube.com/watch?v=' . $id;
                $wrap = $dom->createElement('div');
                $wrap->setAttribute('class', 'ratio ratio-16x9 my-3');
                $ifr = $dom->createElement('iframe');
                $ifr->setAttribute('src', 'https://www.youtube.com/embed/' . $id);
                $ifr->setAttribute('title', 'YouTube video');
                $ifr->setAttribute('loading', 'lazy');
                $ifr->setAttribute('allowfullscreen', 'allowfullscreen');
                $wrap->appendChild($ifr);
                $frag->appendChild($wrap);
            }
            $w->parentNode->replaceChild($frag, $w);
        }

        foreach (iterator_to_array($xp->query('//iframe')) as $f) {
            if (str_starts_with($f->getAttribute('src'), 'https://www.youtube.com/embed/') && $f->parentNode instanceof \DOMElement && str_starts_with($f->parentNode->getAttribute('class'), 'ratio ')) {
                continue; // already converted above
            }
            $id = $this->youtubeIds($f->getAttribute('src') ?: $f->getAttribute('data-src'))[0] ?? null;
            if ($id) {
                $videos[] = 'https://www.youtube.com/watch?v=' . $id;
                $wrap = $dom->createElement('div');
                $wrap->setAttribute('class', 'ratio ratio-16x9 my-3');
                $ifr = $dom->createElement('iframe');
                $ifr->setAttribute('src', 'https://www.youtube.com/embed/' . $id);
                $ifr->setAttribute('title', 'YouTube video');
                $ifr->setAttribute('loading', 'lazy');
                $ifr->setAttribute('allowfullscreen', 'allowfullscreen');
                $wrap->appendChild($ifr);
                $f->parentNode->replaceChild($wrap, $f);
            } else {
                $f->parentNode?->removeChild($f);
            }
        }

        foreach (iterator_to_array($xp->query('//img')) as $img) {
            $local = $this->downloadImage($img, $folder);
            if (!$local) {
                $img->parentNode?->removeChild($img);
                continue;
            }
            $first ??= $local;
            $alt = $img->getAttribute('alt');
            foreach (iterator_to_array($img->attributes) as $a) {
                $img->removeAttribute($a->nodeName);
            }
            $img->setAttribute('src', $local);
            $img->setAttribute('alt', $alt);
            $img->setAttribute('loading', 'lazy');
            $img->setAttribute('class', 'img-fluid rounded-3 my-2');
        }

        foreach (iterator_to_array($xp->query('//a[@href]')) as $a) {
            $href = $this->absUrl($a->getAttribute('href'));
            $text = trim(preg_replace('/\s+/u', ' ', $a->textContent));
            if (preg_match('/\.pdf(\?|$)/i', $href)) {
                $file = $this->option('download-files') ? ($this->download($href, 'pdf') ?? $href) : $href;
                $pdfs[$this->normUrl($href)] = ['title' => $text !== '' ? $text : $this->titleFromFile(basename(rawurldecode(parse_url($href, PHP_URL_PATH)))), 'url' => $file];
                $a->setAttribute('href', $file);
            } elseif ($yt = ($this->youtubeIds($href)[0] ?? null)) {
                $videos[] = 'https://www.youtube.com/watch?v=' . $yt;
            }
            if (preg_match('#^https?://#', $a->getAttribute('href'))) {
                $a->setAttribute('target', '_blank');
                $a->setAttribute('rel', 'noopener');
            }
        }

        // Strip builder attributes (keep only meaningful ones)
        foreach (iterator_to_array($xp->query('//*')) as $el) {
            if (!$el instanceof \DOMElement || $el === $root) continue;
            $keep = ['href', 'src', 'alt', 'title', 'target', 'rel', 'colspan', 'rowspan', 'loading', 'allowfullscreen'];
            $isOurs = $el->tagName === 'img' || ($el->tagName === 'div' && str_starts_with($el->getAttribute('class'), 'ratio ')) || $el->tagName === 'iframe';
            foreach (iterator_to_array($el->attributes) as $at) {
                if (!in_array($at->nodeName, $keep, true) && !($isOurs && $at->nodeName === 'class')) {
                    $el->removeAttribute($at->nodeName);
                }
            }
        }

        // Unwrap layout-only wrappers (Elementor div/section/span soup)
        foreach (array_reverse(iterator_to_array($xp->query('//div[not(@class) and not(@id="__root")]|//section|//span|//figure|//article|//header|//footer|//main|//aside|//font|//center'))) as $w) {
            if (!$w->parentNode) continue;
            $block = in_array($w->tagName, ['div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'center'], true);
            if ($block && $w->childNodes->length && !$this->hasBlockChild($w)) {
                $p = $dom->createElement('p'); // text sitting directly in a div becomes a paragraph
                while ($w->firstChild) $p->appendChild($w->firstChild);
                $w->parentNode->replaceChild($p, $w);
                continue;
            }
            while ($w->firstChild) $w->parentNode->insertBefore($w->firstChild, $w);
            $w->parentNode->removeChild($w);
        }

        // Drop empty paragraphs / headings
        foreach (iterator_to_array($xp->query('//p|//h1|//h2|//h3|//h4|//h5|//h6|//li|//strong|//em|//b')) as $e) {
            if (trim(str_replace("\xC2\xA0", ' ', $e->textContent)) === '' && !$xp->query('.//img|.//iframe', $e)->length) {
                $e->parentNode?->removeChild($e);
            }
        }
        // h1 → h2 (the page title is the only h1)
        foreach (iterator_to_array($xp->query('//h1')) as $h) {
            $h2 = $dom->createElement('h2');
            while ($h->firstChild) $h2->appendChild($h->firstChild);
            $h->parentNode->replaceChild($h2, $h);
        }

        $out = '';
        foreach ($root->childNodes as $n) $out .= $dom->saveHTML($n);
        $out = trim(preg_replace("/\n{3,}/", "\n\n", $out));

        return [$out, array_values(array_unique($videos)), array_values($pdfs), $first];
    }

    private function isGenericText(string $t): bool
    {
        return $t === '' || (bool) preg_match('/^(download|डाउनलोड|click here|यहाँ क्लिक करें|view|open|pdf|read more|और पढ़ें)$/iu', trim($t));
    }

    private function looksLikeFileName(string $t, string $href): bool
    {
        return Str::lower(trim($t)) === Str::lower(pathinfo(rawurldecode(parse_url($href, PHP_URL_PATH) ?? ''), PATHINFO_FILENAME));
    }

    /** Saint profile pages are titled like "Param Pujya Muni Shri 108 … Ji Maharaj" */
    private function isSaintPage(string $title): bool
    {
        return (bool) preg_match('/maharaj/i', $title);
    }

    private function hasBlockChild(\DOMNode $n): bool
    {
        foreach ($n->childNodes as $c) {
            if ($c instanceof \DOMElement && in_array($c->tagName, ['div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'table', 'section', 'figure', 'blockquote', 'img', 'iframe', 'pre', 'article', 'header', 'footer', 'hr'], true)) {
                return true;
            }
        }
        return false;
    }

    private function dom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><html><body><div id="__root">' . $html . '</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        return $dom;
    }

    /** Download an <img>: the full-size original first, then the exact src as a fallback */
    private function downloadImage(\DOMElement $img, string $folder): ?string
    {
        $raw = $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src') ?: $img->getAttribute('src');
        if (!$raw || str_starts_with($raw, 'data:')) return null;
        $best = $this->bestImageSrc($img);
        $local = $best ? $this->download($best, $folder) : null;
        $orig = $this->absUrl($raw);
        if (!$local && $orig !== $best) {
            $local = $this->download($orig, $folder);
        }
        // Photo Gallery plugin: thumbnail missing → try the full image
        if (!$local && str_contains($orig, '/photo-gallery/thumb/')) {
            $local = $this->download(str_replace('/photo-gallery/thumb/', '/photo-gallery/', $orig), $folder);
        }
        return $local;
    }

    private function bestImageSrc(\DOMElement $img): ?string
    {
        $src = $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src') ?: $img->getAttribute('src');
        if (!$src || str_starts_with($src, 'data:')) {
            $src = null;
        }
        // Prefer the original upload over WordPress' resized copies (-300x200.jpg)
        if ($src) {
            $src = preg_replace('/-\d{2,4}x\d{2,4}(\.(jpe?g|png|webp|gif))$/i', '$1', $src);
        }
        return $src ? $this->absUrl($src) : null;
    }

    private function featuredFromEmbed(array $p, string $folder): ?string
    {
        $url = $p['_embedded']['wp:featuredmedia'][0]['source_url'] ?? null;
        return $url ? $this->download($url, $folder) : null;
    }

    /** @return array<int, array{0: string, 1: string}> [href, text] */
    private function links(string $html): array
    {
        $out = [];
        $dom = $this->dom($html);
        foreach ($dom->getElementsByTagName('a') as $a) {
            $out[] = [$this->absUrl($a->getAttribute('href')), trim(preg_replace('/\s+/u', ' ', $a->textContent))];
        }
        return $out;
    }

    private function youtubeIds(string $text): array
    {
        $text = str_replace('\\/', '/', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('~(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?v=|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $text, $m);
        return array_values(array_unique($m[1] ?? []));
    }

    private function youtubeTitle(string $id): ?string
    {
        $r = $this->httpGet('https://www.youtube.com/oembed?' . http_build_query(['url' => 'https://www.youtube.com/watch?v=' . $id, 'format' => 'json']), 1, null, 20);
        return $r['status'] === 200 ? (trim((string) (json_decode($r['body'], true)['title'] ?? '')) ?: null) : null;
    }

    private function newsCategory(string $text): ?int
    {
        if (preg_match('/तीर्थ|क्षेत्र|जिनालय|मंदिर|वेदी|प्रतिष्ठा|पंचकल्याणक/u', $text)) return $this->catIds['tirth-news'] ?? null;
        if (preg_match('/आचार्य|मुनि|आर्यिका|माताजी|संघ|विहार|दीक्षा|मंगल प्रवेश|चातुर्मास|वर्षा योग|समाधि/u', $text)) return $this->catIds['sant-news'] ?? null;
        return $this->catIds['samaj-news'] ?? null;
    }

    private function guessType(string $title): string
    {
        if (preg_match('/आरती|पूजन|पूजा|स्तोत्र|स्तुति|भक्तामर|विधान|अभिषेक|शांतिधारा|चालीसा|aarti|pooja|puja|stotra|vidhan/iu', $title)) return 'stuti';
        if (preg_match('/भजन|कविता|गीत|bhajan/iu', $title)) return 'bhajan';
        return 'granth';
    }

    /** Readable slug that keeps Hindi letters, e.g. "अयोध्या-में-मंगल-प्रवेश-30947" */
    private function slug(string $title, string $prefix, $id): string
    {
        $s = mb_strtolower(trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '-', html_entity_decode($title)), '-'));
        $s = trim(mb_substr($s, 0, 60), '-');
        return trim(($s !== '' ? $s : $prefix) . '-' . $id, '-');
    }

    private function plain(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private function titleFromFile(string $name): string
    {
        $name = rawurldecode(pathinfo($name, PATHINFO_FILENAME) ?: $name);
        return trim(preg_replace('/\s+/u', ' ', str_replace(['_', '-'], ' ', $name)));
    }

    private function absUrl(string $url): string
    {
        $url = trim(html_entity_decode($url));
        if (str_starts_with($url, '//')) return 'https:' . $url;
        if (str_starts_with($url, '/')) return 'https://jindharma.com' . $url;
        return $url;
    }

    private function normUrl(string $url): string
    {
        return rawurldecode(preg_replace('#^https?://(www\.)?#', '', strtok($this->absUrl($url), '?')));
    }

    private function encodeUrl(string $url): string
    {
        $p = parse_url($url);
        $path = implode('/', array_map(fn($s) => rawurlencode(rawurldecode($s)), explode('/', $p['path'] ?? '')));
        return ($p['scheme'] ?? 'https') . '://' . $p['host'] . $path . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    private function human(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
    }

    private function saveMap(): void
    {
        File::put($this->mapFile, json_encode($this->map, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private function backupDatabaseOnce(): void
    {
        $db = config('database.connections.sqlite.database');
        $backup = database_path('backup-before-jindharma-import.sqlite');
        if (config('database.default') === 'sqlite' && $db && File::exists($db) && !File::exists($backup)) {
            File::copy($db, $backup);
            $this->info('Database backup saved: database/backup-before-jindharma-import.sqlite');
        }
    }
}
