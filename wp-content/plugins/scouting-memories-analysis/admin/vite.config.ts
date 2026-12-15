import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

// One script and one style sheet, written next to the plugin's other dashboard files.
// The folder is NOT emptied: scan.js and analysis.css live there too.
export default defineConfig({
	plugins: [vue(), tailwindcss()],
	resolve: {
		alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
	},
	define: { 'process.env.NODE_ENV': JSON.stringify('production') },
	build: {
		outDir: '../assets/admin',
		emptyOutDir: false,
		target: 'es2022',
		cssCodeSplit: false,
		lib: {
			entry: fileURLToPath(new URL('./src/main.ts', import.meta.url)),
			formats: ['iife'],
			name: 'SmaLaboratory',
			fileName: () => 'laboratory.js',
		},
		rollupOptions: {
			output: { assetFileNames: 'laboratory[extname]' },
		},
	},
});
