<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<string>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
const drawings:Record<string,string> = {
  line:'M4 7h56M4 11h18M6 18h50M6 24h35',
  pill:'M4 4h16v7H4zM24 4h16v7H24zM44 4h16v7H44zM6 18h50M6 24h35',
  boxed:'M4 10h56v18H4zM4 4h16v6H4zM26 6h10m6 0h10',
  vertical:'M4 4h15v24H4zM25 6h33M25 13h23M25 20h28',
  dots:'M4 8a5 5 0 0 1 10 0v16a5 5 0 0 1-10 0zM8 9h2M11 16a2 2 0 1 1-4 0a2 2 0 1 1 4 0M8 23h2M21 5h38M21 11h24M21 20h38M21 26h29',
  cards:'M3 3h17v26H3zM24 3h16v26H24zM44 3h17v26H44zM6 11h11m10 0h10m10 0h11M6 17h8m13 0h8m12 0h8',
  round:'M15 9a5 5 0 1 1-10 0a5 5 0 1 1 10 0M37 9a5 5 0 1 1-10 0a5 5 0 1 1 10 0M59 9a5 5 0 1 1-10 0a5 5 0 1 1 10 0M3 20h14m8 0h14m8 0h14M6 25h8m14 0h8m14 0h8',
  split:'M3 4h25v24H3zM34 6h27M34 14h21M34 21h24',
  banner:'M3 4h58v24H3zM7 13h30M7 20h15M40 23l8-9 10 9',
  accordion:'M4 3h56v6H4zM4 13h56v6H4zM4 23h56v6H4zM53 6h4m-4 10h4m-4 10h4',
  service:'M4 4h26v24H4zM34 4h26v24H34zM4 16h26m4 0h26M9 21h12m18 0h12',
  inline:'M12 9a4 4 0 1 1-8 0a4 4 0 1 1 8 0M16 7h13M16 11h9M44 9a4 4 0 1 1-8 0a4 4 0 1 1 8 0M48 7h13M48 11h9M12 23a4 4 0 1 1-8 0a4 4 0 1 1 8 0M16 21h13M16 25h9M44 23a4 4 0 1 1-8 0a4 4 0 1 1 8 0M48 21h13M48 25h9',
  media:'M20 17H4V3h25v14h-3M7 14l6-6 5 5M26 17a3 3 0 1 1-6 0a3 3 0 1 1 6 0M4 23h20M4 28h13M51 17H35V3h25v14h-3M38 14l6-6 5 5M57 17a3 3 0 1 1-6 0a3 3 0 1 1 6 0M35 23h20M35 28h13',
  list:'M4 4h12v10H4zM4 18h12v10H4zM20 6h40M20 12h25M20 20h40M20 26h25',
  news:'M4 5h40m6 0h10M4 12h34m12 0h10M4 19h40m6 0h10M4 26h32m18 0h10',
  lead:'M4 4h26v24H4zM34 5h25M34 12h22M34 19h25M34 26h20',
  cover:'M3 4h27v24H3zM6 16l7-7 5 5 3-3 6 6M7 20h18M7 24h10M34 4h27v24H34zM37 16l4-4 4 4 7-7 6 6M38 20h18M38 24h10',
  magazine:'M3 3h28v26H3zM6 17l9-10 5 6 3-3 5 6M7 21h19M7 25h11M35 4h10v10H35zM49 6h12M49 12h8M35 18h10v10H35zM49 20h12M49 26h8',
  carousel:'M2 16l4-4m-4 4 4 4M10 4h19v24H10zM35 4h19v24H35zM62 16l-4-4m4 4-4 4',
  table:'M4 4h56v24H4zM4 12h56M4 20h56M22 4v24M42 4v24',
  steps:'M4 16h56M10 12v8m22-8v8m22-8v8M6 25h10m12 0h10m12 0h10',
  mosaic:'M3 3h27v26H3zM34 3h27v11H34zM34 18h12v11H34zM50 18h11v11H50z',
  masonry:'M3 3h17v10H3zM3 17h17v12H3zM24 3h16v17H24zM24 24h16v5H24zM44 3h17v9H44zM44 16h17v13H44z',
  alternating:'M3 3h25v10H3zM34 6h24M34 18h26v11H34zM3 22h24',
  quote:'M22 6h7v7l-5 4M35 6h7v7l-5 4M8 21h48M16 27h32',
  dark:'M4 4h26v24H4zM34 4h26v24H34zM5 6h24M5 8h24M5 10h24M35 6h24M35 8h24M35 10h24M10 19h14m16 0h14',
}
</script>

<template>
  <div class="lt-visual">
    <n-button v-for="(label,id) in field.options" :key="id" size="small" :type="(model===String(id)) ? 'primary' : 'default'" :secondary="!!(model===String(id))" :aria-pressed="model===String(id)" @click="model=String(id)">
      <svg viewBox="0 0 64 32" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path :d="drawings[id]"/></svg>
      {{label}}
    </n-button>
  </div>
</template>
