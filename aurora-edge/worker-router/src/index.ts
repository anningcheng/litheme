/**
 * Litheme Edge Router (Cloudflare Worker)
 *
 * Responsibilities:
 *  - Maps custom hostnames & free subdomains via KV (`DOMAIN_MAP`)
 *  - Serves immutable static HTML builds directly from R2 (`RELEASES_BUCKET`)
 *  - Zero-flicker edge A/B traffic splitting via sticky cookies (SEO bots pinned to control 'A')
 *  - Multi-locale path routing (e.g. /en, /ja) with fallback to defaultLocale
 */

export interface Env {
  DOMAIN_MAP: KVNamespace
  RELEASES_BUCKET: R2Bucket
  DEFAULT_SUBDOMAIN_ROOT?: string
}

interface DomainRoute {
  landingUuid: string
  releaseId: number
  status: 'live' | 'paused' | 'banned'
  defaultLocale?: string
}

interface ReleaseManifest {
  landingUuid: string
  releaseId: number
  defaultLocale: string
  abEnabled: boolean
  locales: Record<
    string,
    {
      variants: Array<{ key: string; weight: number; isControl: boolean; path: string }>
    }
  >
}

const BOT_UA = /bot|crawler|spider|slurp|bingpreview|facebookexternalhit|whatsapp|baiduspider|googlebot/i

function parseCookie(header: string | null, name: string): string | null {
  if (!header) return null
  for (const part of header.split(';')) {
    const [k, ...rest] = part.trim().split('=')
    if (k === name) return decodeURIComponent(rest.join('='))
  }
  return null
}

function pickVariant(
  variants: Array<{ key: string; weight: number; isControl: boolean; path: string }>,
  existingKey: string | null,
  isBot: boolean,
): { key: string; path: string; setCookie: boolean } {
  if (!variants.length) {
    return { key: 'A', path: 'zh-CN/A.html', setCookie: false }
  }
  const control = variants.find((v) => v.isControl) || variants[0]
  if (isBot || variants.length === 1) {
    return { key: control.key, path: control.path, setCookie: false }
  }
  if (existingKey) {
    const hit = variants.find((v) => v.key === existingKey)
    if (hit) return { key: hit.key, path: hit.path, setCookie: false }
  }
  const total = variants.reduce((sum, v) => sum + Math.max(0, v.weight), 0)
  if (total <= 0) return { key: control.key, path: control.path, setCookie: true }
  let roll = Math.random() * total
  for (const v of variants) {
    roll -= Math.max(0, v.weight)
    if (roll <= 0) return { key: v.key, path: v.path, setCookie: true }
  }
  return { key: control.key, path: control.path, setCookie: true }
}

export default {
  async fetch(request: Request, env: Env): Promise<Response> {
    if (request.method !== 'GET' && request.method !== 'HEAD') {
      return new Response('Method Not Allowed', { status: 405 })
    }

    const url = new URL(request.url)
    const host = url.hostname.toLowerCase()
    const rawRoute = await env.DOMAIN_MAP.get(`domain:${host}`)
    if (!rawRoute) {
      return new Response('Landing page not configured for this domain.', { status: 404 })
    }

    let route: DomainRoute
    try {
      route = JSON.parse(rawRoute) as DomainRoute
    } catch {
      return new Response('Invalid edge routing metadata.', { status: 502 })
    }

    if (route.status !== 'live') {
      return new Response(
        route.status === 'banned' ? 'This page has been suspended.' : 'This landing page is currently paused.',
        { status: route.status === 'banned' ? 451 : 503 },
      )
    }

    const prefix = `releases/${route.landingUuid}/${route.releaseId}`
    const manifestObj = await env.RELEASES_BUCKET.get(`${prefix}/manifest.json`)
    if (!manifestObj) {
      return new Response('Release artifact missing.', { status: 404 })
    }
    const manifest = (await manifestObj.json()) as ReleaseManifest

    // Resolve locale from first path segment (e.g. /en) or defaultLocale
    const seg = url.pathname.replace(/^\/+|\/+$/g, '').split('/')[0] || ''
    const locale = seg && manifest.locales[seg] ? seg : manifest.defaultLocale || Object.keys(manifest.locales)[0]
    const localeEntry = manifest.locales[locale]
    if (!localeEntry) {
      return new Response('Locale not available.', { status: 404 })
    }

    const cookieName = `__lt_ab_${route.landingUuid.replace(/-/g, '').slice(0, 12)}`
    const existingVariant = parseCookie(request.headers.get('Cookie'), cookieName)
    const isBot = BOT_UA.test(request.headers.get('User-Agent') || '')
    const chosen = manifest.abEnabled
      ? pickVariant(localeEntry.variants, existingVariant, isBot)
      : {
          key: localeEntry.variants[0]?.key || 'A',
          path: localeEntry.variants[0]?.path || `${locale}/A.html`,
          setCookie: false,
        }

    const htmlObj = await env.RELEASES_BUCKET.get(`${prefix}/${chosen.path}`)
    if (!htmlObj) {
      return new Response('Page HTML artifact not found.', { status: 404 })
    }

    const headers = new Headers()
    headers.set('Content-Type', 'text/html; charset=utf-8')
    headers.set('Cache-Control', manifest.abEnabled ? 'private, max-age=60' : 'public, max-age=300, s-maxage=3600')
    headers.set('X-Content-Type-Options', 'nosniff')
    headers.set('Referrer-Policy', 'strict-origin-when-cross-origin')
    headers.set('X-Litheme-Release', String(route.releaseId))
    headers.set('X-Litheme-Variant', chosen.key)
    if (chosen.setCookie) {
      headers.append('Set-Cookie', `${cookieName}=${encodeURIComponent(chosen.key)}; Path=/; Max-Age=2592000; SameSite=Lax; Secure`)
    }

    return new Response(request.method === 'HEAD' ? null : htmlObj.body, { status: 200, headers })
  },
}
