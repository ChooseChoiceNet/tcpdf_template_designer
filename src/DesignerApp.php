<?php

declare(strict_types=1);

namespace TcpdfTemplate\Designer;

use TcpdfTemplate\Design;
use TcpdfTemplate\Renderer;
use TcpdfTemplate\Template;

/**
 * The web designer for tcpdf-template, served from one PHP URL.
 *
 * ```php
 * // public/designer.php (protect this URL with your own login!)
 * require __DIR__ . '/../vendor/autoload.php';
 * (new TcpdfTemplate\Designer\DesignerApp([
 *     'templateDir' => __DIR__ . '/../templates',   // open / save templates on the server (optional)
 *     'fonts' => ['gothic' => __DIR__ . '/../fonts/BIZUDPGothic-Regular.ttf'],
 * ]))->run();
 * ```
 *
 * The same URL serves:
 * - (GET)                    the designer page
 * - ?asset=path              the bundled JavaScript / CSS / pdf.js files (or publish them and set assetsUrl)
 * - ?action=config           settings for the page (JSON)
 * - ?action=font&key=…       font files for the on-screen display (gothic / gothicBold / mincho / minchoBold / custom family)
 * - ?action=render (POST)    {design, data} → PDF created with TCPDF + FPDI
 * - ?action=list             templates in templateDir
 * - ?action=load&file=…      a template in templateDir
 * - ?action=save&file=… (POST) save a template into templateDir (when allowSave is true)
 *
 * POST requests must carry the header `X-Tcpdf-Designer: 1` (the page sends it), which a cross-site form cannot set.
 */
final class DesignerApp
{
    public const VERSION = '0.1.3';

    private const MIME = [
        'js' => 'text/javascript; charset=utf-8',
        'mjs' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'bcmap' => 'application/octet-stream',
        'json' => 'application/json',
        'txt' => 'text/plain; charset=utf-8',
    ];

    private array $o;

    /**
     * @param array{
     *   templateDir?: ?string,
     *   allowSave?: bool,
     *   fonts?: array,
     *   fontCacheDir?: ?string,
     *   assetsUrl?: ?string,
     *   locale?: ?string,
     *   title?: string,
     *   fileExtension?: string,
     *   authorize?: ?callable,
     *   allowAnonymous?: bool,
     *   maxBodyBytes?: int,
     *   renderOptions?: array,
     * } $options
     *  - templateDir:   folder of templates opened / saved on the server (null = only the user's PC)
     *  - allowSave:     allow saving into templateDir (default true when templateDir is set)
     *  - fonts:         font files, the same as Renderer's `fonts` option (also shown on the canvas)
     *  - fontCacheDir:  where TCPDF fonts converted from TrueType files are kept
     *  - assetsUrl:     URL of a published copy of the assets folder (default: served through this script)
     *  - locale:        'ja' / 'en'. With it (or ?lang=) the designer stays in that language; without both, the
     *                   toolbar shows a language toggle that starts in the browser's Accept-Language
     *  - authorize:     callable(string $action): bool, called before every request (return false → 403).
     *                   Without it the templates on the server are not used (no list / load / save)
     *  - allowAnonymous: use templateDir without authorize (only when something else, e.g. the web server, checks the login)
     *  - renderOptions: other Renderer options for previews (e.g. pdfVersion)
     */
    public function __construct(array $options = [])
    {
        $this->o = $options + [
            'templateDir' => null,
            'fonts' => [],
            'fontCacheDir' => null,
            'assetsUrl' => null,
            'locale' => null,
            'title' => 'TCPDF Template Designer',
            'fileExtension' => Template::EXTENSION,
            'authorize' => null,
            'allowAnonymous' => false,
            'maxBodyBytes' => 32 * 1024 * 1024,
            'renderOptions' => [],
        ];
        $this->o['allowSave'] ??= $this->o['templateDir'] !== null;
    }

    /** Folder of the built assets (designer.js, designer.css, pdf.worker.min.mjs, cmaps/) */
    public static function assetsDir(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets';
    }

    /** Handle the current request and send the response */
    public function run(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $action = isset($_GET['asset']) ? 'asset' : (string) ($_GET['action'] ?? 'page');
        try {
            if ($this->o['authorize'] !== null && !($this->o['authorize'])($action)) {
                $this->error(403, 'Forbidden');
                return;
            }
            if ($method === 'POST' && ($_SERVER['HTTP_X_TCPDF_DESIGNER'] ?? '') !== '1') {
                $this->error(400, 'missing X-Tcpdf-Designer header');
                return;
            }
            match ($action) {
                'page' => $this->page(),
                'asset' => $this->asset((string) $_GET['asset']),
                'config' => $this->json($this->config()),
                'font' => $this->font(),
                'render' => $method === 'POST' ? $this->render() : $this->error(405, 'POST only'),
                'list' => $this->json($this->listTemplates()),
                'load' => $this->load((string) ($_GET['file'] ?? '')),
                'save' => $method === 'POST' ? $this->save((string) ($_GET['file'] ?? '')) : $this->error(405, 'POST only'),
                default => $this->error(404, 'unknown action'),
            };
        } catch (\InvalidArgumentException | \JsonException | \TcpdfTemplate\TemplateFormatException $e) {
            $this->error(400, $e->getMessage());
        } catch (\Throwable $e) {
            // The details are only for the server's log
            error_log('DesignerApp: ' . $e);
            $this->error(500, 'internal error');
        }
    }

    /* ---------- Responses ---------- */

    private function error(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    }

    private function json(mixed $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function selfUrl(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        // A path that starts with // (or /\) would be read as another host by the browser
        return '/' . ltrim(strtok($uri, '?') ?: (string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    }

    private function locale(): string
    {
        $l = $_GET['lang'] ?? $this->o['locale'] ?? null;
        if ($l === null) {
            $l = preg_match('/^\s*en\b/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) ? 'en' : 'ja';
        }
        return $l === 'en' ? 'en' : 'ja';
    }

    private function assetUrl(string $path): string
    {
        $base = $this->o['assetsUrl'];
        if ($base !== null) {
            return rtrim((string) $base, '/') . '/' . $path;
        }
        $v = rawurlencode(self::VERSION . '-' . (int) @filemtime(self::assetsDir() . '/designer.js'));
        return $this->selfUrl() . '?asset=' . rawurlencode($path) . '&v=' . $v;
    }

    private function page(): void
    {
        $self = $this->selfUrl();
        $boot = [
            'api' => $self,
            'workerUrl' => $this->assetUrl('pdf.worker.min.mjs'),
            // The CMap folder is fetched as "<cmapUrl><name>.bcmap"
            'cmapUrl' => $this->o['assetsUrl'] !== null ? rtrim((string) $this->o['assetsUrl'], '/') . '/cmaps/' : $self . '?asset=cmaps/',
        ];
        $lang = $this->locale();
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: SAMEORIGIN');
        $json = json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        echo <<<HTML
        <!DOCTYPE html>
        <html lang="{$h($lang)}">
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{$h((string) $this->o['title'])}</title>
        <link rel="stylesheet" href="{$h($this->assetUrl('designer.css'))}">
        </head>
        <body>
        <div id="tcpdf-designer"></div>
        <script id="tcpdf-designer-boot" type="application/json">{$json}</script>
        <script type="module" src="{$h($this->assetUrl('designer.js'))}"></script>
        </body>
        </html>
        HTML;
    }

    private function asset(string $path): void
    {
        $base = realpath(self::assetsDir());
        $file = $base !== false ? realpath($base . DIRECTORY_SEPARATOR . str_replace(['\\', "\0"], '/', $path)) : false;
        if ($file === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) {
            $this->error(404, 'not found');
            return;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        header('Content-Type: ' . (self::MIME[$ext] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
    }

    /* ---------- API ---------- */

    private function config(): array
    {
        $fonts = $this->o['fonts'];
        $builtin = [];
        foreach (['gothic', 'gothicBold', 'mincho', 'minchoBold'] as $k) {
            if (!empty($fonts[$k]) && is_file($fonts[$k])) {
                $builtin[] = $k;
            }
        }
        return [
            'locale' => $this->locale(),
            'localeFixed' => ($_GET['lang'] ?? $this->o['locale'] ?? null) !== null,
            'fileExtension' => $this->o['fileExtension'],
            'serverTemplates' => $this->templateDir() !== null,
            'allowSave' => $this->templateDir() !== null && $this->o['allowSave'],
            'fonts' => $builtin,
            'customFonts' => array_keys(array_filter((array) ($fonts['custom'] ?? []), 'is_array')),
            // Versions help attackers, so they are shown only behind a login
            'versions' => $this->o['authorize'] === null ? new \stdClass() : [
                'designer' => self::VERSION,
                'tcpdf' => \TCPDF_STATIC::getTCPDFVersion(),
                'fpdi' => \setasign\Fpdi\Tcpdf\Fpdi::VERSION,
                'php' => PHP_VERSION,
            ],
        ];
    }

    private function font(): void
    {
        $fonts = $this->o['fonts'];
        $path = null;
        if (isset($_GET['key']) && in_array($_GET['key'], ['gothic', 'gothicBold', 'mincho', 'minchoBold'], true)) {
            $path = $fonts[$_GET['key']] ?? null;
        } elseif (isset($_GET['family'])) {
            $faces = $fonts['custom'][(string) $_GET['family']] ?? [];
            $bold = !empty($_GET['bold']);
            $path = $bold ? ($faces['bold'] ?? $faces['regular'] ?? null) : ($faces['regular'] ?? $faces['bold'] ?? null);
        }
        if (!is_string($path) || !is_file($path)) {
            $this->error(404, 'font not found');
            return;
        }
        header('Content-Type: font/ttf');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        readfile($path);
    }

    private function body(): array
    {
        $raw = file_get_contents('php://input', false, null, 0, $this->o['maxBodyBytes'] + 1);
        if ($raw === false || strlen($raw) > $this->o['maxBodyBytes']) {
            throw new \InvalidArgumentException('request too large');
        }
        $v = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        return is_array($v) ? $v : [];
    }

    private function render(): void
    {
        $req = $this->body();
        $design = Design::parse($req['design'] ?? []);
        $data = is_array($req['data'] ?? null) ? $req['data'] : [];
        $opts = array_merge($this->o['renderOptions'], [
            'fonts' => $this->o['fonts'],
            'fontCacheDir' => $this->o['fontCacheDir'],
        ]);
        // A background PDF given only by file name is looked up in templateDir
        if ($this->templateDir() !== null) {
            $opts['basePath'] = $this->templateDir();
        }
        $pdf = Renderer::render($design, $data, $opts);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: no-store');
        echo $pdf;
    }

    private function templateDir(): ?string
    {
        if ($this->o['authorize'] === null && !$this->o['allowAnonymous']) {
            return null;
        }
        $d = $this->o['templateDir'];
        return is_string($d) && is_dir($d) ? (realpath($d) ?: null) : null;
    }

    /** A template file name in templateDir (no folders; .tcpdf / .pdfjs / .json) */
    private function templatePath(string $file): string
    {
        $dir = $this->templateDir() ?? throw new \InvalidArgumentException('templates on the server are not available (set templateDir and authorize)');
        $name = basename(str_replace('\\', '/', $file));
        if ($name === '' || $name[0] === '.' || !preg_match('/\.(tcpdf|pdfjs|json)$/i', $name) || preg_match('/[\x00-\x1f]/', $name)) {
            throw new \InvalidArgumentException('invalid file name');
        }
        return $dir . DIRECTORY_SEPARATOR . $name;
    }

    private function listTemplates(): array
    {
        $dir = $this->templateDir();
        if ($dir === null) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $f) {
            $path = $dir . DIRECTORY_SEPARATOR . $f;
            if ($f[0] !== '.' && is_file($path) && preg_match('/\.(tcpdf|pdfjs)$/i', $f)) {
                $out[] = ['name' => $f, 'size' => filesize($path), 'modified' => date(DATE_ATOM, (int) filemtime($path))];
            }
        }
        usort($out, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $out;
    }

    private function load(string $file): void
    {
        $path = $this->templatePath($file);
        if (!is_file($path)) {
            $this->error(404, 'not found');
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        readfile($path);
    }

    private function save(string $file): void
    {
        if (!$this->o['allowSave']) {
            $this->error(403, 'saving is disabled');
            return;
        }
        $path = $this->templatePath($file);
        // Validate before writing (only templates can be saved)
        $design = Design::parse($this->body());
        if (file_put_contents($path, Design::toJson($design), LOCK_EX) === false) {
            throw new \RuntimeException('cannot write ' . basename($path));
        }
        $this->json(['ok' => true, 'name' => basename($path)]);
    }
}
