import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
export default defineConfig({plugins:[react(),tailwindcss()],publicDir:false,build:{outDir:'public/build',manifest:'manifest.json',rollupOptions:{input:'resources/js/app.tsx'}},server:{proxy:{'/api':'http://127.0.0.1:8000','/media':'http://127.0.0.1:8000'}}});
