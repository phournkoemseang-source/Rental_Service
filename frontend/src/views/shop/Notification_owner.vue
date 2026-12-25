<template>
  <div class="owner-notifications">
    <header class="owner-notifications__header">
      <div>
        <h1>{{ $t('actionsThatNeedYourAttention') }}</h1>
      </div>
      <div class="owner-notifications__header-actions">
        <div class="owner-notifications__unread-pill">
          <span class="unread-count">{{ unreadCountDisplay }}</span>
          <span class="unread-label">{{ $t('unread') }}</span>
        </div>
      </div>
    </header>

    <div class="notification-tabs" role="tablist">
      <button
        v-for="tab in tabOptions"
        :key="tab.value"
        type="button"
        role="tab"
        class="tab-pill"
        :class="{ active: activeTab === tab.value }"
        :aria-selected="activeTab === tab.value"
        @click="activeTab = tab.value"
      >
        {{ tab.label }}
      </button>
    </div>

    <section class="notification-list">
      <template v-if="isLoading && !notifications.length">
        <div class="empty-state">{{ $t('loadingNotifications2') }}</div>
      </template>
      <template v-else-if="error && !notifications.length">
        <div class="empty-state error">{{ error }}</div>
      </template>
      <template v-else-if="!visibleNotifications.length">
        <div class="empty-state">{{ $t('noNotificationsYetOnceCustomersBookMessageOrCancelYouAposLlSeeTheUpdatesHere') }}</div>
      </template>
      <template v-else>
        <article
          v-for="item in visibleNotifications"
          :key="item.id"
          class="notification-card"
          :class="{ unread: item.status === 'unread', clickable: !!sectionFor(item) }"
          role="button"
          tabindex="0"
          @click="handleOwnerNotificationClick(item)"
          @keydown.enter.prevent="handleOwnerNotificationClick(item)"
        >
          <header class="notification-card__top">
            <div class="notification-card__user">
              <div class="notification-card__avatar" aria-hidden="true">
                <img
                  v-if="item.user?.avatar"
                  :src="item.user.avatar"
                  alt=""
                />
                <span v-else>{{ initialsOf(item.user?.name) }}</span>
              </div>
              <div>
                <p class="notification-card__title">{{ item.action || $t('notification') }}</p>
                <p v-if="item.message" class="notification-card__subtitle">{{ item.message }}</p>
              </div>
            </div>
            <button class="toggle-read" type="button" @click.stop="onToggleRead(item)">
              {{ item.status === 'unread' ? $t('markAsRead') : $t('markAsUnread') }}
            </button>
          </header>

          <div class="notification-card__meta">
            <span>{{ formatRelativeTime(item.timestamp) }}</span>
            <span v-if="sectionFor(item)" class="notification-card__duration">{{ $t('openSection', { section: sectionLabel(item) }) }}</span>
          </div>
        </article>
        <button
          v-if="hasHiddenNotifications"
          type="button"
          class="see-more-btn"
          @click="visibleCount += PAGE_SIZE"
        >
          {{ $t('seeMoreCount', { count: filteredNotifications.length - visibleNotifications.length }) }}
        </button>
      </template>
    </section>

    <footer class="notification-footer">
      <button
        class="ghost-btn"
        type="button"
        @click="onMarkAllRead"
        :disabled="!unreadCount || markingAll"
      >{{ $t('markAllAsRead') }}</button>
    </footer>
  </div>
</template>

<script setup>
import { timeAgo } from '@/utils/localize'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useNotifications } from '@/composables/useNotifications'
import { useToast } from '@/composables/useToast'

const props = defineProps({
  shopId: {
    type: [String, Number],
    default: null
  }
})

const emit = defineEmits(['navigate'])
const { t, locale } = useI18n()

const {
  notifications,
  unreadCount,
  isLoading,
  error,
  loadNotifications,
  toggleReadStatus,
  markAllAsRead
} = useNotifications()

const toast = useToast()
const PAGE_SIZE = 10

const tabOptions = computed(() => [
  { label: t('all'), value: 'all' },
  { label: t('bookings'), value: 'booking' },
  { label: t('payments'), value: 'payment' },
  { label: t('messagesTab'), value: 'message' },
  { label: t('coupons'), value: 'coupon' }
])

const activeTab = ref('all')
const visibleCount = ref(PAGE_SIZE)
const markingAll = ref(false)

const refreshNotifications = () => {
  loadNotifications(props.shopId).catch(() => {})
}

watch(
  () => props.shopId,
  () => {
    refreshNotifications()
  },
  { immediate: true }
)

watch(activeTab, () => {
  visibleCount.value = PAGE_SIZE
})

const filteredNotifications = computed(() => {
  let base = notifications.value || []
  if (props.shopId) {
    base = base.filter((item) => !item.shopId || String(item.shopId) === String(props.shopId))
  }
  if (activeTab.value !== 'all') {
    base = base.filter((item) => item.type === activeTab.value)
  }
  return base
})

const visibleNotifications = computed(() => filteredNotifications.value.slice(0, visibleCount.value))
const hasHiddenNotifications = computed(() => filteredNotifications.value.length > visibleCount.value)

const initialsOf = (name) => {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return 'N'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return `${parts[0][0]}${parts[1][0]}`.toUpperCase()
}

const normalizeTypeKey = (item) => {
  const raw = item.related?.type || item.type || ''
  const segments = String(raw).split('\\').filter(Boolean)
  const base = segments.length ? segments.at(-1) : raw
  return String(base || item.type || '').toLowerCase()
}

// Dashboard section that handles each notification type
const SECTION_BY_TYPE = {
  booking: 'bookings',
  payment: 'payments',
  coupon: 'coupons',
  rating: 'reviews',
  review: 'reviews',
  feedback: 'reviews',
  shop: 'my-shop'
}
const SECTION_LABEL_KEYS = {
  bookings: 'bookings',
  payments: 'payments',
  coupons: 'coupons',
  reviews: 'reviewsFeedback',
  'my-shop': 'myShop'
}

const sectionFor = (item) => SECTION_BY_TYPE[normalizeTypeKey(item)] || SECTION_BY_TYPE[item.type] || null
const sectionLabel = (item) => {
  const section = sectionFor(item)
  return section ? t(SECTION_LABEL_KEYS[section]) : ''
}

const markRead = async (item) => {
  if (item.status !== 'unread') return
  try {
    await toggleReadStatus(item.id)
  } catch {
    // non-blocking
  }
}

const handleOwnerNotificationClick = async (item) => {
  const section = sectionFor(item)
  await markRead(item)
  if (section) emit('navigate', section)
}

const onToggleRead = async (item) => {
  try {
    await toggleReadStatus(item.id)
  } catch {
    toast.error(t('failedToUpdateNotification'))
  }
}

const onMarkAllRead = async () => {
  if (markingAll.value) return
  markingAll.value = true
  try {
    await markAllAsRead(props.shopId)
    toast.success(t('allNotificationsMarkedRead'))
  } catch {
    toast.error(t('failedToUpdateNotification'))
  } finally {
    markingAll.value = false
  }
}

const unreadCountDisplay = computed(() => {
  const count = unreadCount.value || 0
  return count > 9 ? '9+' : String(count)
})

const formatRelativeTime = timeAgo
</script>

<style scoped>
.notification-card.clickable {
  cursor: pointer;
}

.notification-card:focus-visible {
  outline: 2px solid #1639b8;
  outline-offset: 2px;
}

.owner-notifications {
  min-height: 100vh;
  padding: 24px 20px;
  background: #f7f7f9;
  color: #14161b;
  font-family: var(--font-sans);
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.owner-notifications__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 20px;
}

.owner-notifications__eyebrow {
  margin: 0;
  font-size: 0.875rem;
  color: #636874;
  font-weight: 600;
}

.owner-notifications__header h1 {
  margin: 0.25rem 0;
  font-size: 1.25rem;
  font-weight: 700;
}

.owner-notifications__subhead {
  margin: 0;
  max-width: 520px;
  color: #4c505b;
  font-size: 0.9375rem;
  line-height: 1.45;
}

.owner-notifications__header-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}

.owner-notifications__unread-pill {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 6px 14px;
  border-radius: 4px;
  background: #1639b8;
  color: #fff;
  font-weight: 700;
  font-size: 0.9375rem;
}

.owner-notifications__unread-pill .unread-label {
  font-size: 0.875rem;
  margin: 0;
}

.owner-notifications__unread-pill .unread-count {
  font-size: 1.1rem;
  line-height: 1;
}

.notification-tabs {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.tab-pill {
  border-radius: 4px;
  border: 1px solid transparent;
  background: #f1f2f4;
  padding: 6px 14px;
  font-weight: 600;
  font-size: 0.9375rem;
  color: #4c505b;
  cursor: pointer;
  transition: all 0.15s ease;
}

.tab-pill.active {
  background: #ffffff;
  color: #0f2a8f;
  border-color: #bcc8f2;
}

.notification-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.see-more-btn {
  align-self: center;
  border: none;
  background: transparent;
  color: #1639b8;
  font-weight: 700;
  font-size: 0.9375rem;
  cursor: pointer;
  padding: 6px 10px;
}

.see-more-btn:hover {
  text-decoration: underline;
}

.reply-modal {
  position: fixed;
  inset: 0;
  background: rgba(20, 22, 27, 0.55);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 60;
  padding: 20px;
}

.reply-modal__panel {
  width: min(520px, 100%);
  background: #ffffff;
  border-radius: 6px;
  box-shadow: 0 20px 45px rgba(20, 22, 27, 0.3);
  padding: 20px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.reply-modal__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
}

.reply-modal__title {
  margin: 0;
  font-size: 1.0625rem;
  font-weight: 700;
}

.reply-modal__subtitle {
  margin: 0;
  color: #636874;
  font-size: 0.9375rem;
}

.reply-modal__body label {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}

.reply-modal__body input,
.reply-modal__body textarea {
  border-radius: 4px;
  border: 1px solid #c3c6cd;
  padding: 9px 12px;
  font-family: inherit;
  font-size: 1rem;
  background: #f7f7f9;
  resize: vertical;
}

.reply-modal__actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

.empty-state {
  border-radius: 4px;
  background: #ffffff;
  border: 1px solid #d9dbe0;
  padding: 28px;
  text-align: center;
  font-size: 0.9375rem;
  color: #4c505b;
  font-weight: 600;
}

.empty-state.error {
  border-color: #fecaca;
  color: #9f1239;
}

.notification-card {
  background: #ffffff;
  border-radius: 4px;
  padding: 16px;
  border: 1px solid #d9dbe0;
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
}

.notification-card.unread {
  border-color: #bcc8f2;
  background: #f7f7f9;
}

.notification-card__top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  min-width: 0;
}

.notification-card__user {
  display: flex;
  gap: 12px;
  align-items: center;
  flex: 1 1 auto;
  min-width: 0;
}

.notification-card__avatar {
  width: 44px;
  height: 44px;
  border-radius: 10px;
  background: #eef1fc;
  display: grid;
  place-items: center;
  font-weight: 700;
  color: #0f2a8f;
  font-size: 1.0625rem;
  flex-shrink: 0;
}

.notification-card__avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 10px;
}

.notification-card__title {
  margin: 0;
  font-weight: 600;
  font-size: 1rem;
  color: #14161b;
  line-height: 1.35;
  word-break: break-word;
  overflow-wrap: anywhere;
}

.notification-card__subtitle {
  margin: 3px 0 0;
  color: #4c505b;
  font-size: 0.9375rem;
  line-height: 1.4;
  word-break: break-word;
  overflow-wrap: anywhere;
}

.toggle-read {
  border-radius: 4px;
  border: 1px solid #c3c6cd;
  background: #ffffff;
  padding: 4px 12px;
  font-weight: 600;
  font-size: 0.875rem;
  color: #0f2a8f;
  cursor: pointer;
  align-self: flex-start;
  transition: border-color 0.15s ease;
}

.toggle-read:hover {
  border-color: #1639b8;
}

.notification-card__meta {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 6px;
  align-items: center;
  color: #858a96;
  font-size: 0.875rem;
}

.notification-card__duration {
  color: #14161b;
  font-weight: 600;
  font-size: 0.875rem;
}

.action-btn {
  border-radius: 4px;
  border: none;
  padding: 8px 14px;
  font-weight: 600;
  font-size: 0.9375rem;
  cursor: pointer;
  transition: transform 0.15s ease, box-shadow 0.15s ease;
  min-width: 120px;
  text-align: center;
}

.action-btn.primary {
  background: #16a34a;
  color: #ffffff;
}

.action-btn.secondary {
  background: #eef1fc;
  color: #0f2a8f;
  border: 1px solid #bcc8f2;
}

.action-btn:hover {
  transform: translateY(-1px);
}

.notification-footer {
  display: flex;
  justify-content: center;
  margin-top: 6px;
}

.ghost-btn {
  border-radius: 4px;
  border: 1px solid #c3c6cd;
  background: #ffffff;
  padding: 8px 22px;
  font-weight: 600;
  font-size: 0.9375rem;
  color: #14161b;
  cursor: pointer;
  transition: border-color 0.15s ease;
}

.ghost-btn:disabled {
  opacity: 0.35;
  cursor: not-allowed;
}

.ghost-btn:not(:disabled):hover {
  border-color: #1639b8;
}

/* ─── Icon Button (for reply modal close) ────────────────────── */
.icon-btn {
  width: 32px;
  height: 32px;
  border-radius: 4px;
  border: 1px solid #d9dbe0;
  background: #fff;
  color: #636874;
  display: grid;
  place-items: center;
  cursor: pointer;
  transition: all 0.15s ease;
  font-size: 1rem;
}

.icon-btn:hover {
  border-color: #1639b8;
  color: #1639b8;
}

/* ─── Screen Reader Only ─────────────────────────────────────── */
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border-width: 0;
}

@media (max-width: 960px) {
  .owner-notifications {
    padding: 20px;
  }

  .owner-notifications__header {
    flex-direction: column;
  }

  .owner-notifications__header-actions {
    width: 100%;
    justify-content: space-between;
  }
}

@media (max-width: 640px) {
  .owner-notifications {
    padding: 16px;
  }

  .notification-card__top {
    flex-direction: column;
    align-items: flex-start;
  }

  .notification-card__meta {
    flex-direction: column;
    gap: 4px;
  }
}
</style>
