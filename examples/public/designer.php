<?php

declare(strict_types=1);

// The designer. Put this URL behind your own login (it can save templates and create PDFs on the server).
require __DIR__ . '/../vendor/autoload.php';

$fonts = __DIR__ . '/../fonts';

(new TcpdfTemplate\Designer\DesignerApp([
    // Templates opened / saved on the server (omit to work only with files on the user's PC)
    'templateDir' => __DIR__ . '/../templates',
    // Optional TrueType fonts (without them TCPDF's KozGo / KozMin are used and not embedded)
    'fonts' => array_filter([
        'gothic' => "$fonts/BIZUDPGothic-Regular.ttf",
        'gothicBold' => "$fonts/BIZUDPGothic-Bold.ttf",
        'mincho' => "$fonts/BIZUDPMincho-Regular.ttf",
    ], 'is_file'),
    'fontCacheDir' => __DIR__ . '/../var/fonts',
    // 'authorize' => fn (string $action): bool => isset($_SESSION['admin']),
]))->run();
