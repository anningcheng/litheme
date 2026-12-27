/**
 * One-command production theme packager.
 *
 * Packages ../aurora-builder into dist/litheme-<version>.zip with
 * top-level `aurora-builder/` folder, excluding any dev/VCS/stale clutter,
 * and runs the full post-pack verification gate (scripts/verify-pack.mjs).
 */
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, readdirSync, readFileSync, statSync, unlinkSync, writeFileSync } from 'node:fs'
import { resolve, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const studioRoot = resolve(__dirname, '..')
const themeDir = resolve(studioRoot, '../aurora-builder')
const distDir = resolve(studioRoot, 'dist')

const styleCss = readFileSync(resolve(themeDir, 'style.css'), 'utf-8')
const versionMatch = styleCss.match(/^Version:\s*([0-9.]+)/im)
if (!versionMatch) throw new Error('Missing theme version')
const version = versionMatch[1]
const zipPath = resolve(distDir, `litheme-${version}.zip`)

const studioManifestPath = resolve(themeDir, 'assets/build/.vite/manifest.json')
if (!existsSync(studioManifestPath)) {
  console.error('Error: assets/build/.vite/manifest.json not found. Run `npm run build` first.')
  process.exit(1)
}

const studioManifest = JSON.parse(readFileSync(studioManifestPath, 'utf-8'))
const studioFiles = new Set(['.vite/manifest.json'])
for (const entry of Object.values(studioManifest)) {
  for (const file of [entry.file, ...(entry.css || []), ...(entry.assets || [])]) {
    if (!file) continue
    studioFiles.add(file)
    if (!existsSync(resolve(themeDir, 'assets/build', file))) {
      throw new Error('Missing studio build asset assets/build/' + file)
    }
  }
}

const entries = JSON.parse(readFileSync(resolve(themeDir, 'assets/theme-manifest.json'), 'utf8'))
const staticFrontAssets = [
  'css/admin-commerce.css',
  'css/content-paywall.css',
  'css/qr-login.css',
  'js/admin-commerce.js',
  'js/content-guard.js',
  'js/qr-login.js',
]
const frontFiles = new Set([
  ...Object.values(entries).flatMap((entry) => [entry.file, ...(entry.css || []), ...(entry.assets || [])]).filter(Boolean),
  ...staticFrontAssets.filter((file) => existsSync(resolve(themeDir, 'assets', file))),
])
for (const key of ['main.ts', 'ts/preview.ts', 'ts/menu-meta.ts', 'scss/account.scss']) {
  if (!entries[key]?.isEntry) throw new Error('Missing front-end entry ' + key)
}
for (const entry of Object.values(entries)) {
  for (const key of [...(entry.imports || []), ...(entry.dynamicImports || [])]) {
    if (!entries[key]) throw new Error('Missing front-end dependency ' + key)
  }
}
for (const file of ['inc/Core/ModuleRegistry.php', 'assets/css/main.css', 'assets/js/main.js', 'inc/Support/icons.json', 'assets/vendor/hls.light.min.mjs', ...Array.from(frontFiles, (file) => 'assets/' + file)]) {
  if (!existsSync(resolve(themeDir, file))) throw new Error('Missing theme asset ' + file)
}

// Prune stale unreferenced hashed chunks left over from earlier front-end builds
// (aurora-builder/src/vite.config.mjs uses emptyOutDir: false to preserve images/vendor/build).
for (const sub of ['js/chunks', 'css/chunks']) {
  const dir = resolve(themeDir, 'assets', sub)
  if (!existsSync(dir)) continue
  for (const name of readdirSync(dir)) {
    const rel = `${sub}/${name}`
    if (!frontFiles.has(rel)) {
      unlinkSync(resolve(dir, name))
      console.log(`Pruned stale chunk: assets/${rel}`)
    }
  }
}

mkdirSync(distDir, { recursive: true })

// Use Python's built-in zipfile for cross-platform deterministic archive creation
// with POSIX forward slashes (required by WordPress theme installer).
const pyScript = `
import json, os, sys, zipfile
theme_dir, zip_path = sys.argv[1], sys.argv[2]
exclude_dirs = {'node_modules', '.git', '.vscode', '.idea', '__pycache__', 'src'}
exclude_files = {'.DS_Store', 'Thumbs.db', '.gitignore', 'package.json', 'package-lock.json', 'vite.config.mjs', 'tsconfig.json'}
front_files = set(json.loads(sys.argv[3]))
studio_files = set(json.loads(sys.argv[4]))
count = 0
with zipfile.ZipFile(zip_path, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
    for root, dirs, files in os.walk(theme_dir):
        dirs[:] = sorted(d for d in dirs if d not in exclude_dirs)
        for fn in sorted(files):
            if fn in exclude_files:
                continue
            full = os.path.join(root, fn)
            path = os.path.relpath(full, theme_dir).replace('\\\\', '/')
            if path.startswith(('assets/css/', 'assets/js/')) and path[7:] not in front_files:
                continue
            if path.startswith('assets/build/') and path[13:] not in studio_files:
                continue
            rel = os.path.relpath(full, os.path.dirname(theme_dir)).replace('\\\\', '/')
            zf.write(full, rel)
            count += 1
print(f'Packed {count} files -> {zip_path}')
`

execFileSync('python', ['-c', pyScript, themeDir, zipPath, JSON.stringify([...frontFiles]), JSON.stringify([...studioFiles])], { stdio: 'inherit' })
// Upload this next to the zip: inc/Core/Updater.php reads it from the latest release.
const header = (name) => styleCss.match(new RegExp(`^${name}:\\s*(.+?)\\s*$`, 'm'))?.[1]
writeFileSync(resolve(distDir, 'update.json'), JSON.stringify({
  version,
  requires: header('Requires at least'),
  requires_php: header('Requires PHP'),
  tested: header('Tested up to'),
}, null, 2) + '\n')
const kb = (statSync(zipPath).size / 1024).toFixed(1)
console.log(`Archive size: ${kb} KB`)

// Run the release verification gate immediately after packaging.
execFileSync(process.execPath, [resolve(__dirname, 'verify-pack.mjs')], { stdio: 'inherit' })
