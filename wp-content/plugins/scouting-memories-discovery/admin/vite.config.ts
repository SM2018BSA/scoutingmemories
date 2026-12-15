import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

// The Collection Tree screen is built into two files, assets/admin/tree.js and
// assets/admin/tree.css, which are kept with the plugin: a server needs no build step.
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
        // One self-contained function: WordPress loads tree.js as a plain script, so no
        // name of ours may land on window (a minified "wp" would replace WordPress's own).
        format: 'iife',
        entryFileNames: 'tree.js',
        assetFileNames: (assetInfo) =>
          assetInfo.name && assetInfo.name.endsWith('.css') ? 'tree.css' : 'assets/[name][extname]',
      },
    },
  },
});
