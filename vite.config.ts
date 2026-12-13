
import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
    plugins: [
        // اتصال Vite به ساختار Laravel
        laravel({
            input: [
                'resources/js/app.ts',
            ],
            refresh: true,
        }),

        // فعال‌سازی کامپایل فایل‌های Vue با پسوند .vue
        vue(),
    ],

    // تنظیمات توسعه و ساخت
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
})
