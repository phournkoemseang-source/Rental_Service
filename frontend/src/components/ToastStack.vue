<script setup>
import { computed } from 'vue'
import { useToast, useToastState } from '../composables/useToast.js'

const toastState = useToastState()
const { removeToast } = useToast()

const items = computed(() => toastState.items)

const iconByType = (type) => {
  if (type === 'success') return 'fa-solid fa-circle-check'
  if (type === 'error') return 'fa-solid fa-circle-xmark'
  if (type === 'warning') return 'fa-solid fa-triangle-exclamation'
  return 'fa-solid fa-circle-info'
}
</script>

<template>
  <div class="toast-container" aria-live="polite" aria-atomic="true">
    <transition-group name="toast-list" tag="div">
      <div
        v-for="item in items"
        :key="item.id"
        class="toast"
        :class="`toast-${item.type}`"
        role="status"
      >
        <i :class="iconByType(item.type)" aria-hidden="true"></i>
        <span>{{ item.message }}</span>
        <button
          type="button"
          class="toast-close"
          @click="removeToast(item.id)"
          :aria-label="$t('uiDismiss')"
        >
          ×
        </button>
      </div>
    </transition-group>
  </div>
</template>

<style scoped>
.toast-container {
  position: fixed;
  top: 20px;
  right: 20px;
  z-index: 10000;
  display: flex;
  flex-direction: column;
  gap: 10px;
  max-width: min(380px, calc(100vw - 32px));
  pointer-events: none;
}
.toast-container > div {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.toast {
  pointer-events: auto;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 4px;
  background: #ffffff;
  border: 1px solid #d9dbe0;
  border-left: 4px solid #1639b8;
  box-shadow: 0 10px 30px rgba(20, 22, 27, 0.12);
  color: #23262d;
  font-size: 14px;
  line-height: 1.45;
  font-family: var(--font-sans);
}
.toast > i { margin-top: 2px; font-size: 16px; color: #1639b8; }
.toast > span { flex: 1; word-break: break-word; }
.toast-success { border-left-color: #16a34a; }
.toast-success > i { color: #16a34a; }
.toast-error { border-left-color: #dc2626; }
.toast-error > i { color: #dc2626; }
.toast-warning { border-left-color: #d97706; }
.toast-warning > i { color: #d97706; }
.toast-close {
  border: none;
  background: transparent;
  color: #858a96;
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
  padding: 0 2px;
  min-width: 24px;
  min-height: 24px;
}
.toast-close:hover { color: #4c505b; }
.toast-list-enter-active, .toast-list-leave-active { transition: all 0.25s ease; }
.toast-list-enter-from, .toast-list-leave-to { opacity: 0; transform: translateX(24px); }
@media (max-width: 640px) {
  .toast-container { top: auto; bottom: 16px; right: 16px; left: 16px; max-width: none; }
}
</style>
