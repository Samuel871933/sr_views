import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Single JS + CSS file in ../views/dist, loaded by the module's admin template (no Node needed on the shop server).
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../views/dist',
    emptyOutDir: true,
    cssCodeSplit: false,
    rollupOptions: {
      input: 'src/main.jsx',
      output: { entryFileNames: 'app.js', assetFileNames: 'app.[ext]', inlineDynamicImports: true },
    },
  },
});
