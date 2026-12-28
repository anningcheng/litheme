/**
 * 一键式工作空间校验脚本（PHP 语法检查 + TS 类型检查 + npm 审计）。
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
  // npm 在 Windows 上是 .cmd 批处理，需要 shell；node 可执行文件带空格路径时不能被 shell 拆分。
  const useShell = process.platform === 'win32' && (cmd === 'npm' || cmd === 'npx')
  const res = spawnSync(cmd, args, { cwd, stdio: 'inherit', shell: useShell })
  if (res.status !== 0) {
    console.error(`FAILED: ${label}`)
    failed = true
  }
}

// 1. PHP 语法检查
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

// 2. PHP 自动化测试
if (phpCheck.status === 0) {
  run('PHP tests', 'php', [join(__dirname, '..', 'tests', 'php', 'run-tests.php')], studioRoot)
} else {
  console.warn('WARN: php binary not found in PATH, skipping PHP tests')
}

// 3. TypeScript 检查
run('Typecheck aurora-studio', 'npm', ['run', 'typecheck'], studioRoot)
run('Typecheck aurora-builder/src', 'npm', ['run', 'typecheck'], frontRoot)

// 4. 架构护栏
run('Architecture guard', process.execPath, [join(__dirname, 'check-architecture.mjs')], studioRoot)

// 5. 生产依赖审计
run('Audit aurora-studio (prod)', 'npm', ['audit', '--omit=dev'], studioRoot)
run('Audit aurora-builder/src (prod)', 'npm', ['audit', '--omit=dev'], frontRoot)

if (failed) {
  console.error('\nVerification FAILED.')
  process.exit(1)
}
console.log('\nAll checks PASSED.')
