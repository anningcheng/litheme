<script setup lang="ts">
/**
 * 商城运营后台根组件（Vue 3 + Naive UI）。
 * 由 window.LithemeStudio.screen === 'commerce' 激活，commerceView 指定当前页面。
 */
import { computed, defineAsyncComponent } from 'vue'
import '@/styles/commerce/index.css'

const OverviewView = defineAsyncComponent(() => import('./OverviewView.vue'))
const OrdersView = defineAsyncComponent(() => import('./OrdersView.vue'))
const ProductsView = defineAsyncComponent(() => import('./ProductsView.vue'))
const PlansView = defineAsyncComponent(() => import('./PlansView.vue'))
const VouchersView = defineAsyncComponent(() => import('./VouchersView.vue'))
const AffiliatesView = defineAsyncComponent(() => import('./AffiliatesView.vue'))
const GroupsView = defineAsyncComponent(() => import('./GroupsView.vue'))

const screens: Record<string, { title: string; subtitle: string; slug: string }> = {
  overview: { title: '商城运营概览', subtitle: '一目了然掌握订单、商品与资金动态。', slug: 'lt-commerce' },
  orders: { title: '订单管理', subtitle: '查询订单、查看详情与处理售后。', slug: 'lt-commerce-orders' },
  products: { title: '商品与卡密', subtitle: '商城商品已迁移为 WordPress 自定义文章类型，可在此管理卡密库存。', slug: 'lt-commerce-products' },
  plans: { title: '会员方案', subtitle: '配置会员等级、价格与权益。', slug: 'lt-commerce-plans' },
  vouchers: { title: '代金券', subtitle: '批量生成、查询与禁用代金券。', slug: 'lt-commerce-vouchers' },
  affiliates: { title: '推广与提现', subtitle: '查看推广佣金与提现申请审核。', slug: 'lt-commerce-affiliates' },
  groups: { title: '用户分组', subtitle: '管理用户分组、折扣与默认分组。', slug: 'lt-commerce-groups' },
}

const navOrder = ['overview', 'orders', 'products', 'plans', 'vouchers', 'affiliates', 'groups']

const current = computed(() => (window.LithemeStudio?.commerceView || 'overview') as string)
const meta = computed(() => screens[current.value] || screens.overview)
const viewComponent = computed(() => {
  switch (current.value) {
    case 'orders': return OrdersView
    case 'products': return ProductsView
    case 'plans': return PlansView
    case 'vouchers': return VouchersView
    case 'affiliates': return AffiliatesView
    case 'groups': return GroupsView
    default: return OverviewView
  }
})

function hrefFor(slug: string): string {
  const url = new URL(window.location.href)
  url.search = ''
  url.searchParams.set('page', slug)
  return url.href
}

const productAdminUrl = computed(() => window.LithemeStudio?.productAdminUrl || '')
const productNewUrl = computed(() => window.LithemeStudio?.productNewUrl || '')
</script>

<template>
  <div class="ltc-app">
    <header class="ltc-hero">
      <div class="ltc-hero__main">
        <p class="ltc-eyebrow">LITHEME COMMERCE</p>
        <h1>{{ meta.title }}</h1>
        <p class="ltc-hero__sub">{{ meta.subtitle }}</p>
      </div>
      <div class="ltc-hero__links" v-if="current === 'products'">
        <a class="ltc-linkbtn" :href="productAdminUrl">WordPress 商品管理</a>
        <a class="ltc-linkbtn ltc-linkbtn--primary" :href="productNewUrl">新增商城商品</a>
      </div>
    </header>

    <nav class="ltc-nav" aria-label="商城运营导航">
      <a
        v-for="key in navOrder"
        :key="key"
        class="ltc-nav__item"
        :class="{ 'is-active': key === current }"
        :href="hrefFor(screens[key].slug)"
      >{{ screens[key].title }}</a>
    </nav>

    <main class="ltc-main">
      <component :is="viewComponent" />
    </main>
  </div>
</template>
