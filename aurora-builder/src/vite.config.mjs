import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'node:path'

// Account CSS also styles the server-rendered forms while the Vue chunk is loading.
const entries = {
  main: 'main.ts',
  'landing-runtime': 'ts/landing-runtime.ts',
  account: 'scss/account.scss',
  preview: 'ts/preview.ts',
  'menu-meta': 'ts/menu-meta.ts',
}

export default defineConfig({
  base: './',
  plugins: [vue()],
  build: {
    outDir: resolve(import.meta.dirname, '../assets'),
    emptyOutDir: false,
    manifest: 'theme-manifest.json',
    rolldownOptions: {
      input: entries,
      output: {
        entryFileNames: 'js/[name].js',
        chunkFileNames: 'js/chunks/[name]-[hash].js',
        codeSplitting: {
          groups: [
            { name: 'vue', test: /node_modules[\/](vue|@vue)[\/]/, priority: 20 },
            {
              name: 'naive',
              test: /node_modules[\/](naive-ui|vueuc|vooks|seemly|css-render|@css-render)[\/]/,
              priority: 10,
            },
          ],
        },
        assetFileNames(asset) {
          const name = asset.names[0] || ''
          if (!name.endsWith('.css')) return 'media/[name]-[hash][extname]'
          return Object.hasOwn(entries, name.slice(0, -4))
            ? 'css/[name][extname]'
            : 'css/chunks/[name]-[hash][extname]'
        },
      },
    },
  },
})
