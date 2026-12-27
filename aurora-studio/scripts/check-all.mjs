/**
 * One-command workspace verification script (PHP syntax + TS typechecks + npm audit).
 */
import { spawnSync } from 'node:child_process'
import { readdirSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const studioRoot = resolve(__dirname, '..')
const themeDir = resolve(studioRoot, '../aurora-builder')
const frontRoot = resolve(themeDir, 'src')

let failed = false

function run(label, cmd, args, cwd) {
  console.log(`\n==> ${label}`)
  const res = spawnSync(cmd, args, { cwd, stdio: 'inherit', shell: process.platform === 'win32' })
  if (res.status !== 0) {
    console.error(`FAILED: ${label}`)
    failed = true
  }
}

// 1. PHP lint
console.log('\n==> PHP syntax check')
const phpCheck = spawnSync('php', ['-v'], { stdio: 'ignore' })
if (phpCheck.status !== 0) {
  console.warn('WARN: php binary not found in PATH, skipping php -l')
} else {
  const phpFiles = []
  const walk = (dir) => {
    for (const entry of readdirSync(dir, { withFileTypes: true })) {
      if (entry.isDirectory()) {
        if (['node_modules', '.git', 'src'].includes(entry.name)) continue
        walk(join(dir, entry.name))
      } else if (entry.isFile() && entry.name.endsWith('.php')) {
        phpFiles.push(join(dir, entry.name))
      }
    }
  }
  walk(themeDir)
  let phpErrors = 0
  for (const file of phpFiles) {
    const res = spawnSync('php', ['-l', file], { encoding: 'utf-8' })
    if (res.status !== 0) {
      console.error(`PHP error in ${file}:\n${res.stderr || res.stdout}`)
      phpErrors++
    }
  }
  if (phpErrors > 0) {
    failed = true
  } else {
    console.log(`OK: ${phpFiles.length} PHP files passed php -l`)
  }
}

// 2. TypeScript checks
run('Typecheck aurora-studio', 'npm', ['run', 'typecheck'], studioRoot)
run('Typecheck aurora-builder/src', 'npm', ['run', 'typecheck'], frontRoot)

// 3. Production dependency audits
run('Audit aurora-studio (prod)', 'npm', ['audit', '--omit=dev'], studioRoot)
run('Audit aurora-builder/src (prod)', 'npm', ['audit', '--omit=dev'], frontRoot)

if (failed) {
  console.error('\nVerification FAILED.')
  process.exit(1)
}
console.log('\nAll checks PASSED.')
