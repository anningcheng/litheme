/**
 * Litheme High-Throughput Beacon Analytics Worker (Cloudflare Analytics Engine)
 */

export interface Env {
  LT_ANALYTICS?: AnalyticsEngineDataset
}

export default {
  async fetch(request: Request, env: Env): Promise<Response> {
    if (request.method === 'OPTIONS') {
      return new Response(null, {
        status: 204,
        headers: {
          'Access-Control-Allow-Origin': '*',
          'Access-Control-Allow-Methods': 'POST, OPTIONS',
          'Access-Control-Allow-Headers': 'Content-Type',
        },
      })
    }
    if (request.method !== 'POST') {
      return new Response('Method Not Allowed', { status: 405 })
    }
    try {
      const body = (await request.json()) as {
        landingId?: number
        variantKey?: string
        locale?: string
        event?: string
        target?: string
        depth?: number
        utm?: { utm_source?: string }
      }
      if (env.LT_ANALYTICS && body.landingId) {
        env.LT_ANALYTICS.writeDataPoint({
          blobs: [
            String(body.landingId),
            String(body.variantKey || 'A'),
            String(body.locale || 'zh-CN'),
            String(body.event || 'pageview'),
            String(body.target || ''),
            String(body.utm?.utm_source || ''),
          ],
          doubles: [Number(body.depth || 0), 1],
          indexes: [String(body.landingId)],
        })
      }
    } catch {
      // Ignore malformed beacons silently
    }
    return new Response('{"ok":true}', {
      status: 202,
      headers: {
        'Content-Type': 'application/json',
        'Access-Control-Allow-Origin': '*',
      },
    })
  },
}
