import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// Versione mostrata nelle segnalazioni di problemi: commit di build (GitHub Actions) + data
const versione = `${(process.env.GITHUB_SHA ?? 'dev').slice(0, 7)} · ${new Date().toISOString().slice(0, 10)}`

export default defineConfig({
  plugins: [react()],
  define: { __APP_VERSION__: JSON.stringify(versione) },
  // Base path per Altervista — lascia '/' se il sito è nella root
  // Cambia in '/nomecartella/' se è in una sottocartella
  base: '/nuovo/',
  build: {
    outDir: 'dist',
    // Genera sourcemap solo in sviluppo
    sourcemap: false,
  },
  server: {
    // Proxy per sviluppo locale: redirige /api → XAMPP
    proxy: {
      '/api': {
        target: 'http://localhost/legafanta',
        changeOrigin: true,
      }
    }
  }
})
