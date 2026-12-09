import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '^/api-docs(?:/|\\?|$)': {
        target: process.env.MEALMIND_DOCS_PROXY_TARGET ?? 'http://127.0.0.1:8000',
      },
    },
  },
  preview: {
    proxy: {},
  },
  test: {
    environment: 'jsdom',
    setupFiles: './src/test/setup.ts',
  },
});
