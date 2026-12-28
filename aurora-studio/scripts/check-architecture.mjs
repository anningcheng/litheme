/**
 * 轻量架构护栏：检查关键分层依赖、模板数据库访问与超大文件增长。
 */
import { existsSync, readFileSync, readdirSync } from 'node:fs'
import { dirname, join, relative, resolve, sep } from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = dirname(fileURLToPath(import.meta.url))
const themeDir = resolve(__dirname, '../../aurora-builder')
const incDir = join(themeDir, 'inc')
const templatesDir = join(themeDir, 'templates')

// 这些历史文件仍反向引用 Core/SaaS；只允许维持现状，不允许新文件加入。
const CORE_SAAS_LEGACY = new Set([
  'Core/FieldValidator.php',
  'Core/Rest.php',
  'Core/SavedBlocks.php',
  'Core/Tree.php',
])
const SUPPORT_LEGACY = new Set([
  'Support/Html.php',
  'Support/Icons.php',
  'Support/Media.php',
  'Support/TemplateTags.php',
])

// 已存在的大文件：允许逐步拆分，但禁止继续增长；新文件不得超过 800 行。
const LARGE_FILE_LIMITS = new Map([])
const NEW_FILE_LIMIT = 800

const errors = []
const toPosix = (value) => value.split(sep).join('/')

function walkPhp(dir) {
  if (!existsSync(dir)) return []
  const files = []
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const full = join(dir, entry.name)
    if (entry.isDirectory()) files.push(...walkPhp(full))
    else if (entry.isFile() && entry.name.endsWith('.php')) files.push(full)
  }
  return files
}

function lineCount(source) {
  return source.split(/\r?\n/).length
}

function checkReferences(dir, baseDir, pattern, allowed, message) {
  for (const file of walkPhp(dir)) {
    const rel = toPosix(relative(baseDir, file))
    const source = readFileSync(file, 'utf8')
    if (!pattern.test(source)) continue
    if (allowed && allowed.has(rel)) continue
    errors.push(`${message}: inc/${rel}`)
  }
}

// 1. Core 不再依赖 Commerce；对 SaaS 的既有引用只保留历史白名单。
checkReferences(
  join(incDir, 'Core'),
  incDir,
  /Litheme\\+(?:Commerce)\\+/,
  null,
  'Core 层禁止引用 Commerce',
)
checkReferences(
  join(incDir, 'Core'),
  incDir,
  /Litheme\\+(?:Saas)\\+/,
  CORE_SAAS_LEGACY,
  'Core 层出现新的 SaaS 引用',
)

// 2. Support 应保持为叶子工具层；既有 WordPress 集成文件暂列白名单。
checkReferences(
  join(incDir, 'Support'),
  incDir,
  /Litheme\\+(?:Core|Saas)\\+/,
  SUPPORT_LEGACY,
  'Support 层出现新的业务层引用',
)

// 3. 模板不得直接访问数据库。
for (const file of walkPhp(templatesDir)) {
  if (/\$wpdb\b/.test(readFileSync(file, 'utf8'))) {
    errors.push(`模板禁止直接访问数据库: ${toPosix(relative(themeDir, file))}`)
  }
}

// 4. 超大文件只允许缩小，不允许继续增长；新文件不得超过阈值。
for (const file of [...walkPhp(incDir), ...walkPhp(templatesDir)]) {
  const rel = toPosix(relative(themeDir, file))
  const lines = lineCount(readFileSync(file, 'utf8'))
  const limit = LARGE_FILE_LIMITS.get(rel)
  if (limit && lines > limit) {
    errors.push(`大文件继续增长: ${rel} (${lines} > 基线 ${limit})`)
  } else if (!limit && lines > NEW_FILE_LIMIT) {
    errors.push(`新文件超过 ${NEW_FILE_LIMIT} 行: ${rel} (${lines} 行)`)
  }
}

if (errors.length) {
  console.error('Architecture check FAILED:')
  for (const error of errors) console.error(`- ${error}`)
  process.exit(1)
}

console.log('Architecture check PASSED')
console.log(`  - Core -> Commerce: 0`)
console.log(`  - Core -> SaaS legacy allowlist: ${CORE_SAAS_LEGACY.size} files`)
console.log(`  - Support legacy allowlist: ${SUPPORT_LEGACY.size} files`)
console.log(`  - Oversized legacy files locked: ${LARGE_FILE_LIMITS.size} files`)
console.log(`  - Templates direct $wpdb: 0`)
