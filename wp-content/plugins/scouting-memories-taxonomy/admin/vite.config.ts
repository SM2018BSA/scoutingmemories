import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

// The three dashboard screens (Historian Review, Classification Rules, Processing Queue)
// are built into two files, assets/admin/app.js and assets/admin/app.css, which are committed.
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
    },
  },
  build: {
    outDir: path.resolve(__dirname, '../assets/admin'),
    emptyOutDir: true,
    target: 'es2022',
    cssCodeSplit: false,
    rollupOptions: {
      input: path.resolve(__dirname, 'src/main.ts'),
      output: {
        // One self-contained function: WordPress loads app.js as a plain script, so no name
        // of ours may land on window (a minified "wp" would replace WordPress's own).
        format: 'iife',
        entryFileNames: 'app.js',
        assetFileNames: (assetInfo) =>
          assetInfo.name && assetInfo.name.endsWith('.css') ? 'app.css' : 'assets/[name][extname]',
      },
    },
  },
});
