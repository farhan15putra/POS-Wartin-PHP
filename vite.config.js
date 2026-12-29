import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig(({ mode }) => {
  const backend = `http://127.0.0.1:${process.env.WARTIN_PROXY_PORT || (mode === 'wartin-demo' ? 3002 : 3001)}`
  return {
    plugins: [vue(), tailwindcss()],
    server: {
      proxy: { '/api': { target: backend }, '/receipt': { target: backend } },
    },
  }
})
