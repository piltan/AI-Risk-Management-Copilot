
<script setup lang="ts">
import { useI18n } from '../i18n'

const { locale, setLocale } = useI18n()

function changeLanguage(language: 'fa' | 'en') {
    setLocale(language)
}
</script>

<template>
    <div
        class="language-switcher"
        role="group"
        aria-label="Language selection"
    >
        <button
            type="button"
            :class="{ active: locale === 'fa' }"
            :aria-pressed="locale === 'fa'"
            @click="changeLanguage('fa')"
        >
            فارسی
        </button>

        <button
            type="button"
            :class="{ active: locale === 'en' }"
            :aria-pressed="locale === 'en'"
            @click="changeLanguage('en')"
        >
            English
        </button>
    </div>
</template>

<style scoped>
.language-switcher {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #f8fafc;
}

.language-switcher button {
    padding: 7px 12px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #64748b;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}

.language-switcher button.active {
    background: #ffffff;
    color: #2563eb;
    box-shadow: 0 1px 3px rgb(0 0 0 / 10%);
}

.language-switcher button:focus-visible {
    outline: 2px solid #2563eb;
    outline-offset: 2px;
}
</style>
