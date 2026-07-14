import { defineConfig } from 'vite'

export default defineConfig({
    base: '/assets/uploader/',
    build: {
        outDir: '../assets/uploader',
        emptyOutDir: true,
        rollupOptions: {
            input: 'src/main.js',
            output: {
                entryFileNames: 'upload.js',
                assetFileNames: 'upload.[ext]',
            },
        },
    },
    server: {
        // Dev mode: forward uploads to the PHP server
        proxy: {
            '/upload.php': 'http://localhost:8080',
        },
    },
})
