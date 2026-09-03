import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    // Uploaded files (gallery images, documents, ...) are stored on the
    // backend and served from its /uploads static route — the dev server
    // proxies them so <img src="/uploads/..."> works from the SPA origin.
    proxy: {
      '/uploads': { target: 'http://localhost:5000', changeOrigin: true },
    },
  },
  resolve: {
    // Mirrors the "@/*" path in tsconfig.json — tsc only uses that for
    // type-checking, Rollup needs its own alias or the production build
    // fails to resolve every "@/..." import.
    alias: { '@': path.resolve(__dirname, './src') },
  },
  build: {
    // Split heavy, rarely-changing vendor code into its own chunk so
    // browsers (especially on mobile) can cache it across deploys instead
    // of re-downloading it every time app code changes.
    rollupOptions: {
      output: {
        manualChunks: {
          // react-query MUST share a chunk with everything else: page chunks
          // import it from the vendor chunk (single module instance => the
          // QueryClientProvider context is shared app-wide). If it lands in
          // the entry chunk, code-split pages import the entry a second time
          // and get a second React Query instance ('No QueryClient set').
          vendor: ['react', 'react-dom', 'react-router-dom', '@tanstack/react-query', '@tanstack/query-core'],
          charts: ['recharts'],
        },
      },
    },
  },
});
