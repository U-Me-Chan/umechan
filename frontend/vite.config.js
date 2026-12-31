import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  server: {
    port: 8080
  },
  // modern-only: без полифиллов и транспиляции под старые браузеры
  build: {
    target: 'esnext'
  }
})
