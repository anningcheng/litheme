/**
 * Release archive verification gate.
 *
 * Fails with a non-zero exit code if:
 *  - Theme versions across style.css, functions.php, studio package.json, and dist/update.json drift
 *  - Studio or front-end Vite builds are older than their source files
 *  - Required manifest entries or referenced assets are missing
 *  - dist/litheme-<version>.zip is missing, contains forbidden/legacy/stale files,
 *    or differs byte-for-byte (SHA-256) from current workspace theme files
 *  - Vulnerable swiper (<12.1.2) is pinned in lockfile
 *  - Any PHP file under aurora-builder/ has a syntax error
 */
import { execFileSync, spawnSync } from 'node:child_process'
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const studioRoot = resolve(__dirname, '..')
const themeDir = resolve(studioRoot, '../aurora-builder')
const distDir = resolve(studioRoot, 'dist')

const errors = []
const fail = (msg) => errors.push(msg)

function newestMtime(dir, excludeDirs = new Set()) {
  let maxMs = 0
  let maxFile = ''
  const walk = (cur) => {
    for (const entry of readdirSync(cur, { withFileTypes: true })) {
      if (entry.isDirectory()) {
        if (excludeDirs.has(entry.name)) continue
        walk(join(cur, entry.name))
      } else if (entry.isFile()) {
        const full = join(cur, entry.name)
        const ms = statSync(full).mtimeMs
        if (ms > maxMs) {
          maxMs = ms
          maxFile = full
        }
      }
    }
  }
  walk(dir)
  return { ms: maxMs, file: maxFile }
}

function compareSemver(a, b) {
  const pa = a.split('.').map((n) => Number.parseInt(n, 10) || 0)
  const pb = b.split('.').map((n) => Number.parseInt(n, 10) || 0)
  for (let i = 0; i < 3; i++) {
    if ((pa[i] || 0) !== (pb[i] || 0)) return (pa[i] || 0) - (pb[i] || 0)
  }
  return 0
}

// 1. Version consistency
const styleCss = readFileSync(resolve(themeDir, 'style.css'), 'utf-8')
const styleVersion = styleCss.match(/^Version:\s*([0-9.]+)/im)?.[1]
const functionsPhp = readFileSync(resolve(themeDir, 'functions.php'), 'utf-8')
const phpVersion = functionsPhp.match(/define\(\s*'LITHEME_VERSION',\s*'([0-9.]+)'\s*\)/)?.[1]
const studioPkg = JSON.parse(readFileSync(resolve(studioRoot, 'package.json'), 'utf-8'))
const pkgVersion = studioPkg.version

if (!styleVersion) fail('Missing Version header in aurora-builder/style.css')
if (!phpVersion) fail('Missing LITHEME_VERSION in aurora-builder/functions.php')
if (styleVersion && phpVersion && styleVersion !== phpVersion) {
  fail(`Version mismatch: style.css (${styleVersion}) !== functions.php (${phpVersion})`)
}
if (styleVersion && pkgVersion && styleVersion !== pkgVersion) {
  fail(`Version mismatch: style.css (${styleVersion}) !== aurora-studio/package.json (${pkgVersion})`)
}

const version = styleVersion || pkgVersion || ''
const zipPath = resolve(distDir, `litheme-${version}.zip`)
const updateJsonPath = resolve(distDir, 'update.json')

if (!existsSync(updateJsonPath)) {
  fail(`Missing release metadata: ${updateJsonPath}`)
} else {
  const updateMeta = JSON.parse(readFileSync(updateJsonPath, 'utf-8'))
  if (updateMeta.version !== version) {
    fail(`update.json version (${updateMeta.version}) !== theme version (${version})`)
  }
}

// 2. Build freshness vs source files
const studioManifestPath = resolve(themeDir, 'assets/build/.vite/manifest.json')
const frontManifestPath = resolve(themeDir, 'assets/theme-manifest.json')

if (!existsSync(studioManifestPath)) {
  fail('Missing Studio manifest: aurora-builder/assets/build/.vite/manifest.json')
} else {
  const manifestMtime = statSync(studioManifestPath).mtimeMs
  const srcNewest = newestMtime(resolve(studioRoot, 'src'))
  for (const cfgFile of ['package.json', 'vite.config.ts']) {
    const full = resolve(studioRoot, cfgFile)
    if (existsSync(full)) {
      const ms = statSync(full).mtimeMs
      if (ms > srcNewest.ms) {
        srcNewest.ms = ms
        srcNewest.file = full
      }
    }
  }
  if (manifestMtime + 1000 < srcNewest.ms) {
    fail(`Studio build is stale: ${srcNewest.file} is newer than assets/build/.vite/manifest.json`)
  }
}

if (!existsSync(frontManifestPath)) {
  fail('Missing front-end manifest: aurora-builder/assets/theme-manifest.json')
} else {
  const manifestMtime = statSync(frontManifestPath).mtimeMs
  const frontNewest = newestMtime(resolve(themeDir, 'src'), new Set(['node_modules']))
  if (manifestMtime + 1000 < frontNewest.ms) {
    fail(`Front-end build is stale: ${frontNewest.file} is newer than assets/theme-manifest.json`)
  }
}

// 3. Manifest completeness & referenced files
const studioFiles = new Set(['.vite/manifest.json'])
if (existsSync(studioManifestPath)) {
  const studioManifest = JSON.parse(readFileSync(studioManifestPath, 'utf-8'))
  for (const key of ['src/main.ts', 'src/views/builder/BuilderApp.vue', 'src/views/settings/SettingsApp.vue', 'src/views/saas/SaasApp.vue']) {
    if (!studioManifest[key]?.file) {
      fail(`Missing Studio manifest entry: ${key}`)
    }
  }
  for (const entry of Object.values(studioManifest)) {
    for (const file of [entry.file, ...(entry.css || []), ...(entry.assets || [])]) {
      if (!file) continue
      studioFiles.add(file)
      if (!existsSync(resolve(themeDir, 'assets/build', file))) {
        fail(`Missing Studio build file on disk: assets/build/${file}`)
      }
    }
  }
}

const staticFrontAssets = [
  'css/admin-commerce.css',
  'css/content-paywall.css',
  'css/qr-login.css',
  'js/admin-commerce.js',
  'js/content-guard.js',
  'js/qr-login.js',
]
const frontFiles = new Set(staticFrontAssets.filter((file) => existsSync(resolve(themeDir, 'assets', file))))
if (existsSync(frontManifestPath)) {
  const frontManifest = JSON.parse(readFileSync(frontManifestPath, 'utf-8'))
  for (const key of ['main.ts', 'ts/preview.ts', 'ts/menu-meta.ts', 'scss/account.scss']) {
    if (!frontManifest[key]?.isEntry) {
      fail(`Missing front-end manifest entry: ${key}`)
    }
  }
  for (const entry of Object.values(frontManifest)) {
    for (const dep of [...(entry.imports || []), ...(entry.dynamicImports || [])]) {
      if (!frontManifest[dep]) {
        fail(`Missing front-end manifest dependency: ${dep}`)
      }
    }
    for (const file of [entry.file, ...(entry.css || []), ...(entry.assets || [])]) {
      if (!file) continue
      frontFiles.add(file)
      if (!existsSync(resolve(themeDir, 'assets', file))) {
        fail(`Missing front-end build file on disk: assets/${file}`)
      }
    }
  }
}

// 4. Security check: swiper >= 12.1.2 (GHSA-hmx5-qpq5-p643)
const frontLockPath = resolve(themeDir, 'src/package-lock.json')
if (existsSync(frontLockPath)) {
  const lock = JSON.parse(readFileSync(frontLockPath, 'utf-8'))
  const swiperVer = lock.packages?.['node_modules/swiper']?.version || ''
  if (!swiperVer || compareSemver(swiperVer, '12.1.2') < 0) {
    fail(`Vulnerable swiper version in lockfile: ${swiperVer || 'missing'} (require >= 12.1.2 for GHSA-hmx5-qpq5-p643)`)
  }
}

// 5. Archive byte-for-byte SHA-256 parity & hygiene check
if (!existsSync(zipPath)) {
  fail(`Missing release archive: ${zipPath} — run "npm run pack" in aurora-studio`)
} else {
  const pyVerify = `
import hashlib, json, os, sys, zipfile

theme_dir, zip_path = sys.argv[1], sys.argv[2]
front_files = set(json.loads(sys.argv[3]))
studio_files = set(json.loads(sys.argv[4]))

exclude_dirs = {'node_modules', '.git', '.vscode', '.idea', '__pycache__', 'src'}
exclude_files = {'.DS_Store', 'Thumbs.db', '.gitignore', 'package.json', 'package-lock.json', 'vite.config.mjs', 'tsconfig.json'}
legacy_forbidden = {
    'aurora-builder/assets/css/base.css',
    'aurora-builder/assets/css/chrome.css',
    'aurora-builder/assets/js/core.js',
}

expected = {}
for root, dirs, files in os.walk(theme_dir):
    dirs[:] = sorted(d for d in dirs if d not in exclude_dirs)
    for fn in sorted(files):
        if fn in exclude_files:
            continue
        full = os.path.join(root, fn)
        rel_theme = os.path.relpath(full, theme_dir).replace('\\\\', '/')
        if rel_theme.startswith(('assets/css/', 'assets/js/')) and rel_theme[7:] not in front_files:
            continue
        if rel_theme.startswith('assets/build/') and rel_theme[13:] not in studio_files:
            continue
        arcname = 'aurora-builder/' + rel_theme
        with open(full, 'rb') as fh:
            expected[arcname] = hashlib.sha256(fh.read()).hexdigest()

errs = []
seen = set()
with zipfile.ZipFile(zip_path, 'r') as zf:
    bad = zf.testzip()
    if bad is not None:
        errs.append(f'Corrupt zip member: {bad}')
    for info in zf.infolist():
        name = info.filename
        if '\\\\' in name:
            errs.append(f'Non-POSIX path separator in zip: {name}')
        if not name.startswith('aurora-builder/'):
            errs.append(f'Entry outside aurora-builder/ root: {name}')
        if info.is_dir():
            continue
        if name in seen:
            errs.append(f'Duplicate zip entry: {name}')
        seen.add(name)
        if name in legacy_forbidden or name.startswith(('aurora-builder/src/', 'aurora-builder/assets/css/modules/', 'aurora-builder/assets/js/modules/')):
            errs.append(f'Forbidden or legacy file inside zip: {name}')
        digest = hashlib.sha256(zf.read(name)).hexdigest()
        if name not in expected:
            errs.append(f'Unexpected/stale file inside zip: {name}')
        elif expected[name] != digest:
            errs.append(f'Stale content in zip (SHA-256 mismatch): {name}')

for missing in sorted(set(expected.keys()) - seen):
    errs.append(f'Missing file in zip: {missing}')

print(json.dumps({'count': len(seen), 'errors': errs}))
`
  const raw = execFileSync(
    'python',
    ['-c', pyVerify, themeDir, zipPath, JSON.stringify([...frontFiles]), JSON.stringify([...studioFiles])],
    { encoding: 'utf-8' },
  )
  const report = JSON.parse(raw)
  for (const e of report.errors) fail(e)
  if (!report.errors.length) {
    console.log(`Archive verified: ${report.count} files match workspace SHA-256 (${zipPath})`)
  }
}

// 6. PHP syntax lint across all theme PHP files (when php CLI is available)
const phpCheck = spawnSync('php', ['-v'], { stdio: 'ignore' })
if (phpCheck.status === 0) {
  const phpFiles = []
  const walkPhp = (cur) => {
    for (const entry of readdirSync(cur, { withFileTypes: true })) {
      if (entry.isDirectory()) {
        if (entry.name === 'src' || entry.name === 'node_modules' || entry.name === '.git') continue
        walkPhp(join(cur, entry.name))
      } else if (entry.isFile() && entry.name.endsWith('.php')) {
        phpFiles.push(join(cur, entry.name))
      }
    }
  }
  walkPhp(themeDir)
  for (const file of phpFiles) {
    const res = spawnSync('php', ['-l', file], { encoding: 'utf-8' })
    if (res.status !== 0) {
      fail(`PHP syntax error in ${file}: ${(res.stderr || res.stdout || '').trim()}`)
    }
  }
  console.log(`PHP syntax verified: ${phpFiles.length} files passed php -l`)
}

if (errors.length) {
  console.error('\nPack verification FAILED:')
  for (const err of errors) console.error('  - ' + err)
  process.exit(1)
}

console.log(`Release gate PASSED for litheme-${version}.zip`)
