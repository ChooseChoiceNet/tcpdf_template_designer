# choosechoicenet/tcpdf-template-designer

**English** | [日本語](./README.md)

A web designer for [tcpdf-template](https://github.com/ChooseChoiceNet/tcpdf_template_core) templates (`.tcpdf`). **Install it with composer and serve it from one PHP script**; no Node.js is needed (the browser code is prebuilt in `assets/`).

- Place parts by drag and drop and create templates with variables
- Previews and downloads are created **on the server with TCPDF**, so you see the real output
- Background PDF (FPDI), server-side template folder (open / save), server fonts for display and output

## Install

```bash
composer config repositories.tcpdf-template vcs https://github.com/ChooseChoiceNet/tcpdf_template_core
composer config repositories.tcpdf-template-designer vcs https://github.com/ChooseChoiceNet/tcpdf_template_designer
composer require choosechoicenet/tcpdf-template-designer:^0.1
```

## Usage

```php
<?php
// public/admin/designer.php — protect this URL with your own login
require __DIR__ . '/../../vendor/autoload.php';

(new TcpdfTemplate\Designer\DesignerApp([
    'templateDir' => __DIR__ . '/../../templates',
    'fonts' => ['gothic' => __DIR__ . '/../../fonts/BIZUDPGothic-Regular.ttf'],
    'fontCacheDir' => __DIR__ . '/../../var/fonts',
    'authorize' => fn (string $action): bool => !empty($_SESSION['is_admin']),
]))->run();
```

Options: `templateDir`, `allowSave`, `fonts`, `fontCacheDir`, `authorize`, `allowAnonymous`, `assetsUrl`, `locale`, `title`, `fileExtension`, `renderOptions`, `maxBodyBytes`. POST requests need the header `X-Tcpdf-Designer: 1` (sent by the page). See the Japanese README for details.

Without `authorize` the templates on the server (`templateDir`) cannot be listed, opened or saved. Set `allowAnonymous` to `true` only when something else, such as the web server, checks the login.

Rebuild `assets/` from the 変換 workspace with `node packages/tcpdf-template-designer/build.mjs`. `examples/` is a test site that uses the packages of this workspace through composer path repositories.

## License

[Apache License 2.0](./LICENSE). Bundled libraries: see `assets/LICENSES.txt`.
