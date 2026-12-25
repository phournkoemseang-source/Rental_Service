<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import UserProfileMenu from '@/components/UserProfileMenu.vue'
import NotificationMenu from '@/components/NotificationMenu.vue'
import { useNotifications } from '@/composables/useNotifications'
import BrandLogo from '@/components/BrandLogo.vue'
import LanguageSwitcher from '@/components/LanguageSwitcher.vue'
import { useToast } from '@/composables/useToast'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

// One navigation for every customer page (labels are i18n keys).
const customerNavItems = [
  { key: 'home', labelKey: 'navHome', route: '/view_shop' },
  { key: 'bookings', labelKey: 'myBookings', route: '/my-bookings' },
  { key: 'profile', labelKey: 'navProfile', route: '/user/profile' }
]
// Visitors who have not signed in only see the browsing link.
const guestNavItems = [{ key: 'home', labelKey: 'navHome', route: '/view_shop' }]

const props = defineProps({
  navItems: Array,
  activeLabel: {
    type: String,
    default: ''
  },
  showBackButton: {
    type: Boolean,
    default: false
  },
  backTo: {
    type: String,
    default: ''
  },
  backLabel: {
    type: String,
    default: 'Back'
  },
  showFallbackMessage: {
    type: Boolean,
    default: true
  }
})

const emit = defineEmits(['logout-request', 'nav-click'])
const router = useRouter()
const route = useRoute()
const { unreadCount, loadNotifications } = useNotifications()
const notificationMenuOpen = ref(false)
const notificationMenuRef = ref(null)
const mobileMenuOpen = ref(false)

// `navItems` / `activeLabel` props are kept for compatibility, but every customer
// page now shows the same navigation so labels and order never drift apart.
const isGuest = ref(!(localStorage.getItem('auth_token') || localStorage.getItem('token')))
const resolvedNavItems = computed(() => (isGuest.value ? guestNavItems : customerNavItems))
// Sign-in returns the visitor to the page they were on.
const loginLink = computed(() => ({ path: '/login', query: { redirect: route.fullPath } }))
const signupLink = computed(() => ({ path: '/register', query: { role: 'customer', redirect: route.fullPath } }))

const activeNav = computed(() => {
  const path = route.path
  if (path.startsWith('/my-bookings') || path.startsWith('/bookings')) return 'bookings'
  if (path.startsWith('/user/profile') || path.startsWith('/settings')) return 'profile'
  if (path.startsWith('/notifications')) return ''
  return 'home'
})

const toast = useToast()

const shouldShowBackButton = computed(() => {
  if (!props.showBackButton) return false
  return !route.path.startsWith('/view_shop')
})

const handleNavClick = (item) => {
  const hasRoute = item.route && item.route !== '#'
  if (hasRoute) {
    router.push(item.route)
  } else if (props.showFallbackMessage) {
    toast.info(item.fallbackMessage || t('msgThisPageIsNotAvailableYet'))
  }

  emit('nav-click', item)
  mobileMenuOpen.value = false
}

const openProfile = () => {
  router.push('/user/profile')
}

const requestLogout = () => {
  emit('logout-request')
}

const toggleNotifications = () => {
  notificationMenuOpen.value = !notificationMenuOpen.value
}

const closeNotifications = () => {
  notificationMenuOpen.value = false
}

const handleDocumentClick = (event) => {
  if (!notificationMenuOpen.value) return
  if (notificationMenuRef.value && !notificationMenuRef.value.contains(event.target)) {
    closeNotifications()
  }
}

const goToNotificationsPage = () => {
  closeNotifications()
  router.push('/notifications')
}

const goBack = () => {
  if (props.backTo) {
    router.push(props.backTo)
    return
  }
  router.push('/view_shop')
}

onMounted(() => {
  if (!isGuest.value) loadNotifications().catch(() => {})
  document.addEventListener('click', handleDocumentClick)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick)
})
</script>

<template>
  <header class="user-navbar-shell">
    <div class="user-navbar">
      <RouterLink to="/view_shop" class="brand" :aria-label="$t('navHome')">
        <BrandLogo />
      </RouterLink>

      <nav class="nav-links" :class="{ open: mobileMenuOpen }">
        <button
          v-for="item in resolvedNavItems"
          :key="item.key"
          type="button"
          class="btn-reset nav-link"
          :class="{ active: activeNav === item.key }"
          :aria-current="activeNav === item.key ? 'page' : undefined"
          @click="handleNavClick(item)"
        >
          {{ $t(item.labelKey) }}
        </button>
      </nav>

      <button
        type="button"
        class="btn-reset nav-toggle"
        :class="{ open: mobileMenuOpen }"
        @click="mobileMenuOpen = !mobileMenuOpen"
:aria-label="$t('toggleNavigation')"
      >
        <span></span>
        <span></span>
        <span></span>
      </button>


      <div class="top-actions">
        <!-- Language Toggle -->
        <LanguageSwitcher />
        <template v-if="isGuest">
          <RouterLink :to="loginLink" class="guest-link">{{ $t('signIn') }}</RouterLink>
          <RouterLink :to="signupLink" class="guest-signup">{{ $t('signUp') }}</RouterLink>
        </template>
        <div v-if="!isGuest" ref="notificationMenuRef" class="notification-bell-wrap">
          <button
            type="button"
            class="btn-reset notification-bell"
            :class="{ active: notificationMenuOpen || route.path.startsWith('/notifications') }"
:aria-label="$t('navNotifications')"
            @click.stop="toggleNotifications"
          >
            <i class="fa-solid fa-bell" aria-hidden="true"></i>
            <span v-if="unreadCount > 0" class="notification-bell__badge">
              {{ unreadCount > 99 ? '99+' : unreadCount }}
            </span>
          </button>

          <div v-if="notificationMenuOpen" class="notification-bell-popover">
            <NotificationMenu />
          </div>
        </div>
        <UserProfileMenu v-if="!isGuest" @settings="openProfile" @logout="requestLogout" />
      </div>
    </div>

    <div v-if="shouldShowBackButton" class="navbar-back-row">
      <button type="button" class="btn-reset navbar-back-btn" @click="goBack">
        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
        <span>{{ backLabel }}</span>
      </button>
    </div>
  </header>
</template>

<style scoped>
.user-navbar-shell {
  --gutter: max(20px, calc((100% - 1240px) / 2));
  position: sticky;
  top: 0;
  z-index: 220;
  background: #fff;
  border-bottom: 1px solid #d9dbe0;
}

.user-navbar {
  position: relative;
  display: flex;
  align-items: center;
  gap: 32px;
  min-height: 68px;
  padding: 8px var(--gutter);
}

.nav-links {
  display: flex;
  gap: 28px;
  margin-right: auto;
}

.nav-link {
  min-height: 44px;
  font-size: 1rem;
  font-weight: 600;
  color: #14161b;
  border-bottom: 3px solid transparent;
}

.nav-link:hover,
.nav-link.active {
  border-bottom-color: var(--color-primary);
}

.nav-link.active {
  color: var(--color-primary);
}

.top-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-left: auto;
}

.guest-link {
  padding: 10px;
  font-weight: 600;
  color: #14161b;
}

.guest-link:hover {
  text-decoration: underline;
  text-decoration-thickness: 2px;
  text-underline-offset: 6px;
}

.guest-signup {
  padding: 11px 18px;
  font-weight: 700;
  line-height: 1.4;
  color: #fff;
  border-radius: 4px;
  background: var(--color-primary);
}

.guest-signup:hover {
  background: var(--color-primary-hover);
}

.notification-bell-wrap {
  position: relative;
}

.notification-bell {
  position: relative;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  font-size: 1.15rem;
  color: #14161b;
  border-radius: 4px;
}

.notification-bell:hover,
.notification-bell.active {
  color: var(--color-primary);
  background: #eef1fc;
}

.notification-bell__badge {
  position: absolute;
  top: 2px;
  right: 0;
  min-width: 20px;
  height: 20px;
  padding: 0 5px;
  font-size: 0.75rem;
  font-weight: 700;
  line-height: 20px;
  text-align: center;
  color: #14161b;
  border-radius: 999px;
  background: var(--color-yellow);
}

.notification-bell-popover {
  position: absolute;
  top: calc(100% + 12px);
  right: 0;
  z-index: 260;
}

.nav-toggle {
  display: none;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 5px;
  width: 44px;
  height: 44px;
}

.nav-toggle span {
  width: 22px;
  height: 2px;
  background: #14161b;
  transition: transform 0.2s ease, opacity 0.2s ease;
}

.nav-toggle.open span:nth-child(1) {
  transform: translateY(7px) rotate(45deg);
}

.nav-toggle.open span:nth-child(2) {
  opacity: 0;
}

.nav-toggle.open span:nth-child(3) {
  transform: translateY(-7px) rotate(-45deg);
}

.navbar-back-row {
  padding: 0 var(--gutter) 8px;
}

.navbar-back-btn {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  min-height: 40px;
  font-weight: 600;
  color: var(--color-primary);
}

.navbar-back-btn:hover {
  text-decoration: underline;
  text-underline-offset: 5px;
}

@media (max-width: 960px) {
  .user-navbar {
    gap: 12px;
  }

  .nav-toggle {
    display: flex;
    order: 3;
  }

  .nav-links {
    display: none;
  }

  .nav-links.open {
    position: absolute;
    top: 100%;
    right: 0;
    left: 0;
    display: grid;
    gap: 0;
    padding: 8px var(--gutter) 16px;
    background: #fff;
    border-bottom: 1px solid #d9dbe0;
    box-shadow: 0 18px 30px rgba(20, 22, 27, 0.12);
  }

  .nav-links.open .nav-link {
    text-align: left;
  }
}
</style>
