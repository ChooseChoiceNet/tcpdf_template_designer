/**
 * Build of the browser side of the designer into assets/ (committed, so that `composer require` needs no Node.js)
 *   assets/designer.js        … the designer (React + @pdfjs-template/designer), one ES module
 *   assets/designer.css
 *   assets/pdf.worker.min.mjs … pdf.js worker (preview)
 *   assets/cmaps/             … pdf.js CMaps (to preview PDFs whose fonts are not embedded, e.g. TCPDF's KozGo / KozMin)
 *   assets/LICENSES.txt
 *
 * Run from the 変換 workspace (it uses the workspace's node_modules and packages/):  node packages/tcpdf-template-designer/build.mjs
 */
import react from '@vitejs/plugin-react'
import { copyFileSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { build } from 'vite'

const here = dirname(fileURLToPath(import.meta.url))
const root = join(here, '..', '..')
const out = join(here, 'assets')
const require = createRequire(join(root, 'package.json'))

rmSync(out, { recursive: true, force: true })
await build({
  configFile: false,
  root: here,
  publicDir: false,
  logLevel: 'warn',
  plugins: [react()],
  resolve: {
    alias: {
      '@pdfjs-template/core': join(root, 'packages/pdfjs-template/src/index.ts'),
      '@pdfjs-template/designer': join(root, 'packages/pdfjs-template-designer/src/index.ts'),
    },
  },
  define: { 'process.env.NODE_ENV': JSON.stringify('production') },
  build: {
    outDir: out,
    emptyOutDir: true,
    chunkSizeWarningLimit: 4000,
    minify: true,
    lib: { entry: join(here, 'js/main.tsx'), formats: ['es'], fileName: () => 'designer.js', cssFileName: 'designer' },
    rollupOptions: { output: { codeSplitting: false } },
  },
})

const pdfjsRoot = dirname(require.resolve('pdfjs-dist/package.json'))
copyFileSync(join(pdfjsRoot, 'build/pdf.worker.min.mjs'), join(out, 'pdf.worker.min.mjs'))
mkdirSync(join(out, 'cmaps'), { recursive: true })
for (const f of readdirSync(join(pdfjsRoot, 'cmaps'))) copyFileSync(join(pdfjsRoot, 'cmaps', f), join(out, 'cmaps', f))
writeFileSync(
  join(out, 'LICENSES.txt'),
  [
    'designer.js bundles: @pdfjs-template/core, @pdfjs-template/designer (Apache-2.0), React / React DOM (MIT),',
    'pdf.js / pdfjs-dist (Apache-2.0), pdf-lib (MIT), @pdf-lib/fontkit (MIT).',
    'pdf.worker.min.mjs: pdf.js (Apache-2.0). cmaps/: Adobe CMap resources (BSD-3-Clause, see cmaps/LICENSE).',
    '',
  ].join('\n'),
)
console.log('built:', readdirSync(out).join(', '))
