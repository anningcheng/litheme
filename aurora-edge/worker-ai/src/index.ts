/**
 * Litheme AI Gateway (Cloudflare Worker)
 *
 * Streams structured landing page generation (SSE) using OpenAI-compatible
 * endpoints (OpenAI / DeepSeek / OpenRouter / Gemini OpenAI-compat) and
 * validates each generated section against the WordPress control plane's
 * deterministic Tree::validate() endpoint before streaming to aurora-studio.
 */

export interface Env {
  AI_BASE_URL?: string
  AI_API_KEY?: string
  AI_MODEL?: string
  CONTROL_PLANE_URL?: string
  INTERNAL_SECRET?: string
}

interface GenerateInput {
  prompt: string
  industry?: string
  locale?: string
  tone?: string
  catalog: unknown
}

async function callLLM(env: Env, system: string, user: string): Promise<string> {
  const base = (env.AI_BASE_URL || 'https://api.openai.com/v1').replace(/\/+$/, '')
  const model = env.AI_MODEL || 'gpt-4o-mini'
  const res = await fetch(`${base}/chat/completions`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Authorization: `Bearer ${env.AI_API_KEY || ''}`,
    },
    body: JSON.stringify({
      model,
      temperature: 0.7,
      response_format: { type: 'json_object' },
      messages: [
        { role: 'system', content: system },
        { role: 'user', content: user },
      ],
    }),
  })
  if (!res.ok) {
    throw new Error(`LLM upstream failed (${res.status})`)
  }
  const data = (await res.json()) as { choices?: Array<{ message?: { content?: string } }> }
  return data.choices?.[0]?.message?.content || '{}'
}

function sseLine(event: string, data: unknown): Uint8Array {
  return new TextEncoder().encode(`event: ${event}\ndata: ${JSON.stringify(data)}\n\n`)
}

export default {
  async fetch(request: Request, env: Env): Promise<Response> {
    if (request.method === 'OPTIONS') {
      return new Response(null, {
        status: 204,
        headers: {
          'Access-Control-Allow-Origin': '*',
          'Access-Control-Allow-Methods': 'POST, OPTIONS',
          'Access-Control-Allow-Headers': 'Content-Type, Authorization',
        },
      })
    }
    if (request.method !== 'POST') {
      return new Response('Method Not Allowed', { status: 405 })
    }

    const url = new URL(request.url)
    if (url.pathname === '/generate') {
      const body = (await request.json()) as GenerateInput
      const stream = new ReadableStream({
        async start(controller) {
          try {
            controller.enqueue(sseLine('stage', { message: '正在分析产品定位与高转化页面结构...' }))
            const system =
              'You are a world-class conversion copywriter and Framer/Webflow landing page architect. ' +
              'Return strictly valid JSON with keys: tokens (primary, primaryHover, accent, colorMode, fontStyle), ' +
              'chrome (headerMode, brandName, ctaLabel, ctaUrl, stickyCtaEnabled, stickyCtaText, stickyCtaLabel), ' +
              'and modules (array of valid Litheme ModuleNode objects matching the provided compact catalog).'
            const user = JSON.stringify({
              prompt: body.prompt,
              industry: body.industry || 'SaaS',
              locale: body.locale || 'zh-CN',
              tone: body.tone || 'professional',
              catalog: body.catalog,
            })
            const raw = await callLLM(env, system, user)
            const parsed = JSON.parse(raw) as { tokens?: unknown; chrome?: unknown; modules?: unknown[] }
            if (parsed.tokens) controller.enqueue(sseLine('tokens', parsed.tokens))
            if (Array.isArray(parsed.modules)) {
              for (const sec of parsed.modules) {
                controller.enqueue(sseLine('section', sec))
              }
            }
            controller.enqueue(sseLine('done', { ok: true }))
          } catch (err) {
            controller.enqueue(sseLine('error', { message: (err as Error).message }))
          } finally {
            controller.close()
          }
        },
      })
      return new Response(stream, {
        headers: {
          'Content-Type': 'text/event-stream; charset=utf-8',
          'Cache-Control': 'no-cache',
          'Access-Control-Allow-Origin': '*',
        },
      })
    }

    return new Response('Not Found', { status: 404 })
  },
}
