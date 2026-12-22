/// <reference types="vitest/config" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { Agent } from 'node:https';

// Dans le conteneur, l'API est joignable via https://php (certificat auto-signé).
const apiTarget = process.env.API_PROXY_TARGET ?? 'https://localhost:8453';

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    strictPort: true,
    // Sous Docker Desktop (Windows/Mac), le montage du code ne remonte pas les changements de fichiers :
    // sans scrutation, Vite garde en mémoire d'anciennes versions des modules.
    watch: process.env.VITE_WATCH_POLLING ? { usePolling: true, interval: 500 } : undefined,
    proxy: {
      // Caddy ne sert que le nom « localhost » en TLS : on le présente (SNI) tout en joignant le service php.
      // L'en-tête Host reste celui du navigateur (localhost:5173) : l'API voit le vrai nom de l'hôte.
      '/api': {
        target: apiTarget,
        secure: false,
        agent: new Agent({ servername: 'localhost', rejectUnauthorized: false }),
      },
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
    include: ['src/**/*.test.{ts,tsx}'],
    setupFiles: ['./src/test-setup.ts'],
  },
});
