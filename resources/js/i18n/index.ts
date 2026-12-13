
import { ref, computed } from 'vue'
import {
    translations,
    type AppLocale,
} from './translations'

// زبان پیش‌فرض سامانه
const DEFAULT_LOCALE: AppLocale = 'fa'

// کلید ذخیره‌سازی زبان در مرورگر
const STORAGE_KEY = 'aprm_locale'

// بازیابی زبان ذخیره‌شده
function getInitialLocale(): AppLocale {
    const savedLocale = localStorage.getItem(STORAGE_KEY)

    if (savedLocale === 'fa' || savedLocale === 'en') {
        return savedLocale
    }

    return DEFAULT_LOCALE
}

// وضعیت زبان فعلی
const locale = ref<AppLocale>(getInitialLocale())

// جهت نمایش متناسب با زبان
const direction = computed(() =>
    locale.value === 'fa' ? 'rtl' : 'ltr'
)

// فرهنگ ترجمه فعال
const messages = computed(() =>
    translations[locale.value]
)

// تغییر زبان
function setLocale(newLocale: AppLocale): void {
    if (newLocale !== 'fa' && newLocale !== 'en') {
        return
    }

    locale.value = newLocale

    localStorage.setItem(STORAGE_KEY, newLocale)

    document.documentElement.lang = newLocale
    document.documentElement.dir =
        newLocale === 'fa' ? 'rtl' : 'ltr'
}

// دریافت ترجمه با مسیر نقطه‌ای
function t(path: string): string {
    const keys = path.split('.')

    let value: unknown = messages.value

    for (const key of keys) {
        if (
            typeof value !== 'object' ||
            value === null ||
            !(key in value)
        ) {
            return path
        }

        value = (value as Record<string, unknown>)[key]
    }

    return typeof value === 'string' ? value : path
}

// اعمال زبان اولیه
setLocale(locale.value)

// خروجی موتور زبان
export function useI18n() {
    return {
        locale,
        direction,
        messages,
        setLocale,
        t,
    }
}
