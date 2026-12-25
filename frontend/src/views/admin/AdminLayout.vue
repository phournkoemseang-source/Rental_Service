<script setup>
import { localDate, term } from '@/utils/localize'
import { API_BASE } from '@/services/apiBase'
import { computed, onBeforeUnmount, onMounted, ref, useAttrs, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '../../services/api.js'
import { useNotifications } from '../../composables/useNotifications'
import userService from '../../services/userService.js'
import { useAdminStore } from '../../stores/adminStore.js'
import { CAMBODIA_TIMEZONE, cambodiaDateTimeLabel } from '../../utils/cambodiaTime.js'
import '../../css/DashboardAdmin.css'
import '../../css/admin-modern.css' // last: the look of every admin page
import BrandLogo from '@/components/BrandLogo.vue'
import ConfirmModal from '../../components/ConfirmModal.vue'
import LanguageSwitcher from '../../components/LanguageSwitcher.vue'

defineOptions({
  inheritAttrs: false,
})

const route = useRoute()
const router = useRouter()
const adminStore = useAdminStore()
const { t } = useI18n()

// Professional Logo path from public folder

const searchQuery = ref('')
const showLogoutConfirm = ref(false)
let searchTimer = null
let clockTimer = null
const nowTick = ref(Date.now())

const navItems = computed(() => [
  { label: t('navDashboard'), to: '/admin', icon: 'fa-solid fa-table-cells-large' },
  { label: t('navShopManagement'), to: '/admin/shops', icon: 'fa-regular fa-building' },
  { label: t('navUserManagement'), to: '/admin/users', icon: 'fa-regular fa-user' },
  { label: t('navVehicleManagement'), to: '/admin/vehicles', icon: 'fa-solid fa-motorcycle' },
  { label: t('navBookingManagement'), to: '/admin/bookings', icon: 'fa-regular fa-calendar-check' },
  { label: t('navCategories'), to: '/admin/categories', icon: 'fa-solid fa-tags' },
  { label: t('navCities'), to: '/admin/cities', icon: 'fa-solid fa-location-dot' },
  { label: t('coupons'), to: '/admin/coupons', icon: 'fa-solid fa-ticket' },
  { label: t('navFinancials'), to: '/admin/financials', icon: 'fa-solid fa-dollar-sign' },
  { label: t('navReports'), to: '/admin/reports', icon: 'fa-solid fa-chart-column' },
  { label: t('navNotifications'), to: '/admin/notifications', icon: 'fa-regular fa-bell' },
  { label: t('navSettings'), to: '/admin/settings', icon: 'fa-solid fa-gear' },
])

const profileVersion = ref(Date.now())

const refreshProfileData = () => {
  profileVersion.value = Date.now()
}

const currentUser = computed(() => {
  profileVersion.value // eslint-disable-line no-unused-expressions
  return userService.getCurrentUser()
})
const adminName = computed(() => currentUser.value?.name || 'Admin')
const isAdmin = computed(() => {
  const u = currentUser.value || {}
  if (u.is_admin === true) return true
  const role = String(u.role || u.user_type || '').toLowerCase()
  return role === 'admin'
})
const adminInitials = computed(() => {
  const name = adminName.value.trim()
  if (!name) return 'A'
  const parts = name.split(/\s+/).filter(Boolean)
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return `${parts[0][0] || ''}${parts[parts.length - 1][0] || ''}`.toUpperCase()
})

const adminProfilePicture = computed(() => {
  profileVersion.value // eslint-disable-line no-unused-expressions
  const user = currentUser.value || {}
  const stored = localStorage.getItem('user_profile_picture') || ''
  const path = user.profile_picture || user.avatar_url || stored || ''
  return userService.getAvatarUrl(path) || null
})

// The page title lives in the header, so the pages do not repeat it.
const PAGE_HEADS = {
  'admin-dashboard': ['adminDashboard', 'adminDashboardDesc'],
  'admin-shops': ['shopManagement', 'manageVerifyAndMonitorAllRegisteredRentalShops'],
  'admin-users': ['userManagement', 'managePlatformParticipantsMonitorActivityAndRegulateAccess'],
  'admin-vehicles': ['vehicleManagement', 'manageFleetInventoryAcrossAllShops'],
  'admin-bookings': ['bookingManagement', 'viewAndMonitorAllCustomerRentalBookingsAcrossThePlatform'],
  'admin-categories': ['categoryManagement2', 'manageVehicleCategoriesUsedAcrossTheSystem'],
  'admin-cities': ['cityManagement2', 'manageSupportedCitiesUsedForShopsAndFiltering'],
  'admin-coupons': ['couponManagement', 'createAndManageDiscountCoupons'],
  'admin-financials': ['navFinancials', 'adminProcessPayouts'],
  'admin-reports': ['navReports'],
  'admin-notifications': ['navNotifications', 'systemActivity'],
  'admin-settings': ['AdminSettings'],
  'admin-profile': ['updateProfile', 'manageYourPersonalInformationAndPublicProfileDetails'],
}
const pageHead = computed(() => {
  const [title, desc] = PAGE_HEADS[route.name] || ['navDashboard']
  return { title: t(title), desc: desc ? t(desc) : '' }
})

const activePath = computed(() => route.path)

const routerViewAttrs = useAttrs()

// List pages that filter their rows on route.query.q
const SEARCHABLE_PATHS = [
  '/admin/shops',
  '/admin/users',
  '/admin/vehicles',
  '/admin/bookings',
  '/admin/categories',
  '/admin/cities',
  '/admin/coupons',
]
const shouldShowSearch = computed(() => SEARCHABLE_PATHS.some((p) => route.path.startsWith(p)))

const isActive = (path) => {
  if (path === '/admin') return activePath.value === '/admin' || activePath.value === '/admin/'
  return activePath.value.startsWith(path)
}

const {
  notifications,
  unreadCount,
  isLoading: notificationsLoading,
  error: notificationsError,
  loadNotifications,
  markAllAsRead,
  toggleReadStatus
} = useNotifications()

const showNotificationsPopup = ref(false)
const notificationButtonRef = ref(null)
const notificationPopupRef = ref(null)

const notificationPreview = computed(() => (notifications.value || []).slice(0, 4))
const hasAnyNotifications = computed(() => (notifications.value || []).length > 0)
const hasUnreadNotifications = computed(() => (unreadCount.value || 0) > 0)
const hasAdminNotifications = computed(() => (notifications.value || []).some((item) => item.role === 'admin'))

const refreshNotifications = () => loadNotifications(null, { include_all: true }).catch(() => {})
const toggleNotificationsPopup = () => {
  showNotificationsPopup.value = !showNotificationsPopup.value
  if (showNotificationsPopup.value) {
    refreshNotifications()
  }
}

const getAvatarInitials = (item) => {
  const name = item?.relatedSender?.name || item?.user?.name || 'User'
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return 'U'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase()
}

const formatPopupTime = (timestamp) => {
  const value = Number(new Date(timestamp))
  if (!Number.isFinite(value)) return ''
  return localDate(value, {
    dateStyle: 'short',
    timeStyle: 'short'
  })
}

const canManageReadState = (item) => item?.role === 'admin'

const handleToggleNotificationRead = async (item) => {
  if (!canManageReadState(item)) return
  try {
    await toggleReadStatus(item.id)
  } catch (err) {
    console.error('Unable to toggle notification status', err)
  }
}

const handleMarkAllNotificationsRead = async () => {
  if (!hasAdminNotifications.value) return
  try {
    await markAllAsRead()
  } catch (err) {
    console.error('Unable to mark notifications as read', err)
  }
}

const showUserMenu = ref(false)
const userMenuRef = ref(null)

const handleDocumentClick = (event) => {
  if (showUserMenu.value && !userMenuRef.value?.contains(event.target)) showUserMenu.value = false
  if (!showNotificationsPopup.value) return
  if (
    notificationButtonRef.value?.contains(event.target) ||
    notificationPopupRef.value?.contains(event.target)
  ) {
    return
  }
  showNotificationsPopup.value = false
}

const clearSessionStorage = () => {
  const keys = []
  for (let i = 0; i < localStorage.length; i++) {
    const key = localStorage.key(i)
    if (key && key.startsWith('user_')) keys.push(key)
  }
  keys.forEach((key) => localStorage.removeItem(key))
  localStorage.removeItem('auth_token')
  localStorage.removeItem('token')
  localStorage.removeItem('user')
}

const handleLogout = async () => {
  try {
    // Revoke the token server-side; a failure here must not block logging out locally.
    await api.post('/auth/logout')
  } catch {
    // ignore
  }
  clearSessionStorage()
  router.push('/login')
}

const applySearch = () => {
  if (!shouldShowSearch.value) return
  const q = String(searchQuery.value || '').trim()
  const currentQ = String(route.query.q || '').trim()
  if (q === currentQ) return
  const nextQuery = { ...route.query }
  if (q) nextQuery.q = q
  else delete nextQuery.q
  router.replace({ query: nextQuery })
}

const onSearchSubmit = () => {
  if (searchTimer) window.clearTimeout(searchTimer)
  applySearch()
}

watch(
  () => route.query.q,
  (q) => {
    const next = String(q || '').trim()
    if (searchQuery.value !== next) searchQuery.value = next
  },
  { immediate: true }
)

watch(searchQuery, (value) => {
  if (searchTimer) window.clearTimeout(searchTimer)
  searchTimer = window.setTimeout(applySearch, 300)
})

watch(
  () => route.path,
  () => {
    showNotificationsPopup.value = false
  }
)

// The admin panel is always rendered in light mode. The shared `data-theme`
// attribute may be 'dark' from the shop dashboard, so force light while the
// admin layout is mounted and restore the previous value afterwards.
let previousThemeAttr = null
const forceLightTheme = () => {
  previousThemeAttr = document.documentElement.getAttribute('data-theme')
  document.documentElement.setAttribute('data-theme', 'light')
  document.documentElement.classList.remove('dark-theme')
  localStorage.removeItem('admin_theme')
  document.body.style.removeProperty('background')
  document.body.style.removeProperty('background-color')
  document.body.style.removeProperty('color')
}

onMounted(() => {
  forceLightTheme()
  adminStore.load().catch(() => {})
  fetchUserProfile()
  clockTimer = window.setInterval(() => {
    nowTick.value = Date.now()
  }, 1000)
  document.addEventListener('click', handleDocumentClick)
  window.addEventListener('storage', refreshProfileData)
  window.addEventListener('user-updated', refreshProfileData)
})

// Fetch user profile and store in localStorage
const fetchUserProfile = async () => {
  const token = localStorage.getItem('auth_token')
  if (!token) return
  try {
    const response = await fetch(`${API_BASE}/auth/me`, {
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: 'application/json'
      }
    })
    
    // Handle 401 unauthorized - redirect to login
    if (response.status === 401) {
      clearSessionStorage()
      router.push('/login')
      return
    }
    
    if (!response.ok) return
    const data = await response.json()
    const user = data.user || {}
    
    // Only update if we have valid user data (name or email)
    if (user && (user.name || user.email)) {
      // Preserve existing values if new values are empty
      const existingName = localStorage.getItem('user_name')
      const existingEmail = localStorage.getItem('user_email')
      const existingPhone = localStorage.getItem('user_phone')
      const existingJobTitle = localStorage.getItem('user_job_title')
      const existingBio = localStorage.getItem('user_bio')
      const existingProfilePicture = localStorage.getItem('user_profile_picture')
      
      localStorage.setItem('user', JSON.stringify(user))
      localStorage.setItem('user_name', user.name || existingName || '')
      localStorage.setItem('user_email', user.email || existingEmail || '')
      localStorage.setItem('user_phone', user.phone || existingPhone || '')
      localStorage.setItem('user_job_title', user.job_title || existingJobTitle || '')
      localStorage.setItem('user_bio', user.bio || existingBio || '')
      localStorage.setItem('user_profile_picture', user.profile_picture || user.avatar_url || existingProfilePicture || '')
    }
  } catch (error) {
    console.error('Failed to fetch user profile:', error)
  }
}

onBeforeUnmount(() => {
  if (previousThemeAttr) document.documentElement.setAttribute('data-theme', previousThemeAttr)
  else document.documentElement.removeAttribute('data-theme')
  if (searchTimer) window.clearTimeout(searchTimer)
  if (clockTimer) window.clearInterval(clockTimer)
  document.removeEventListener('click', handleDocumentClick)
  window.removeEventListener('storage', refreshProfileData)
  window.removeEventListener('user-updated', refreshProfileData)
})

const cambodiaClockLabel = computed(() => cambodiaDateTimeLabel(new Date(nowTick.value)))
</script>

<template>
  <div class="admin-layout-shell">
    <div class="admin-app" :class="{ 'is-admin': isAdmin }">
      <aside class="admin-sidebar">
         <div class="admin-brand">
           <BrandLogo :size="190" plate />
         </div>

        <nav class="admin-nav">
          <RouterLink
            v-for="item in navItems"
            :key="item.to"
            :to="item.to"
            class="admin-nav-item"
            :title="item.label"
            :aria-label="item.label"
            :class="{ active: isActive(item.to) }"
          >
            <i :class="item.icon" aria-hidden="true"></i>
            <span>{{ item.label }}</span>
          </RouterLink>
        </nav>

        <button type="button" class="admin-logout" @click="showLogoutConfirm = true">
          <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
          <span>{{ t('logout') }}</span>
        </button>
      </aside>

      <div class="admin-main">
        <header class="admin-topbar">
          <div class="topbar-titles">
            <h1>{{ pageHead.title }}</h1>
            <p v-if="pageHead.desc">{{ pageHead.desc }}</p>
          </div>
          <form v-if="shouldShowSearch" class="topbar-search" role="search" @submit.prevent="onSearchSubmit">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input
              v-model="searchQuery"
              type="search"
              :placeholder="t('adminPanel.layout.searchThisPage')"
              :aria-label="t('adminPanel.layout.searchThisPage')"
            />
          </form>

          <div class="topbar-actions">
            <!-- Language Toggle -->
            <LanguageSwitcher />
            <div class="topbar-notifications" ref="notificationButtonRef">
              <button
                type="button"
                class="icon-btn"
                :title="$t('notifications')"
                :aria-label="$t('notifications')"
                :aria-expanded="showNotificationsPopup"
                @click.stop="toggleNotificationsPopup"
              >
                <i class="fa-regular fa-bell" aria-hidden="true"></i>
                <span v-if="hasUnreadNotifications" class="notif-dot">{{ unreadCount }}</span>
              </button>
              <div
                v-if="showNotificationsPopup"
                class="notifications-popup"
                ref="notificationPopupRef"
                @click.stop
              >
                <header class="notifications-popup__header">
                  <strong>{{ $t('notifications') }}</strong>
                  <button
                    type="button"
                    class="ghost-pill ghost-pill--mini"
                    @click="handleMarkAllNotificationsRead"
                    :disabled="notificationsLoading || !hasAdminNotifications"
                  >{{ $t('markAllRead') }}</button>
                </header>
                <section class="notifications-popup__content">
                  <div v-if="notificationsLoading" class="notifications-popup__empty">{{ $t('loading') }}</div>
                  <div v-else-if="notificationsError" class="notifications-popup__empty error">
                    {{ notificationsError }}
                  </div>
                  <div v-else-if="!hasAnyNotifications" class="notifications-popup__empty">{{ $t('noNotificationsFound') }}</div>
                  <ul v-else class="notifications-popup__list">
                    <li
                      v-for="item in notificationPreview"
                      :key="item.id"
                      class="notifications-popup__item"
                    >
                      <div class="notifications-popup__avatar">
                        <img v-if="item.user?.avatar" :src="item.user.avatar" :alt="item.user?.name || 'user avatar'" />
                        <span v-else>{{ getAvatarInitials(item) }}</span>
                        <span v-if="item.status === 'unread'" class="notifications-popup__status-dot" />
                      </div>
                      <div>
                        <p class="notifications-popup__title">{{ item.action }}</p>
                        <p class="notifications-popup__message">{{ item.message }}</p>
                        <span class="notifications-popup__time">
                          {{ formatPopupTime(item.timestamp) }}
                        </span>
                      </div>
                    </li>
                  </ul>
                </section>
                <footer class="notifications-popup__footer">
                  <RouterLink to="/admin/notifications" class="link-btn">{{ $t('viewAll2') }}</RouterLink>
                </footer>
              </div>
            </div>

            <div ref="userMenuRef" class="topbar-user">
              <button
                type="button"
                class="user-trigger"
                :title="adminName"
                :aria-label="adminName"
                :aria-expanded="showUserMenu"
                @click="showUserMenu = !showUserMenu"
              >
                <span class="user-avatar">
                  <img v-if="adminProfilePicture" :src="adminProfilePicture" alt="" />
                  <span v-else>{{ adminInitials }}</span>
                </span>
                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
              </button>
              <div v-if="showUserMenu" class="user-menu" @click="showUserMenu = false">
                <div class="user-menu__who">
                  <strong>{{ adminName }}</strong>
                  <span>{{ currentUser?.email }}</span>
                  <small>{{ t('adminPanel.layout.cambodiaTime', { tz: cambodiaClockLabel }) }}</small>
                </div>
                <RouterLink to="/admin/profile"><i class="fa-regular fa-user" aria-hidden="true"></i>{{ t('updateProfile') }}</RouterLink>
                <RouterLink to="/admin/settings"><i class="fa-solid fa-gear" aria-hidden="true"></i>{{ t('navSettings') }}</RouterLink>
                <button type="button" @click="showLogoutConfirm = true"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>{{ t('logout') }}</button>
              </div>
            </div>
          </div>
        </header>

        <main class="admin-content">
          <div class="admin-content-inner">
            <RouterView v-bind="routerViewAttrs" />
            <footer class="admin-footer">
              <span>{{ t('footerCopyright') }}</span>
            </footer>
          </div>
        </main>
      </div>
    </div>


     <ConfirmModal
       v-model="showLogoutConfirm"
       :title="t('logout')"
       :message="t('confirmLogout')"
       :helper-text="t('adminPanel.layout.logoutHelper')"
       variant="primary"
       :cancel-text="t('cancel')"
       :confirm-text="t('adminPanel.layout.logoutConfirm')"
       @confirm="handleLogout"
     />
  </div>
</template>

<style scoped>
.topbar-notifications {
  position: relative;
}
.topbar-notifications .icon-btn {
  position: relative;
}
.topbar-notifications .notif-dot {
  position: absolute;
  top: 4px;
  right: 4px;
  font-size: 0.875rem;
  min-width: 18px;
  padding: 0 6px;
  border-radius: 999px;
  background: #dc2626;
  color: white;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.notifications-popup {
  position: absolute;
  top: calc(100% + 8px);
  right: 0;
  width: 420px;
  background: #ffffff;
  border-radius: 6px;
  padding: 0.85rem;
  border: 1px solid #d9dbe0;
  box-shadow: 0 24px 50px rgba(20, 22, 27, 0.25);
  z-index: 30;
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}
.notifications-popup__avatar {
  width: 46px;
  height: 46px;
  border-radius: 50%;
  background: #eef1fc;
  display: grid;
  place-items: center;
  font-weight: 700;
  color: #0f2a8f;
  font-size: 1rem;
  position: relative;
  overflow: hidden;
  flex-shrink: 0;
}
.notifications-popup__avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
  display: block;
}
.notifications-popup__status-dot {
  position: absolute;
  top: 4px;
  right: 4px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #dc2626;
  border: 2px solid #ffffff;
  box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.25);
}
.notifications-popup__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 0.9375rem;
  color: #3c4049;
  font-weight: 600;
}
.notifications-popup__content {
  max-height: 320px;
  overflow-y: auto;
  padding-right: 0.25rem;
}
.notifications-popup__content::-webkit-scrollbar {
  width: 6px;
}
.notifications-popup__content::-webkit-scrollbar-thumb {
  background: rgba(22, 57, 184, 0.35);
  border-radius: 999px;
}
.notifications-popup__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}
.notifications-popup__item {
  display: flex;
  justify-content: space-between;
  gap: 0.5rem;
  align-items: flex-start;
  padding: 10px 8px;
  border-radius: 6px;
  background: #ffffff;
  border: 1px solid rgba(22, 57, 184, 0.15);
  box-shadow: 0 12px 25px rgba(20, 22, 27, 0.08);
}
.notifications-popup__title {
  margin: 0;
  font-size: 1rem;
  font-weight: 600;
  color: #14161b;
}
.notifications-popup__message {
  margin: 0.2rem 0;
  font-size: 0.9375rem;
  color: #4c505b;
}
.notifications-popup__time {
  font-size: 0.875rem;
  color: #636874;
}
.notifications-popup__empty {
  text-align: center;
  color: #636874;
  font-size: 0.9375rem;
  padding: 0.75rem 0;
}
.notifications-popup__empty.error {
  color: #dc2626;
}
.notifications-popup__footer {
  display: flex;
  justify-content: flex-end;
}
.link-btn {
  font-size: 0.9375rem;
  font-weight: 600;
  color: #16a34a;
}
.ghost-pill--mini {
  border-radius: 4px;
  border: 1px solid #c3c6cd;
  background: transparent;
  padding: 0.35rem 0.75rem;
  font-size: 0.875rem;
  cursor: pointer;
  color: #3c4049;
}
.ghost-pill--mini:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

@media (max-width: 900px) {
  .notifications-popup {
    right: -10px;
    left: auto;
    width: 90vw;
  }
}
</style>
