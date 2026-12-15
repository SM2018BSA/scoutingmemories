import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

// "npm run look": the page with a made-up server, as plain files in dev/dist, to open
// dev/look.html in a browser. Not part of the plugin: dev/dist is never committed.
export default defineConfig({
	plugins: [vue(), tailwindcss()],
	resolve: {
		alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
	},
	define: { 'process.env.NODE_ENV': JSON.stringify('production') },
	build: {
		outDir: 'dev/dist',
		emptyOutDir: true,
		target: 'es2022',
		cssCodeSplit: false,
		lib: {
			entry: fileURLToPath(new URL('./dev/look.ts', import.meta.url)),
			formats: ['iife'],
			name: 'SmaLaboratoryLook',
			fileName: () => 'look.js',
		},
		rollupOptions: {
			output: { assetFileNames: 'look[extname]', inlineDynamicImports: true },
		},
	},
});
