/**
 * Browser side of the TCPDF web designer.
 * It mounts @pdfjs-template/designer with a host that talks to DesignerApp (PHP):
 * previews are created on the server with TCPDF + FPDI, and templates can be opened / saved in the server's templateDir.
 */
import { parseDesign, type BuiltinFontKey, type FontSet, type TemplateDesign } from '@pdfjs-template/core'
import { loadLocaleChoice, PdfTemplateDesigner, type DesignerHost, type Locale } from '@pdfjs-template/designer'
import { useEffect, useMemo, useState } from 'react'
import { createRoot } from 'react-dom/client'
import './web.css'

interface Boot {
  api: string
  workerUrl: string
  cmapUrl: string
}

interface Config {
  locale: Locale
  /** The language was given (option or ?lang=): no language toggle */
  localeFixed: boolean
  fileExtension: string
  serverTemplates: boolean
  allowSave: boolean
  fonts: BuiltinFontKey[]
  customFonts: string[]
  versions: Record<string, string>
}

interface ServerFile {
  name: string
  size: number
  modified: string
}

const MESSAGES = {
  ja: {
    loading: '読み込み中…',
    failed: '読み込めません',
    open: 'テンプレートを開く',
    server: 'サーバーのテンプレート',
    empty: '（テンプレートがありません）',
    local: 'PC のファイルを開く…',
    cancel: 'キャンセル',
    saveAs: 'サーバーに保存するファイル名（キャンセルで PC にダウンロード）',
    saved: 'サーバーに保存しました',
    renderFailed: 'PDF を作れません',
  },
  en: {
    loading: 'Loading…',
    failed: 'Cannot load',
    open: 'Open a template',
    server: 'Templates on the server',
    empty: '(no templates)',
    local: 'Open a file on this computer…',
    cancel: 'Cancel',
    saveAs: 'File name on the server (Cancel downloads it to this computer)',
    saved: 'Saved on the server',
    renderFailed: 'Cannot create the PDF',
  },
}

const boot: Boot = JSON.parse(document.getElementById('tcpdf-designer-boot')!.textContent || '{}')
const url = (params: Record<string, string>) => `${boot.api}?${new URLSearchParams(params)}`
const HEADERS = { 'X-Tcpdf-Designer': '1' }

async function errorText(res: Response): Promise<string> {
  try {
    const j = (await res.json()) as { error?: string }
    return j.error ?? `${res.status} ${res.statusText}`
  } catch {
    return `${res.status} ${res.statusText}`
  }
}

async function getJson<T>(params: Record<string, string>): Promise<T> {
  const res = await fetch(url(params), { credentials: 'same-origin' })
  if (!res.ok) throw new Error(await errorText(res))
  return (await res.json()) as T
}

function download(fileName: string, data: string | Uint8Array, mime: string) {
  const blob = new Blob([typeof data === 'string' ? data : new Uint8Array(data)], { type: mime })
  const href = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = href
  a.download = fileName
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.setTimeout(() => URL.revokeObjectURL(href), 1000)
}

function pickLocalFile(accept: string): Promise<{ name: string; text: string } | null> {
  return new Promise((resolve) => {
    const input = document.createElement('input')
    input.type = 'file'
    input.accept = accept
    input.onchange = async () => {
      const f = input.files?.[0]
      resolve(f ? { name: f.name, text: await f.text() } : null)
    }
    input.addEventListener('cancel', () => resolve(null))
    input.click()
  })
}

/** Current server file (shown in the title and used as the default name when saving) */
let currentFile: string | null = new URLSearchParams(location.search).get('file')

function setCurrentFile(name: string | null) {
  currentFile = name
  const u = new URL(location.href)
  if (name) u.searchParams.set('file', name)
  else u.searchParams.delete('file')
  history.replaceState(null, '', u)
  document.title = (name ? name + ' – ' : '') + document.title.replace(/^.* – /, '')
}

type OpenRequest = { accept: string; resolve: (v: { name: string; text: string } | null) => void }
let requestOpen: ((r: OpenRequest) => void) | null = null

function createHost(cfg: Config, msg: { current: (typeof MESSAGES)['ja'] }): DesignerHost {
  let fonts: Promise<FontSet> | null = null
  const fontBytes = async (params: Record<string, string>) => {
    const res = await fetch(url({ action: 'font', ...params }), { credentials: 'same-origin' })
    return res.ok ? new Uint8Array(await res.arrayBuffer()) : null
  }
  return {
    loadFonts() {
      fonts ??= (async () => {
        const out: FontSet = {}
        await Promise.all(
          cfg.fonts.map(async (k) => {
            const b = await fontBytes({ key: k })
            if (b) out[k] = b
          }),
        )
        return out
      })()
      return fonts
    },
    async saveFile(fileName, data, mime) {
      const isTemplate = typeof data === 'string' && mime === 'application/json' && fileName.endsWith(cfg.fileExtension)
      if (isTemplate && cfg.allowSave) {
        const name = window.prompt(msg.current.saveAs, currentFile ?? fileName)
        if (name) {
          const file = /\.(tcpdf|pdfjs)$/i.test(name) ? name : name + cfg.fileExtension
          const res = await fetch(url({ action: 'save', file }), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { ...HEADERS, 'Content-Type': 'application/json' },
            body: data as string,
          })
          if (!res.ok) throw new Error(await errorText(res))
          setCurrentFile(((await res.json()) as { name: string }).name)
          return
        }
      }
      download(fileName, data, mime)
    },
    openFile(accept) {
      if (!cfg.serverTemplates || !requestOpen) return pickLocalFile(accept)
      return new Promise((resolve) => requestOpen!({ accept, resolve }))
    },
    // Edits of a server file are not autosaved in the browser (only new / local templates are)
    storage: currentFile
      ? undefined
      : {
          load: () => localStorage.getItem('tcpdfTemplate.autosave'),
          save: (text) => {
            try {
              localStorage.setItem('tcpdfTemplate.autosave', text)
            } catch {
              // ignore quota errors
            }
          },
        },
    pdfWorkerSrc: boot.workerUrl,
    pdfCMapUrl: boot.cmapUrl,
    // Fonts configured on the server (custom families) are offered as "system fonts"
    ...(cfg.customFonts.length
      ? {
          systemFontsAuto: true,
          listSystemFonts: async () => cfg.customFonts.map((family) => ({ family })),
          loadSystemFont: (family: string, bold: boolean) => fontBytes({ family, bold: bold ? '1' : '' }),
        }
      : {}),
    rendererName: `TCPDF ${cfg.versions.tcpdf ?? ''}`.trim(),
    async renderPdf(design: TemplateDesign, data: Record<string, unknown>) {
      const res = await fetch(url({ action: 'render' }), {
        method: 'POST',
        credentials: 'same-origin',
        headers: { ...HEADERS, 'Content-Type': 'application/json' },
        body: JSON.stringify({ design, data }),
      })
      if (!res.ok) throw new Error(`${msg.current.renderFailed}: ${await errorText(res)}`)
      return new Uint8Array(await res.arrayBuffer())
    },
  }
}

/** Dialog that lists the server's templates */
function OpenDialog({ req, M, onClose }: { req: OpenRequest; M: (typeof MESSAGES)['ja']; onClose: () => void }) {
  const [files, setFiles] = useState<ServerFile[] | null>(null)
  const [error, setError] = useState('')
  useEffect(() => {
    getJson<ServerFile[]>({ action: 'list' }).then(setFiles, (e) => setError(String(e instanceof Error ? e.message : e)))
  }, [])
  const done = (v: { name: string; text: string } | null) => {
    req.resolve(v)
    onClose()
  }
  const openServer = async (name: string) => {
    try {
      const res = await fetch(url({ action: 'load', file: name }), { credentials: 'same-origin' })
      if (!res.ok) throw new Error(await errorText(res))
      const text = await res.text()
      setCurrentFile(name)
      done({ name, text })
    } catch (e) {
      setError(String(e instanceof Error ? e.message : e))
    }
  }
  return (
    <div className="tpd-back" onClick={() => done(null)}>
      <div className="tpd-dialog" role="dialog" aria-label={M.open} onClick={(e) => e.stopPropagation()}>
        <h3>{M.open}</h3>
        <h4>{M.server}</h4>
        {error && <p className="tpd-error">{error}</p>}
        <ul className="tpd-files">
          {files === null && !error && <li className="tpd-note">{M.loading}</li>}
          {files?.length === 0 && <li className="tpd-note">{M.empty}</li>}
          {files?.map((f) => (
            <li key={f.name}>
              <button type="button" onClick={() => void openServer(f.name)}>
                <span>{f.name}</span>
                <small>{new Date(f.modified).toLocaleString()}</small>
              </button>
            </li>
          ))}
        </ul>
        <div className="tpd-actions">
          <button
            type="button"
            onClick={async () => {
              const f = await pickLocalFile(req.accept)
              if (f) setCurrentFile(null)
              done(f)
            }}
          >
            {M.local}
          </button>
          <span className="tpd-spacer" />
          <button type="button" onClick={() => done(null)}>
            {M.cancel}
          </button>
        </div>
      </div>
    </div>
  )
}

function App() {
  const [cfg, setCfg] = useState<Config | null>(null)
  const [initial, setInitial] = useState<{ design?: TemplateDesign; error?: string } | null>(null)
  const [openReq, setOpenReq] = useState<OpenRequest | null>(null)
  const lang = new URLSearchParams(location.search).get('lang')

  useEffect(() => {
    getJson<Config>({ action: 'config', ...(lang ? { lang } : {}) })
      .then(async (c) => {
        setCfg(c)
        if (!currentFile) return setInitial({})
        try {
          const res = await fetch(url({ action: 'load', file: currentFile }), { credentials: 'same-origin' })
          if (!res.ok) throw new Error(await errorText(res))
          setInitial({ design: parseDesign(await res.text()) })
          setCurrentFile(currentFile)
        } catch (e) {
          setCurrentFile(null)
          setInitial({ error: String(e instanceof Error ? e.message : e) })
        }
      })
      .catch((e) => setInitial({ error: String(e instanceof Error ? e.message : e) }))
  }, [])

  useEffect(() => {
    requestOpen = setOpenReq
    return () => {
      requestOpen = null
    }
  }, [])

  // Without a fixed language the designer shows a toggle; its last choice wins over the server's guess
  const [chosen, setChosen] = useState<Locale | null>(() => loadLocaleChoice())
  const locale: Locale = cfg ? (cfg.localeFixed ? cfg.locale : (chosen ?? cfg.locale)) : document.documentElement.lang === 'en' ? 'en' : 'ja'
  const M = MESSAGES[locale]
  const msg = useMemo(() => ({ current: M }), [])
  msg.current = M
  useEffect(() => {
    document.documentElement.lang = locale
  }, [locale])
  const host = useMemo(() => (cfg ? createHost(cfg, msg) : null), [cfg])

  if (!cfg || !host || !initial) return <div className="tpd-loading">{initial?.error ? `${M.failed}: ${initial.error}` : M.loading}</div>
  return (
    <>
      {initial.error && <div className="tpd-banner">{`${M.failed}: ${initial.error}`}</div>}
      <PdfTemplateDesigner
        host={host}
        initialDesign={initial.design}
        locale={cfg.localeFixed ? cfg.locale : undefined}
        defaultLocale={cfg.locale}
        onLocaleChange={setChosen}
        fileExtension={cfg.fileExtension}
        className="is-web"
        style={{ flex: 1, minHeight: 0 }}
      />
      {openReq && <OpenDialog req={openReq} M={M} onClose={() => setOpenReq(null)} />}
    </>
  )
}

createRoot(document.getElementById('tcpdf-designer')!).render(<App />)
