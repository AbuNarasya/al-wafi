import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// FE Relax berdiri sendiri di port 3000 (`npm run dev`). /api diteruskan ke backend Laravel
// di port 8000 (sesuaikan lewat VITE_API_PROXY bila server backend di port lain).
export default defineConfig({
    plugins: [react()],
    base: './',
    server: {
        port: 3000,
        strictPort: true,
        host: '127.0.0.1',
        proxy: {
            '/api': {
                target: process.env.VITE_API_PROXY || 'http://localhost:8000',
                changeOrigin: true,
            },
        },
    },
    build: { outDir: 'dist', emptyOutDir: true },
});
