/** 商城运营后台共用的小工具与文案。 */

export function commercePageHref(page: string, params: Record<string, string | number | undefined> = {}): string {
  const url = new URL(window.location.href)
  url.search = ''
  url.searchParams.set('page', page)
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') url.searchParams.set(key, String(value))
  }
  return url.href
}

export const orderStatusLabels: Record<string, string> = {
  pending: '待支付',
  paid: '已支付',
  cancelled: '已取消',
  refunded: '已退款',
}

export const orderStatusTones: Record<string, string> = {
  pending: 'warning',
  paid: 'success',
  cancelled: 'neutral',
  refunded: 'info',
}

export const fulfillmentLabels: Record<string, string> = {
  none: '未履约',
  pending: '待履约',
  done: '已履约',
  failed: '履约失败',
}

export const fulfillmentTones: Record<string, string> = {
  none: 'neutral',
  pending: 'warning',
  done: 'success',
  failed: 'danger',
}

export const deliveryLabels: Record<string, string> = {
  cards: '卡密交付',
  content: '内容交付',
  ai_credits: 'AI 点数加油包',
  page_bonus: '落地页扩容包',
}

export const itemTypeLabels: Record<string, string> = {
  card: '卡密商品',
  workspace_pack: '工作空间权益包',
  membership: '会员方案',
  landing: '落地页商品',
  read: '全文阅读',
  copy: '复制权限',
  download: '付费下载',
  block: '付费区块',
}

export function labelOf(map: Record<string, string>, key: string): string {
  return map[key] || key || '—'
}
