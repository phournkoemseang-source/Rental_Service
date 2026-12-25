<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { userService } from '@/services/database.js'
import BrandLogo from '@/components/BrandLogo.vue'
import LanguageSwitcher from '@/components/LanguageSwitcher.vue'
import ConfirmModal from '@/components/ConfirmModal.vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Chong Choul'
  },
  showBack: {
    type: Boolean,
    default: false
  },
  backTo: {
    type: String,
    default: ''
  },
  showFab: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['fab-click', 'back-click'])
const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const isGuest = !(localStorage.getItem('auth_token') || localStorage.getItem('token'))

const bottomNavItems = [
  { key: 'home', labelKey: 'navHome', icon: 'fa-solid fa-house', route: '/view_shop' },
  { key: 'bookings', labelKey: 'navBookings', icon: 'fa-solid fa-calendar-check', route: '/my-bookings' },
  { key: 'notifications', labelKey: 'navNotifications', icon: 'fa-solid fa-bell', route: '/notifications' },
  { key: 'profile', labelKey: 'navProfile', icon: 'fa-solid fa-user', route: '/user/profile' }
]

const activeNav = computed(() => {
  const path = route.path
  if (path.startsWith('/my-bookings') || path.startsWith('/bookings')) return 'bookings'
  if (path.startsWith('/notifications')) return 'notifications'
  if (path.startsWith('/user/profile') || path.startsWith('/settings')) return 'profile'
  return 'home'
})

const handleNavClick = (item) => {
  if (route.path !== item.route) router.push(item.route)
}

const handleBack = () => {
  if (props.backTo) {
    router.push(props.backTo)
  } else {
    router.back()
  }
  emit('back-click')
}

const handleFabClick = () => {
  emit('fab-click')
}

const showLogoutConfirm = ref(false)

const handleLogout = async () => {
  await userService.logout()
  router.push('/login')
}
</script>

<template>
  <div class="mobile-customer-layout">
    <!-- Mobile Header -->
    <header class="mobile-header">
      <div class="mobile-header__content">
        <button
          v-if="showBack"
          type="button"
          class="mobile-header__back"
          @click="handleBack"
        >
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          <span>{{ $t('back') }}</span>
        </button>
        <RouterLink v-if="title === 'Chong Choul'" to="/view_shop" class="mobile-header__brand"><BrandLogo :size="136" /></RouterLink>
        <h1 v-else class="mobile-header__title">{{ title }}</h1>
        <LanguageSwitcher />
        <RouterLink v-if="isGuest" :to="{ path: '/login', query: { redirect: route.fullPath } }" class="mobile-header__signin">{{ $t('signIn') }}</RouterLink>
        <button
          v-else
          type="button"
          class="mobile-header__logout"
          :title="$t('logout')"
          :aria-label="$t('logout')"
          @click="showLogoutConfirm = true"
        >
          <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
        </button>
      </div>
    </header>

    <!-- Slot for main content -->
    <slot></slot>

    <!-- Bottom Navigation Bar -->
    <nav class="mobile-bottom-nav" :aria-label="$t('navMain')">
      <ul class="mobile-bottom-nav__items">
        <li v-for="item in bottomNavItems" :key="item.key">
          <button
            type="button"
            class="mobile-bottom-nav__item"
            :class="{ active: activeNav === item.key }"
            :aria-current="activeNav === item.key ? 'page' : undefined"
            @click="handleNavClick(item)"
          >
            <i :class="item.icon" aria-hidden="true"></i>
            <span>{{ $t(item.labelKey) }}</span>
          </button>
        </li>
      </ul>
    </nav>

    <!-- Floating Action Button -->
    <button
      v-if="showFab"
      type="button"
      class="mobile-fab"
      @click="handleFabClick"
    >
      <i class="fa-solid fa-plus" aria-hidden="true"></i>
    </button>

    <ConfirmModal
      v-model="showLogoutConfirm"
      :title="t('logout')"
      :message="t('logoutConfirmMessage')"
      helper-text=""
      variant="primary"
      :cancel-text="t('cancel')"
      :confirm-text="t('logout')"
      @confirm="handleLogout"
    />
  </div>
</template>

<style scoped>
.mobile-customer-layout {
  min-height: 100vh;
  background: #f7f7f9;
}

.mobile-header {
  display: none;
  position: sticky;
  top: 0;
  left: 0;
  right: 0;
  z-index: 100;
  background: #ffffff;
  padding: 8px 16px;
  border-bottom: 1px solid #d9dbe0;
}

.mobile-header__content {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  min-height: 44px;
}

.mobile-header__brand {
  margin-right: auto;
}

.mobile-header__signin {
  padding: 9px 13px;
  font-size: 0.92rem;
  font-weight: 700;
  color: #fff;
  border-radius: 4px;
  background: var(--color-primary);
}

.mobile-header__title {
  font-size: 18px;
  font-weight: 700;
  color: #23262d;
  margin: 0;
  flex: 1;
  text-align: center;
}

.mobile-header__back {
  display: flex;
  align-items: center;
  gap: 6px;
  background: none;
  border: none;
  color: #1639b8;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  padding: 8px 12px;
  border-radius: 4px;
  transition: background 0.2s ease;
}

.mobile-header__back:hover {
  background: #eef1fc;
}

.mobile-header__logout {
  background: none;
  border: none;
  color: #636874;
  font-size: 18px;
  cursor: pointer;
  padding: 8px;
  border-radius: 4px;
  transition: all 0.2s ease;
}

.mobile-header__logout:hover {
  background: #fee2e2;
  color: #dc2626;
}

.mobile-bottom-nav {
  display: none;
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  height: 70px;
  background: #ffffff;
  box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.08);
  z-index: 1000;
  padding: 0 8px;
  padding-bottom: env(safe-area-inset-bottom, 8px);
}

.mobile-bottom-nav__items > li {
  flex: 1;
  display: flex;
}

.mobile-bottom-nav__items {
  display: flex;
  justify-content: space-around;
  align-items: center;
  height: 100%;
  list-style: none;
  margin: 0;
  padding: 0;
}

.mobile-bottom-nav__item {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  flex: 1;
  padding: 8px 4px;
  color: #636874;
  text-decoration: none;
  font-size: 12px;
  font-weight: 600;
  font-family: inherit;
  width: 100%;
  transition: all 0.2s ease;
  background: none;
  border: none;
  cursor: pointer;
  gap: 4px;
}

.mobile-bottom-nav__item i {
  font-size: 20px;
}

.mobile-bottom-nav__item.active {
  color: #1639b8;
}

.mobile-bottom-nav__item.active i {
  transform: scale(1.1);
}

.mobile-fab {
  display: none;
  position: fixed;
  bottom: 90px;
  right: 20px;
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: #1639b8;
  color: white;
  border: none;
  box-shadow: none;
  cursor: pointer;
  z-index: 999;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  align-items: center;
  justify-content: center;
  animation: pulse 2s infinite;
}

.mobile-fab:hover {
  transform: scale(1.1) rotate(90deg);
  box-shadow: none;
}

.mobile-fab i {
  font-size: 24px;
}

@keyframes pulse {
  0%, 100% {
    box-shadow: none;
  }
  50% {
    box-shadow: none;
  }
}

/* Show mobile elements on small screens */
@media (max-width: 767px) {
  /* Keep the last content (footer) clear of the fixed bottom bar */
  .mobile-customer-layout {
    padding-bottom: calc(70px + env(safe-area-inset-bottom, 0px));
  }

  .mobile-header {
    display: block;
  }

  .mobile-bottom-nav {
    display: block;
  }

  .mobile-fab {
    display: flex;
  }

  /* Hide desktop navbar */
  :deep(.user-navbar-shell),
  :deep(.customer-topbar),
  :deep(.site-header),
  :deep(.topbar) {
    display: none !important;
  }

}

.mobile-header__title { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
</style>