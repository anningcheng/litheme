/**
 * One-command production theme packager.
 *
 * Packages ../aurora-builder into dist/litheme-<version>.zip with
 * top-level `aurora-builder/` folder, excluding any dev/VCS clutter.
 */
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { resolve, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const studioRoot = resolve(__dirname, '..')
const themeDir = resolve(studioRoot, '../aurora-builder')
const distDir = resolve(studioRoot, 'dist')

const styleCss = readFileSync(resolve(themeDir, 'style.css'), 'utf-8')
const versionMatch = styleCss.match(/Version:\s*([0-9.]+)/i)
if (!versionMatch) throw new Error('Missing theme version')
const version = versionMatch[1]
const zipPath = resolve(distDir, `litheme-${version}.zip`)

if (!existsSync(resolve(themeDir, 'assets/build/.vite/manifest.json'))) {
  console.error('Error: assets/build/.vite/manifest.json not found. Run `npm run build` first.')
  process.exit(1)
}

for (const file of ['inc/Core/ModuleRegistry.php','assets/css/base.css','assets/js/core.js','inc/Support/icons.json','assets/vendor/hls.light.min.mjs']) {
  if(!existsSync(resolve(themeDir,file))) throw new Error('Missing theme asset '+file)
}
mkdirSync(distDir, { recursive: true })

// Use Python's built-in zipfile for cross-platform deterministic archive creation
// with POSIX forward slashes (required by WordPress theme installer).
const pyScript = `
import os, sys, zipfile
theme_dir, zip_path = sys.argv[1], sys.argv[2]
exclude_dirs = {'node_modules', '.git', '.vscode', '.idea', '__pycache__'}
exclude_files = {'.DS_Store', 'Thumbs.db', '.gitignore'}
count = 0
with zipfile.ZipFile(zip_path, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
    for root, dirs, files in os.walk(theme_dir):
        dirs[:] = sorted(d for d in dirs if d not in exclude_dirs)
        for fn in sorted(files):
            if fn in exclude_files:
                continue
            full = os.path.join(root, fn)
            rel = os.path.relpath(full, os.path.dirname(theme_dir)).replace('\\\\', '/')
            zf.write(full, rel)
            count += 1
print(f'Packed {count} files -> {zip_path}')
`

execFileSync('python', ['-c', pyScript, themeDir, zipPath], { stdio: 'inherit' })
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
