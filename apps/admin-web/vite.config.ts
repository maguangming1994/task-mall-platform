import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// https://vite.dev/config/
export default defineConfig({
  base: process.env.VITE_BASE_PATH || '/',
  plugins: [react()],
  build: {
    rolldownOptions: {
      output: {
        advancedChunks: {
          // 图标单独成块：antd 组件内部也引用图标，若按组件手工分块，
          // 首屏用到的图标会被并入 table/upload/date-picker 等重组件块，
          // 导致这些组件在首屏就被整块加载。
          groups: [
            { name: 'vendor-icons', test: /node_modules[\\/]@ant-design[\\/]icons[\\/]/, priority: 200 },
            { name: 'vendor-react', test: /node_modules[\\/](react|react-dom|scheduler)[\\/]/, priority: 190 },
          ],
        },
      },
    },
  },
  server: {
    host: '0.0.0.0',
    port: 5174,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
      '/content': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
})
