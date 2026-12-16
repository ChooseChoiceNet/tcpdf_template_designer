# choosechoicenet/tcpdf-template-designer

[English](./README.en.md) | **日本語**

[tcpdf-template](https://github.com/ChooseChoiceNet/tcpdf_template_core)（TCPDF + FPDI）のテンプレート（`.tcpdf`）を、ブラウザの GUI で作る Web デザイナーです。**composer でインストールし、PHP のスクリプト 1 本で配信**します。Node.js は不要です（画面の JavaScript はビルド済みのものを同梱）。

- パーツ（ラベル・日時・宛先・表・線・画像・図形など）をドラッグ＆ドロップで配置し、変数付きのテンプレートを作る
- プレビューと「PDF をダウンロード」は **サーバーの TCPDF で生成**するので、本番の出力と同じ PDF を確認できる
- 背景 PDF（FPDI）: 既存の PDF（申込書などの書式）を背景に敷いて、その上にパーツを重ねる
- サーバーのテンプレートフォルダーを開く / 保存する（任意）。PC のファイルを開く・ダウンロードもできる
- サーバーに置いたフォント（BIZ UDPゴシックなど）を画面の表示と PDF の両方に使う

画面は JavaScript 版のデザイナー [@pdfjs-template/designer](https://github.com/ChooseChoiceNet/pdfjs_template_designer) と共通です。VS Code / Cursor では [TCPDF Template Designer 拡張](https://github.com/ChooseChoiceNet/tcpdf_template_designer_extension) を使えます。

## インストール

Packagist には公開していないため、GitHub をリポジトリとして指定します（本体の tcpdf-template も同様）。

```bash
composer config repositories.tcpdf-template vcs https://github.com/ChooseChoiceNet/tcpdf_template_core
composer config repositories.tcpdf-template-designer vcs https://github.com/ChooseChoiceNet/tcpdf_template_designer
composer require choosechoicenet/tcpdf-template-designer:^0.1
```

PHP 8.1 以降（8.3 系で動作確認。Apache のモジュール版 / FPM どちらでも可）。

## 使い方

公開フォルダーに PHP を 1 本置きます。**この URL は必ずログインなどで保護してください**（サーバーにテンプレートを保存したり、PDF を生成したりできるため）。

```php
<?php
// public/admin/designer.php
require __DIR__ . '/../../vendor/autoload.php';

session_start();

(new TcpdfTemplate\Designer\DesignerApp([
    'templateDir' => __DIR__ . '/../../templates',      // サーバーのテンプレート（省略すると PC のファイルだけ）
    'fonts' => [
        'gothic' => __DIR__ . '/../../fonts/BIZUDPGothic-Regular.ttf',
        'gothicBold' => __DIR__ . '/../../fonts/BIZUDPGothic-Bold.ttf',
        'mincho' => __DIR__ . '/../../fonts/BIZUDPMincho-Regular.ttf',
    ],
    'fontCacheDir' => __DIR__ . '/../../var/fonts',    // 書き込めるフォルダー
    'authorize' => fn (string $action): bool => !empty($_SESSION['is_admin']),
]))->run();
```

ブラウザで `designer.php` を開くとデザイナーが表示されます。`designer.php?file=invoice.tcpdf` でサーバーのテンプレートを直接開けます。`?lang=en` / `?lang=ja` でその言語に固定（指定がなければツールバーの切り替えトグルで選べる。最初はブラウザの言語）。

作ったテンプレートからの PDF 出力は [tcpdf-template](https://github.com/ChooseChoiceNet/tcpdf_template_core) で行います。

```php
$t = TcpdfTemplate\Template::load(__DIR__ . '/../templates/invoice.tcpdf');
$t->setValues($values)->output('invoice.pdf', 'I', ['fonts' => $fonts, 'fontCacheDir' => $cache]);
```

### オプション

| キー | 既定 | 説明 |
| --- | --- | --- |
| `templateDir` | `null` | サーバーで開く / 保存するテンプレートのフォルダー（`.tcpdf` / `.pdfjs`）。サブフォルダーは使わない。**`authorize` がないと使われない** |
| `allowSave` | `templateDir` があれば `true` | サーバーへの保存を許可する |
| `fonts` | `[]` | `tcpdf-template` と同じ形式。画面の表示にも使う。`custom` に入れたフォントはデザイナーのフォント一覧に出る |
| `fontCacheDir` | 一時フォルダー | TCPDF 用に変換したフォントの置き場所 |
| `authorize` | `null` | `fn (string $action): bool`。全リクエストの前に呼ばれ、`false` なら 403。ないときは、サーバーのテンプレートの一覧・読み込み・保存を使えない |
| `allowAnonymous` | `false` | `authorize` なしで `templateDir` を使う。Web サーバー側（Basic 認証など）でログインを確かめている場合だけ `true` にする |
| `assetsUrl` | `null` | `assets/` を公開フォルダーにコピーした場合の URL（既定は PHP 経由で配信。キャッシュは 1 年） |
| `locale` | `null` | `ja` / `en`。指定すると（または URL の `?lang=`）その言語で表示し、言語の切り替えトグルは出さない。指定がなければツールバーにトグルを出す（最初はブラウザの言語。切り替えた言語はブラウザに記憶） |
| `title` | `TCPDF Template Designer` | ページのタイトル |
| `fileExtension` | `.tcpdf` | 保存する拡張子 |
| `renderOptions` | `[]` | プレビュー時の `Renderer` のその他のオプション |
| `maxBodyBytes` | 32 MB | 受け付けるリクエストの大きさ（画像・背景 PDF を埋め込むと大きくなる） |

### 提供する URL（すべて同じスクリプト）

| リクエスト | 内容 |
| --- | --- |
| `GET` | デザイナーの画面 |
| `GET ?asset=…` | 同梱の JavaScript / CSS / pdf.js のワーカー・CMap |
| `GET ?action=config` | 画面の設定（言語・保存の可否・フォント） |
| `GET ?action=font&key=gothic` / `&family=…&bold=1` | 表示用のフォント |
| `POST ?action=render` | `{design, data}` → TCPDF で生成した PDF |
| `GET ?action=list` / `?action=load&file=…` | テンプレートの一覧 / 読み込み |
| `POST ?action=save&file=…` | テンプレートの保存（内容を検証してから書き込む） |

- POST にはヘッダー `X-Tcpdf-Designer: 1` が必要です（画面が自動で付けます。他サイトのフォームからは送れません）
- ファイル名はテンプレートフォルダー直下の `.tcpdf` / `.pdfjs` / `.json` だけを受け付けます
- 背景 PDF をファイル名だけで指定したテンプレートは、`templateDir` から読みます

## 開発（画面のビルド）

`assets/` はビルド済みでリポジトリに含めています。画面（`js/`）や共通デザイナー（`@pdfjs-template/designer`）を変えたら、親のワークスペース（`変換`）で次を実行します。

```bash
node packages/tcpdf-template-designer/build.mjs
```

`examples/` は composer の path リポジトリでこのワークスペースの 2 パッケージを使う動作確認用サイトです。

```bash
cd packages/tcpdf-template-designer/examples
composer install
php -S 127.0.0.1:8083 -t public   # http://127.0.0.1:8083/designer.php
```

## ライセンス

[Apache License 2.0](./LICENSE)。`assets/` に同梱したライブラリのライセンスは `assets/LICENSES.txt` を見てください。
