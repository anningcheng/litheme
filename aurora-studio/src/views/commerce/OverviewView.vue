<script setup lang="ts">
/** 商城运营概览：累计成交、运营指标、落地页资金与最近订单。 */
import { computed, onMounted, ref } from 'vue'
import { NAlert, NButton, NSpin, useMessage } from 'naive-ui'
import { commerceAction, commerceData, formatDateTime, formatMoney } from '@/services/commerceAdmin'
import { commercePageHref, fulfillmentLabels, orderStatusLabels, orderStatusTones } from './commerceUi'
import StatCard from './StatCard.vue'

const message = useMessage()
const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const seeding = ref(false)

const stats = computed(() => data.value?.stats || {})
const landing = computed(() => data.value?.landing_finances || null)
const recentOrders = computed(() => data.value?.recent_orders || [])

function tone(status: string): string {
  return `ltc-badge ltc-badge--${orderStatusTones[status] || 'neutral'}`
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    const debtPage = new URLSearchParams(window.location.search).get('debt_page') || ''
    data.value = await commerceData('overview', { debt_page: debtPage })
  } catch (e: any) {
    error.value = e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}

async function seedDemo(): Promise<void> {
  if (!window.confirm('示例数据只会补齐空表，不会覆盖已有商品、方案、用户组或代金券。确认继续？')) return
  seeding.value = true
  try {
    const result = await commerceAction('seed_demo')
    message.success(result.message)
    await load()
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    seeding.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <n-alert v-if="error" type="error" :title="error" style="margin-bottom: 12px" />
    <n-spin :show="loading">
      <template v-if="data">
        <section class="ltc-card" style="padding: 20px 24px">
          <div style="display: flex; justify-content: space-between; align-items: flex-end; gap: 24px">
            <div>
              <div class="ltc-muted ltc-small">累计成交额</div>
              <div style="font-size: 30px; font-weight: 750; color: #0f172a">{{ formatMoney(stats.revenue) }}</div>
              <div class="ltc-muted ltc-small" style="margin-top: 4px">
                今日成交 <strong>{{ formatMoney(stats.today_revenue) }}</strong>（{{ stats.today_orders || 0 }} 笔） · 已支付订单
                <strong>{{ stats.paid || 0 }}</strong> / 全部 {{ stats.all || 0 }} 笔
              </div>
            </div>
            <div class="ltc-actions">
              <n-button quaternary tag="a" :href="commercePageHref('lt-commerce-orders')">查看订单</n-button>
              <n-button type="primary" tag="a" :href="commercePageHref('lt-commerce-products', { view: 'new' })">新增商品</n-button>
            </div>
          </div>
        </section>

        <div class="ltc-stat-grid">
          <a class="ltc-stat" :href="commercePageHref('lt-commerce-orders', { status: 'pending' })">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">待支付订单</span>
              <strong class="ltc-stat__value">{{ stats.pending || 0 }}</strong>
              <span class="ltc-stat__sub">已取消 {{ stats.cancelled || 0 }} 笔 · 已退款 {{ stats.refunded || 0 }} 笔</span>
            </div>
          </a>
          <a class="ltc-stat" :href="commercePageHref('lt-commerce-vouchers', { status: 'available' })">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">可用代金券</span>
              <strong class="ltc-stat__value">{{ stats.vouchers_available_count || 0 }}<small> 张</small></strong>
              <span class="ltc-stat__sub">可用面额合计 {{ formatMoney(stats.vouchers_available_amount) }}</span>
            </div>
          </a>
          <a class="ltc-stat" :href="commercePageHref('lt-commerce-affiliates', { wd_status: 'pending' })">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">待处理提现</span>
              <strong class="ltc-stat__value">{{ stats.withdraw_pending_count || 0 }}<small> 笔</small></strong>
              <span class="ltc-stat__sub">待打款金额 {{ formatMoney(stats.withdraw_pending_amount) }}</span>
            </div>
          </a>
          <a class="ltc-stat" :href="commercePageHref('lt-commerce-products')">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">在售商品 / 全部商品</span>
              <strong class="ltc-stat__value">{{ stats.products_active || 0 }}<small> / {{ stats.products_total || 0 }}</small></strong>
              <span class="ltc-stat__sub">会员方案 {{ stats.plans_active || 0 }} 个在售 / 共 {{ stats.plans_total || 0 }} 个</span>
            </div>
          </a>
        </div>

        <section v-if="landing" class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>落地页资金总览</h2>
              <p>汇总平台落地页收款成交、服务费、冷静期待结算池与待补缴冲正台账。</p>
            </div>
            <a :href="commercePageHref('lt-commerce-affiliates')">提现管理 →</a>
          </div>
          <div class="ltc-stat-grid">
            <StatCard label="累计落地页成交额" :value="formatMoney(landing.gross)" :sub="`平台服务费收入 ${formatMoney(landing.fee)}`" />
            <StatCard label="冷静期待结算池" :value="formatMoney(landing.pending)" sub="到期自动转入创作者钱包" />
            <StatCard label="创作者已提现 / 待审" :value="formatMoney(landing.paid)" :sub="`待人工审 ${formatMoney(landing.review)} · 自动打款中 ${formatMoney(landing.processing)}`" />
            <StatCard label="待补缴退款冲正" :value="formatMoney(landing.debt)" :sub="`未结清 ${landing.unresolved || 0} 笔（期间暂停提现）`" />
          </div>
          <div v-if="landing.items?.length" class="ltc-table-wrap">
            <table class="ltc-table">
              <thead><tr><th>待补缴退款订单</th><th>创作者</th><th>待扣回金额</th><th>操作</th></tr></thead>
              <tbody>
                <tr v-for="item in landing.items" :key="item.order_no">
                  <td><a :href="commercePageHref('lt-commerce-orders', { order_no: item.order_no })">{{ item.order_no }}</a></td>
                  <td>用户 #{{ item.creator_user_id }}</td>
                  <td class="ltc-num">{{ formatMoney(item.net_amount) }}</td>
                  <td><a :href="commercePageHref('lt-commerce-orders', { order_no: item.order_no }) + '#lt-order-refund'">查看并重试冲正</a></td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <div class="ltc-grid-2">
          <section class="ltc-card">
            <div class="ltc-card__head">
              <div><h2>最近订单</h2><p>最新 6 笔订单及履约状态</p></div>
              <a :href="commercePageHref('lt-commerce-orders')">全部订单 →</a>
            </div>
            <div v-if="data.orders_error" class="ltc-alert ltc-alert--error">{{ data.orders_error }}</div>
            <div v-else-if="!recentOrders.length" class="ltc-empty"><strong>还没有订单</strong><span>顾客在前台商城下单后，订单会显示在这里。</span></div>
            <div v-else class="ltc-table-wrap">
              <table class="ltc-table">
                <thead><tr><th>订单 / 买家</th><th>商品</th><th>金额</th><th>状态</th><th>下单时间</th></tr></thead>
                <tbody>
                  <tr v-for="order in recentOrders" :key="order.order_no">
                    <td>
                      <a :href="commercePageHref('lt-commerce-orders', { order_no: order.order_no })">{{ order.order_no }}</a>
                      <div class="ltc-muted ltc-small">{{ order.buyer_email || '—' }}</div>
                    </td>
                    <td>
                      <div class="ltc-strong">{{ order.title || '—' }}</div>
                      <div class="ltc-muted ltc-small">{{ order.item_type }} × {{ order.quantity || 1 }}</div>
                    </td>
                    <td class="ltc-num">{{ formatMoney(order.payable_amount) }}</td>
                    <td>
                      <span :class="tone(order.status)">{{ orderStatusLabels[order.status] || order.status }}</span>
                      <div v-if="order.status === 'paid'" class="ltc-muted ltc-small">{{ fulfillmentLabels[order.fulfillment] || order.fulfillment }}</div>
                    </td>
                    <td class="ltc-nowrap">{{ formatDateTime(order.created_at) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <section class="ltc-card">
            <div class="ltc-card__head"><div><h2>快捷入口</h2><p>直接进入常用运营操作</p></div></div>
            <div class="ltc-actions" style="gap: 8px">
              <n-button tag="a" :href="commercePageHref('lt-commerce-orders')">订单管理</n-button>
              <n-button tag="a" :href="commercePageHref('lt-commerce-products')">商品与卡密</n-button>
              <n-button tag="a" :href="commercePageHref('lt-commerce-plans')">会员方案</n-button>
              <n-button tag="a" :href="commercePageHref('lt-commerce-vouchers')">代金券</n-button>
              <n-button tag="a" :href="commercePageHref('lt-commerce-affiliates')">推广与提现</n-button>
              <n-button tag="a" :href="commercePageHref('lt-commerce-groups')">用户分组</n-button>
            </div>
            <div class="ltc-sep"></div>
            <div class="ltc-card__head" style="margin-bottom: 6px">
              <div><h2>配置与示例数据</h2><p>支付、短信、推广比例等请前往主题设置</p></div>
            </div>
            <p class="ltc-muted" style="font-size: 12px">
              「主题设置 → 商城与社交」集中管理订单过期时间、支付渠道、会员与积分、推广佣金及提现门槛。
            </p>
            <div class="ltc-actions" style="margin-top: 10px">
              <n-button tag="a" :href="'/wp-admin/admin.php?page=lt-settings'">前往主题设置</n-button>
              <n-button :loading="seeding" @click="seedDemo">补齐示例数据</n-button>
            </div>
          </section>
        </div>
      </template>
      <div v-else-if="!loading && !error" class="ltc-empty">加载中…</div>
    </n-spin>
  </div>
</template>
