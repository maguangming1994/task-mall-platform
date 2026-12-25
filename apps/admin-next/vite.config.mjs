import { resolve } from 'node:path'

const legacy = resolve(import.meta.dirname, '../admin-web')
export default ({ command }) => ({
  base: '/admin-next/',
  build: {
    rolldownOptions: {
      input: {
        app: resolve(import.meta.dirname, 'index.html'),
        // 设计稿原型仅本地 dev 可见，避免随生产构建暴露到 /admin-next/design/。
        ...(command === 'serve' ? { design: resolve(import.meta.dirname, 'design/index.html') } : {})
      }
    }
  },
  publicDir: resolve(legacy, 'public'),
  cacheDir: '.vite',
  optimizeDeps: { include: ['dayjs'] },
  resolve: {
    alias: Object.fromEntries(['react-dom', 'react', 'antd', '@ant-design/icons', 'dayjs', 'pinyin-pro'].map(name =>
      [name, resolve(legacy, 'node_modules', name)]))
  },
  server: {
    host: '127.0.0.1', port: 5176, strictPort: true,
    fs: { allow: [resolve(import.meta.dirname, '../..')] },
    proxy: { '/api': 'http://127.0.0.1:8000', '/content': 'http://127.0.0.1:8000' }
  }
})
