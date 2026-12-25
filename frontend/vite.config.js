import { fileURLToPath, URL } from 'node:url'

import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

// Let the browser open the connection to the API while the page is still loading.
const preconnectApi = () => ({
  name: 'preconnect-api',
  transformIndexHtml(_, { server }) {
    const url = loadEnv(server ? 'development' : 'production', process.cwd()).VITE_API_BASE_URL
    if (!url?.startsWith('http')) return
    return [{ tag: 'link', attrs: { rel: 'preconnect', href: new URL(url).origin, crossorigin: true }, injectTo: 'head-prepend' }]
  },
})

// https://vite.dev/config/
export default defineConfig({
  server: {
    host: '0.0.0.0',
    port: 4173,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
        secure: false,
      },
      '/storage': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
        secure: false,
      },
    },
  },
  build: {
    sourcemap: false,
    cssCodeSplit: true,
    rollupOptions: {
      output: {
        manualChunks(id) {
          if (!id.includes('node_modules')) return
          if (id.includes('vue-router')) return 'vendor-router'
          if (id.includes('pinia')) return 'vendor-pinia'
          if (id.includes('vue-i18n')) return 'vendor-i18n'
          if (id.includes('axios')) return 'vendor-axios'
          if (id.includes('@fortawesome')) return 'vendor-icons'
          if (id.includes('vue')) return 'vendor-vue'
          return 'vendor'
        },
      },
    },
  },
  plugins: [
    vue(),
    preconnectApi(),
    tailwindcss(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url))
    },
  },
})

