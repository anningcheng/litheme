import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'node:path'

const studioDir = import.meta.dirname

/**
 * Builds the Litheme Studio Vue workbench directly into the clean
 * WordPress theme at ../aurora-builder/assets/build/ with separated js/ and css/.
 */
export default defineConfig({
  base: './',
  plugins: [vue()],
  resolve: {
    alias: {
      '@': resolve(studioDir, 'src'),
    },
  },
  build: {
    outDir: resolve(studioDir, '../aurora-builder/assets/build'),
    emptyOutDir: true,
    manifest: true,
    chunkSizeWarningLimit: 600,
    rolldownOptions: {
      // The public carousel loader imports attach() by URL outside the Vite graph.
      preserveEntrySignatures: 'strict',
      input: { main:resolve(studioDir,'src/main.ts'), slider:resolve(studioDir,'src/slider.ts') },
      output: {
        entryFileNames: 'js/[name]-[hash].js',
        chunkFileNames: 'js/[name]-[hash].js',
        assetFileNames(assetInfo) {
          const name = assetInfo.names?.[0] || assetInfo.name || ''
          if (name.endsWith('.css')) return 'css/[name]-[hash][extname]'
          return 'media/[name]-[hash][extname]'
        },
        codeSplitting: {
          groups: [
            {
              name: 'studio-panels',
              test: /node_modules[\\/]naive-ui[\\/]es[\\/](drawer|tabs|collapse|divider|tooltip|radio)[\\/]/,
              priority: 30,
            },
            {
              name: 'file-picker',
              test: /node_modules[\\/]naive-ui[\\/]es[\\/]upload[\\/]/,
              priority: 30,
            },
            {
              name: 'naive-ui',
              test: /node_modules[\\/](naive-ui|vueuc|vooks|seemly|css-render|@css-render)/,
              priority: 20,
            },
            {
              name: 'vue-core',
              test: /node_modules[\\/](vue|pinia|@vue)[\\/]/,
              priority: 15,
            },
          ],
        },
      },
    },
  },
})
