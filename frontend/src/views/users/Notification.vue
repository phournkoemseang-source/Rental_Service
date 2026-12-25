<template>
  <MobileCustomerLayout :title="$t('notifications')" :show-back="false" :show-fab="false">
    <div class="notification-screen">
      <UserNavbar :show-fallback-message="false" />

    <main class="notification-screen__body">
      <section class="notification-shell">
        <header class="notification-shell__header">
          <div>
            <p class="notification-shell__eyebrow">{{ $t('notifications') }}</p>
            <h1>{{ $t('notificationCenter') }}</h1>
          </div>
          <div class="notification-shell__meta">
            <span>{{ $t('unreadCount', { count: unreadCount }) }}</span>
            <button
              v-if="hasUnread"
              type="button"
              class="mark-all-btn"
              :disabled="markingAll"
              @click="handleMarkAllAsRead"
            >
              <i class="fa-solid fa-check-double" aria-hidden="true"></i>
              {{ markingAll ? $t('saving') : $t('markAllAsRead') }}
            </button>
          </div>
        </header>

        <div class="notification-shell__filters">
          <button
            v-for="option in filterOptions"
            :key="option.value"
            :class="['filter-pill', { active: activeFilter === option.value }]"
            type="button"
            :aria-pressed="activeFilter === option.value"
            @click="activeFilter = option.value"
          >
            {{ $t(option.labelKey) }}
          </button>
        </div>

    <div class="notification-list">
          <div v-if="isLoading" class="notification-list__state">{{ $t('loadingNotifications') }}</div>
          <div v-else-if="error" class="notification-list__state notification-list__state--error" role="alert">
            <span>{{ $t('loadNotificationsFailed') }}</span>
            <button type="button" class="link-btn" @click="loadNotifications()">{{ $t('retry') }}</button>
          </div>
          <template v-else>
            <article
              v-for="item in displayedNotifications"
              :key="item.id"
              :class="['notification-row', { unread: item.status === 'unread' }]"
              role="button"
              tabindex="0"
              @click="handleNotificationClick(item)"
              @keydown.enter.self.prevent="handleNotificationClick(item)"
              @keydown.space.self.prevent="handleNotificationClick(item)"
            >
              <img
                v-if="item.user?.avatar && !brokenAvatars[item.id]"
                :src="item.user.avatar"
                alt=""
                class="notification-row__avatar"
                @error="brokenAvatars[item.id] = true"
              />
              <span v-else class="notification-row__avatar notification-row__avatar--icon" aria-hidden="true">
                <i class="fa-solid fa-bell"></i>
              </span>
              <div class="notification-row__content">
                <div class="notification-row__heading">
                  <p class="notification-row__title">
                    <span class="notification-row__name">{{ item.user.name }}</span>
                    {{ item.action }}
                  </p>
                </div>
                <p class="notification-row__message">{{ item.message }}</p>
                <div class="notification-row__footer">
                  <span>{{ formatRelativeTime(item.timestamp) }}</span>
                <button class="link-btn" type="button" @click.stop="toggleReadStatus(item.id)">
                    {{ item.status === 'unread' ? $t('markAsRead') : $t('markAsUnread') }}
                  </button>
                </div>
              </div>
              <span class="notification-row__dot" :class="{ unread: item.status === 'unread' }" />
            </article>
            <p v-if="!filteredNotifications.length" class="notification-list__empty">{{ $t('nothingNewHereYetStartABookingOrSendAMessageToSeeUpdates') }}</p>
            <div v-if="canToggleView" class="notification-list__actions">
              <button type="button" class="link-btn" @click="toggleNotificationView">
                {{ showAllNotifications ? $t('showLess') : $t('seeMore') }}
              </button>
            </div>
          </template>
        </div>

  </section>
</main>


  <div
    v-if="detailModalVisible"
    class="notification-detail-dialog"
    role="dialog"
    aria-modal="true"
    @click.self="closeDetailModal"
  >
    <div class="notification-detail-dialog__panel">
      <header class="notification-detail-dialog__header">
        <div>
          <p class="notification-detail-dialog__title">{{ detailNotificationInfo.subject }}</p>
          <p class="notification-detail-dialog__subtitle">{{ detailNotificationInfo.subtitle }}</p>
        </div>
        <button class="icon-btn notification-detail-dialog__close" type="button" @click="closeDetailModal">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
          <span class="sr-only">{{ $t('close') }}</span>
        </button>
      </header>
      <div class="notification-detail-dialog__meta">
        <span>{{ formatFullDate(detailNotificationInfo.timestamp) }}</span>
        <span>{{ detailNotificationInfo.categoryLabel }}</span>
      </div>
      <p class="notification-detail-dialog__body">{{ detailNotificationInfo.body || $t('noAdditionalDetails') }}</p>
    </div>
  </div>

      <CommonFooter />
    </div>
  </MobileCustomerLayout>
</template>

<script setup>
import { localDate, timeAgo } from '@/utils/localize'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import UserNavbar from '@/components/UserNavbar.vue'
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue'
import CommonFooter from '@/components/CommonFooter.vue'
import { useNotifications } from '@/composables/useNotifications'
import { navigateFromNotification } from '@/utils/notificationNavigation'
import '@/css/customer-responsive.css'

const router = useRouter()
const { t, locale } = useI18n()
const toast = useToast()
const brokenAvatars = reactive({})

const filterOptions = [
  { labelKey: 'categoryAll', value: 'all' },
  { labelKey: 'filterUnread', value: 'unread' }
]

const activeFilter = ref('all')
const {
  notifications,
  unreadCount,
  isLoading,
  error,
  loadNotifications,
  toggleReadStatus,
  markAllAsRead
} = useNotifications()

const hasUnread = computed(() => unreadCount.value > 0)

const markingAll = ref(false)
const handleMarkAllAsRead = async () => {
  if (markingAll.value) return
  markingAll.value = true
  try {
    await markAllAsRead()
    toast.success(t('allNotificationsRead'))
  } catch {
    toast.error(t('markAllReadFailed'))
  } finally {
    markingAll.value = false
  }
}

onMounted(() => {
  loadNotifications()
})

const detailModalVisible = ref(false)
const detailNotification = ref(null)

const detailNotificationInfo = computed(() => {
  const item = detailNotification.value
  if (!item) {
    return {
      subject: '',
      subtitle: '',
      body: '',
      timestamp: null,
      categoryLabel: ''
    }
  }

  return {
    subject: item.detailSubject || item.action || t('notifications'),
    subtitle: item.user?.name ? t('fromName', { name: item.user.name }) : '',
    body: item.detailBody || item.message || '',
    timestamp: item.timestamp,
    categoryLabel: item.type || ''
  }
})

const handleNotificationClick = async (item) => {
  if (!item) return
  if (item.status === 'unread') {
    try {
      await toggleReadStatus(item.id)
    } catch {
      // Not critical; the item stays unread.
    }
  }

  const navigated = navigateFromNotification(router, item)
  if (navigated) {
    detailModalVisible.value = false
    detailNotification.value = null
    return
  }

  detailNotification.value = item
  detailModalVisible.value = true
}

const closeDetailModal = () => {
  detailModalVisible.value = false
  detailNotification.value = null
}

const filteredNotifications = computed(() => {
  const list = notifications.value || []
  if (activeFilter.value === 'unread') {
    return list.filter((item) => item.status === 'unread')
  }
  return list
})

const MAX_VISIBLE_NOTIFICATIONS = 4
const showAllNotifications = ref(false)

const displayedNotifications = computed(() => {
  if (showAllNotifications.value) return filteredNotifications.value
  return filteredNotifications.value.slice(0, MAX_VISIBLE_NOTIFICATIONS)
})

const canToggleView = computed(() => filteredNotifications.value.length > MAX_VISIBLE_NOTIFICATIONS)

const toggleNotificationView = () => {
  showAllNotifications.value = !showAllNotifications.value
}


watch(filteredNotifications, () => {
  if (showAllNotifications.value && filteredNotifications.value.length <= MAX_VISIBLE_NOTIFICATIONS) {
    showAllNotifications.value = false
  }
})

const formatRelativeTime = timeAgo

const formatFullDate = (timestamp) => {
  if (!timestamp) return ''
  const value = new Date(timestamp)
  return localDate(value, {
    dateStyle: 'medium',
    timeStyle: 'short'
  })
}

</script>

<style scoped>
.notification-screen {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: #fff;
  overflow: hidden;
}

.notification-screen__body {
  flex: 1;
  padding: 24px 20px;
}

.notification-shell {
  max-width: 960px;
  margin: 0 auto;
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.notification-shell__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 20px;
}

.notification-shell__eyebrow {
  margin: 0;
  font-size: 0.72rem;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: #636874;
  font-weight: 600;
}

.notification-shell__header h1 {
  margin: 6px 0 0;
  font-size: 2.2rem;
  color: #14161b;
}

.notification-shell__filters {
  display: flex;
  gap: 8px;
}

.filter-pill {
  border-radius: 4px;
  border: 1px solid #c3c6cd;
  padding: 6px 14px;
  background: #fff;
  color: #4c505b;
  font-weight: 600;
  font-size: 0.78rem;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
}

.filter-pill.active {
  background: #1639b8;
  color: #fff;
  border-color: transparent;
}

.notification-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.notification-list__actions {
  display: flex;
  justify-content: center;
}

.notification-list__state {
  padding: 12px;
  border-radius: 4px;
  background: #f7f7f9;
  color: #4c505b;
  font-size: 0.82rem;
  text-align: center;
}

.notification-list__state--error {
  background: #fee2e2;
  color: #7f1d1d;
}

.notification-row {
  display: grid;
  grid-template-columns: 44px 1fr 10px;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 4px;
  background: #fff;
  align-items: center;
  position: relative;
  min-width: 0;
  border: 1px solid #d9dbe0;
}

.notification-row.unread {
  background: #eef1fc;
  border-color: #bcc8f2;
}

.notification-row__avatar {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  object-fit: cover;
}

.notification-row__content {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.notification-row__heading {
  min-width: 0;
}

.notification-row__title {
  margin: 0;
  font-size: 0.88rem;
  font-weight: 600;
  color: #14161b;
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  line-height: 1.35;
  word-break: break-word;
  overflow-wrap: anywhere;
}

.notification-row__name {
  color: #1639b8;
  font-weight: 700;
}

.notification-row__message {
  margin: 0;
  color: #4c505b;
  font-size: 0.8rem;
  line-height: 1.4;
  word-break: break-word;
  overflow-wrap: anywhere;
}

.notification-row__footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 6px;
  font-size: 0.72rem;
  color: #858a96;
  align-items: center;
}

.link-btn {
  background: none;
  border: none;
  color: #1639b8;
  font-weight: 600;
  font-size: 0.72rem;
  cursor: pointer;
}


.notification-detail-dialog {
  position: fixed;
  inset: 0;
  background: rgba(20, 22, 27, 0.6);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
  z-index: 1000;
}

.notification-detail-dialog__panel {
  background: #fff;
  border-radius: 6px;
  width: min(520px, 100%);
  padding: 1.25rem;
  box-shadow: 0 20px 50px rgba(20, 22, 27, 0.35);
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.notification-detail-dialog__header {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  align-items: flex-start;
}

.notification-detail-dialog__title {
  margin: 0;
  font-size: 1.1rem;
  font-weight: 700;
  color: #14161b;
}

.notification-detail-dialog__subtitle {
  margin: 0.25rem 0 0;
  font-size: 0.8rem;
  color: #636874;
}

.notification-detail-dialog__meta {
  display: flex;
  gap: 1rem;
  font-size: 0.8rem;
  color: #4c505b;
}

.notification-detail-dialog__body {
  margin: 0;
  line-height: 1.5;
  color: #14161b;
  white-space: pre-wrap;
  font-size: 0.88rem;
}

.notification-detail-dialog__close {
  border: none;
  background: transparent;
  color: #636874;
  font-size: 1rem;
  padding: 0;
  cursor: pointer;
}

.notification-row__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: transparent;
}

.notification-row__dot.unread {
  background: #1639b8;
}

.notification-list__empty {
  text-align: center;
  color: #858a96;
  margin: 12px 0;
  font-size: 0.82rem;
}

.notification-shell__footer {
  display: flex;
  gap: 10px;
}

.mark-read,
.view-all {
  flex: 1;
  border-radius: 4px;
  padding: 10px 0;
  font-weight: 600;
  font-size: 0.82rem;
  border: none;
  cursor: pointer;
}

.mark-read {
  background: #fff;
  border: 1px solid #c3c6cd;
  color: #1639b8;
}

.mark-read:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.view-all {
  background: #1639b8;
  color: #fff;
  text-align: center;
  text-decoration: none;
}

.notification-shell__meta {
  font-size: 0.8rem;
  color: #858a96;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}

@media (max-width: 860px) {
  .notification-shell {
    padding: 20px;
  }

  .notification-row {
    grid-template-columns: 40px 1fr 8px;
  }

  .notification-row__avatar {
    width: 40px;
    height: 40px;
  }
}

@media (max-width: 640px) {
  .notification-shell__filters {
    flex-direction: column;
  }

  .notification-shell__header {
    flex-direction: column;
  }

  .notification-shell__footer {
    flex-direction: column;
  }

  .notification-row {
    grid-template-columns: 1fr;
  }

  .notification-row__dot {
    display: none;
  }
}
.mark-all-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-left: 10px;
  padding: 6px 12px;
  border-radius: 4px;
  border: 1px solid #1639b8;
  background: #ffffff;
  color: #1639b8;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
}

.mark-all-btn:hover:not(:disabled) {
  background: #eef1fc;
}

.mark-all-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.notification-row__avatar--icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #eef1fc;
  color: #1639b8;
}

.notification-row:focus-visible {
  outline: 3px solid #9db0ec;
  outline-offset: 2px;
}
</style>
