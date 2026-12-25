<template>
  <div
    class="lang-switcher"
    :class="`lang-switcher--${variant}`"
    role="group"
    :aria-label="t('selectLanguage')"
  >
    <button
      v-for="lang in languages"
      :key="lang.code"
      type="button"
      class="lang-switcher__btn notranslate"
      :class="{ 'lang-switcher__btn--active': currentLang === lang.code }"
      :title="lang.label"
      :aria-label="lang.label"
      :aria-pressed="currentLang === lang.code"
      translate="no"
      @click="switchLang(lang.code)"
    >
      <span class="lang-switcher__flag" aria-hidden="true" v-html="lang.flag"></span>
      <span v-if="variant === 'pill'" class="lang-switcher__label">{{ lang.code === 'en' ? 'EN' : 'ខ្មែរ' }}</span>
      <span v-else class="lang-switcher__label">{{ lang.code === 'en' ? t('english') : t('khmer') }}</span>
    </button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { setLanguage } from '@/i18n'

defineProps({
  variant: {
    type: String,
    default: 'pill',
    validator: (value) => ['pill', 'wide', 'list'].includes(value),
  },
})

const { t, locale } = useI18n()
const currentLang = computed(() => locale.value)

// Inline SVG flags, drawn to stay readable at small sizes.
const stripes = [0, 2, 4, 6, 8, 10, 12]
  .map((n) => `<path d="M0 ${((n * 40) / 13).toFixed(2)}h60v3.08H0z"/>`)
  .join('')
const star = (x, y) =>
  `<path d="M${x} ${y - 2.3}l.68 1.55 1.68.16-1.27 1.12.37 1.65L${x} ${y + 1.3}l-1.46.88.37-1.65-1.27-1.12 1.68-.16z"/>`
const stars = [4, 9.5, 15]
  .map((y, row) => (row % 2 ? [7.5, 13, 18.5] : [4.7, 10.2, 15.7, 21.2]).map((x) => star(x, y + 1)).join(''))
  .join('')
const US_FLAG =
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 60 40"><path fill="#fff" d="M0 0h60v40H0z"/><g fill="#c8102e">${stripes}</g><path fill="#0a3161" d="M0 0h26v21.54H0z"/><g fill="#fff">${stars}</g></svg>`

// Cambodia: blue, red, blue bands with Angkor Wat in white.
const tower = (x, top, w) =>
  `<path d="M${x} ${top}c${w * 0.2} 1.6 ${w * 0.5} 3 ${w * 0.5} 5.6V25h${-w}v${top + 5.6 - 25}c0-2.6 ${w * 0.3}-4 ${w * 0.5}-5.6z"/>`
const KH_FLAG =
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 60 40"><path fill="#032ea1" d="M0 0h60v40H0z"/><path fill="#e00025" d="M0 10h60v20H0z"/><g fill="#fff">${tower(30, 10.4, 8.4)}${tower(20.5, 13, 7)}${tower(39.5, 13, 7)}${tower(13, 17, 4.4)}${tower(47, 17, 4.4)}<path d="M10 21h40v4H10zM8.5 25h43v1.6h-43zM7 26.6h46V29H7z"/></g><path fill="#e00025" d="M28.9 20.6h2.2V25h-2.2zM19.7 21.6h1.6V25h-1.6zM38.7 21.6h1.6V25h-1.6z"/></svg>`

const languages = [
  { code: 'en', label: 'English', flag: US_FLAG },
  { code: 'kh', label: 'ភាសាខ្មែរ', flag: KH_FLAG },
]

const switchLang = (code) => {
  if (code !== currentLang.value) {
    setLanguage(code)
  }
}
</script>

<style scoped>
/* Labels always follow the button colour, even inside pages with generic span styles. */
.lang-switcher__btn .lang-switcher__label {
  color: inherit;
}

.lang-switcher {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 2px;
}

.lang-switcher__btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 0 10px;
  border: 0;
  border-radius: 4px;
  background: transparent;
  cursor: pointer;
  font-family: inherit;
  font-size: 0.88rem;
  font-weight: 600;
  line-height: 1.4;
  white-space: nowrap;
  color: #636874;
  transition: background-color 0.2s ease, color 0.2s ease;
}

.lang-switcher__btn:hover {
  color: #14161b;
}

.lang-switcher__btn:focus-visible {
  outline: 2px solid #1639b8;
  outline-offset: 1px;
}

.lang-switcher__btn--active {
  background: #eef1fc;
  color: #0f2a8f;
}

.lang-switcher__flag {
  display: inline-flex;
  flex: none;
  width: 27px;
  height: 18px;
  overflow: hidden;
  border-radius: 2px;
  box-shadow: 0 0 0 1px rgba(20, 22, 27, 0.18);
}

.lang-switcher__flag :deep(svg) {
  display: block;
  width: 100%;
  height: 100%;
}

/* Phones: the flags alone are clear, and there is little room. */
@media (max-width: 640px) {
  .lang-switcher--pill .lang-switcher__btn {
    padding: 0 7px;
  }

  .lang-switcher--pill .lang-switcher__label {
    display: none;
  }
}

/* ── Wide variant (settings pages) ─────────────── */
.lang-switcher--wide {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  width: 100%;
  padding: 0;
  border: none;
  background: transparent;
}

.lang-switcher--wide .lang-switcher__btn {
  justify-content: center;
  padding: 9px 12px;
  border-radius: 10px;
  border: 1px solid #d9dbe0;
  background: #ffffff;
  font-size: 0.9rem;
  color: #4c505b;
}

.lang-switcher--wide .lang-switcher__btn:hover {
  background: #eef1fc;
  color: #0f2a8f;
}

.lang-switcher--wide .lang-switcher__btn--active {
  background: #1639b8;
  border-color: #0f2a8f;
  color: #ffffff;
  box-shadow: none;
}

.lang-switcher--wide .lang-switcher__flag {
  box-shadow: 0 0 0 1px rgba(20, 22, 27, 0.14);
}

:root[data-theme='dark'] .lang-switcher--wide .lang-switcher__btn,
.dark-theme .lang-switcher--wide .lang-switcher__btn {
  background: #23262d;
  border-color: #3c4049;
  color: #c3c6cd;
}

:root[data-theme='dark'] .lang-switcher--wide .lang-switcher__btn--active,
.dark-theme .lang-switcher--wide .lang-switcher__btn--active {
  background: #0f2a8f;
  border-color: #1639b8;
  color: #ffffff;
}

/* ── List variant (dark footer) ────────────────── */
.lang-switcher--list {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 4px;
  width: 100%;
  padding: 0;
  border: none;
  background: transparent;
}

.lang-switcher--list .lang-switcher__btn {
  justify-content: flex-start;
  padding: 4px 8px;
  border-radius: 6px;
  background: transparent;
  font-size: 0.95rem;
  color: #c6c9d1;
}

.lang-switcher--list .lang-switcher__btn:hover {
  color: #ffffff;
}

.lang-switcher--list .lang-switcher__btn--active {
  color: #ffd02e;
  background: transparent;
  box-shadow: none;
}
</style>
