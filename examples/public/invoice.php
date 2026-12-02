<?php

declare(strict_types=1);

// Output a PDF from a template saved with the designer
require __DIR__ . '/../vendor/autoload.php';

use TcpdfTemplate\Template;

$fonts = __DIR__ . '/../fonts';
$t = Template::load(__DIR__ . '/../templates/invoice.tcpdf');
$t->setValues([
    'title' => '御 請 求 書',
    'issueDate' => new DateTimeImmutable(),
    'company' => '株式会社サンプル',
    'name' => '山田 太郎',
    'items' => [
        ['name' => 'りんご', 'qty' => 2, 'price' => 150, 'amount' => 300],
        ['name' => 'みかん', 'qty' => 5, 'price' => 80, 'amount' => 400],
    ],
    'total' => 700,
]);
$t->output('invoice.pdf', 'I', [
    'useDummy' => true, // variables without a value are filled with dummy data (for this demo)
    'fonts' => array_filter(['gothic' => "$fonts/BIZUDPGothic-Regular.ttf", 'gothicBold' => "$fonts/BIZUDPGothic-Bold.ttf"], 'is_file'),
    'fontCacheDir' => __DIR__ . '/../var/fonts',
]);
