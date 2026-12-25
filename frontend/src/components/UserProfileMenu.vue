<script setup>
import { API_ORIGIN } from '@/services/apiBase'
import { computed, ref, onMounted, onBeforeUnmount, useAttrs } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { userService } from '@/services/database.js'

const props = defineProps({
  settingsRoute: {
    type: String,
    default: '/user/profile'
  },
  logoutRedirect: {
    type: String,
    default: '/login'
  }
})

const emit = defineEmits(['settings', 'logout'])
const attrs = useAttrs()
const router = useRouter()
const { t } = useI18n()
const profileMenuRef = ref(null)
const isProfileMenuOpen = ref(false)
const avatarLoadFailed = ref(false)
const showLogoutConfirm = ref(false)
const currentUserState = ref(userService.getCurrentUser())

const refreshCurrentUser = () => {
  currentUserState.value = userService.getCurrentUser()
  avatarLoadFailed.value = false
}

const currentUser = computed(() => currentUserState.value)
const userDisplayName = computed(() => currentUser.value?.name ?? '')
const userEmail = computed(() => currentUser.value?.email || '')
const userRoleLabel = computed(() => {
  const roleValue = String(currentUser.value?.role || 'customer')
  if (roleValue === 'shop_owner') return t('shopOwner')
  if (roleValue === 'admin') return t('admin')
  return t('customer')
})

const normalizeAvatarUrl = (url) => {
  if (!url) return ''
  if (/^(https?:\/\/|data:|blob:)/i.test(url)) return url
  const normalized = String(url).replace(/\\/g, '/').replace(/^\/+/, '')
  if (normalized.startsWith('storage/')) return `/${normalized}`
  return `${API_ORIGIN}/storage/${normalized}`
}

const userAvatarUrl = computed(() => {
  if (avatarLoadFailed.value) return ''
  const src = currentUser.value?.avatar_url || currentUser.value?.profile_picture || currentUser.value?.img_url || ''
  return normalizeAvatarUrl(src)
})

const userInitials = computed(() => {
  const words = userDisplayName.value.trim().split(/\s+/).filter(Boolean)
  if (words.length === 0) return ''
  if (words.length === 1) return words[0].slice(0, 2).toUpperCase()
  return `${words[0][0] || ''}${words[1][0] || ''}`.toUpperCase()
})

const toggleProfileMenu = () => {
  isProfileMenuOpen.value = !isProfileMenuOpen.value
}

const closeProfileMenu = () => {
  isProfileMenuOpen.value = false
}

const handleDocumentClick = (event) => {
  if (!isProfileMenuOpen.value) return
  if (profileMenuRef.value && !profileMenuRef.value.contains(event.target)) {
    closeProfileMenu()
  }
}

const handleSettingsClick = () => {
  closeProfileMenu()
  emit('settings')
  if (!attrs.onSettings) {
    router.push(props.settingsRoute)
  }
}

const defaultLogout = async () => {
  await userService.logout()
  localStorage.removeItem('auth_token')
  localStorage.removeItem('token')
  localStorage.removeItem('user')
  router.push(props.logoutRedirect)
}

const requestLogoutConfirmation = () => {
  showLogoutConfirm.value = true
}

const cancelLogout = () => {
  showLogoutConfirm.value = false
}

const confirmLogout = async () => {
  showLogoutConfirm.value = false
  closeProfileMenu()
  emit('logout')
  if (!attrs.onLogout) {
    await defaultLogout()
  }
}

const onAvatarError = () => {
  avatarLoadFailed.value = true
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick)
  window.addEventListener('user-updated', refreshCurrentUser)
  window.addEventListener('storage', refreshCurrentUser)
  refreshCurrentUser()
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick)
  window.removeEventListener('user-updated', refreshCurrentUser)
  window.removeEventListener('storage', refreshCurrentUser)
})
</script>


<template>
  <div class="profile-menu-wrapper" ref="profileMenuRef">
    <button class="btn-reset profile-trigger" type="button" :aria-label="$t('accountMenu')" :aria-expanded="isProfileMenuOpen" @click.stop="toggleProfileMenu">
      <span class="avatar-circle">
        <img v-if="userAvatarUrl" :src="userAvatarUrl" :alt="$t('profilePhoto')" class="avatar-image" @error="onAvatarError" />
        <span v-else>{{ userInitials }}</span>
      </span>
      <span class="profile-trigger-name">{{ userDisplayName }}</span>
      <i class="fa-solid" :class="isProfileMenuOpen ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
    </button>
    <div v-if="isProfileMenuOpen" class="profile-dropdown">
      <div class="profile-badge">
        <div class="profile-avatar">
          <img v-if="userAvatarUrl" :src="userAvatarUrl" :alt="$t('profilePhoto')" class="avatar-image" @error="onAvatarError" />
          <span v-else>{{ userInitials }}</span>
        </div>
        <div class="profile-texts">
          <strong>{{ userDisplayName }}</strong>
          <span class="profile-role">{{ userRoleLabel }}</span>
          <p v-if="userEmail" class="profile-email">{{ userEmail }}</p>
        </div>
      </div>
      <div class="profile-actions">
        <button class="btn-reset profile-action" type="button" @click="handleSettingsClick">
          <i class="fa-solid fa-user" aria-hidden="true"></i>
          <span>{{ $t('navProfile') }}</span>
        </button>
        <button class="btn-reset profile-action" type="button" @click="requestLogoutConfirmation">
          <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
          <span>{{ $t('logout') }}</span>
        </button>
      </div>
    </div>
    <div v-if="showLogoutConfirm" class="logout-confirm-overlay" @click.self="cancelLogout">
      <div class="logout-confirm-card">
        <div class="logout-icon-wrapper">
          <i class="fa-solid fa-right-to-bracket"></i>
        </div>
        <p class="logout-title">{{ $t('logout') }}</p>
        <p class="logout-message">{{ $t('confirmLogout') }}</p>
        <div class="logout-actions">
          <button class="btn-reset logout-action cancel" type="button" @click="cancelLogout">{{ $t('no') }}</button>
          <button class="btn-reset logout-action confirm" type="button" @click="confirmLogout">{{ $t('yes') }}</button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.btn-reset {
  border: none;
  background: transparent;
  font: inherit;
  color: inherit;
  cursor: pointer;
  padding: 0;
}

.profile-menu-wrapper {
  position: relative;
  display: flex;
  align-items: center;
}

.avatar-circle {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: #1639b8;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-weight: 600;
  overflow: hidden;
  flex-shrink: 0;
}

.avatar-image {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.profile-trigger {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  font-size: 0.9rem;
  justify-content: center;
  padding: 0 0.5rem;
  border-radius: 4px;
  background: transparent;
}

.profile-trigger-name {
  max-width: 160px;
  font-size: 0.98rem;
  font-weight: 800;
  color: #3c4049;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.profile-trigger i {
  font-size: 0.75rem;
  color: #23262d;
}

.profile-dropdown {
  position: absolute;
  right: 0;
  top: calc(100% + 0.75rem);
  width: 260px;
  border-radius: 6px;
  background: #fefefe;
  border: 1px solid rgba(20, 22, 27, 0.12);
  box-shadow: 0 20px 45px rgba(20, 22, 27, 0.15);
  padding: 1.25rem 1.35rem;
  z-index: 150;
  overflow: hidden;
}

.profile-badge {
  display: flex;
  align-items: center;
  gap: 0.85rem;
  margin-bottom: 0.75rem;
}

.profile-dropdown::after {
  content: '';
  position: absolute;
  top: -10px;
  right: 26px;
  width: 18px;
  height: 18px;
  background: #fefefe;
  border-left: 1px solid rgba(20, 22, 27, 0.12);
  border-top: 1px solid rgba(20, 22, 27, 0.12);
  transform: rotate(45deg);
  box-shadow: -2px -2px 5px rgba(20, 22, 27, 0.05);
}


.profile-avatar {
  width: 52px;
  height: 52px;
  border-radius: 50%;
  border: 2px solid #dde3f9;
  background: #f7f7f9;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.profile-texts strong {
  display: block;
  font-size: 1rem;
  color: #14161b;
  margin-bottom: 0.15rem;
}

@media (max-width: 640px) {
  .profile-trigger-name {
    max-width: 120px;
    font-size: 0.9rem;
  }
}

.profile-role {
  display: block;
  font-size: 0.85rem;
  color: #636874;
}

.profile-email {
  margin: 0;
  font-size: 0.8rem;
  color: #858a96;
}

.profile-actions {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.profile-action {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  width: 100%;
  border-radius: 4px;
  padding: 0.65rem 0.35rem;
  font-weight: 600;
  color: #23262d;
  background: transparent;
  border: none;
  text-align: left;
  cursor: pointer;
  transition: background 0.15s ease;
}

.profile-action i {
  color: #4c505b;
}

.profile-action:hover {
  background: #f7f7f9;
}

.logout-confirm-card {
  margin: 0 auto;
  padding: 2.25rem 2.5rem;
  border-radius: 6px;
  background: #ffffff;
  box-shadow: 0 25px 60px rgba(20, 22, 27, 0.25);
  text-align: center;
  width: min(360px, 90vw);
}

.logout-icon-wrapper {
  width: 84px;
  height: 84px;
  border-radius: 50%;
  margin: 0 auto 1.1rem;
  display: grid;
  place-items: center;
  background: #fef2f2;
  color: #dc2626;
  font-size: 1.6rem;
  box-shadow: inset 0 0 0 2px rgba(220, 38, 38, 0.2);
}

.logout-title {
  margin: 0;
  font-size: 1.65rem;
  font-weight: 700;
  color: #14161b;
}

.logout-message {
  margin: 0.35rem 0 1.7rem;
  color: #4c505b;
  font-size: 0.95rem;
  line-height: 1.4;
}

.logout-actions {
  display: flex;
  gap: 0.9rem;
  justify-content: center;
}

.logout-action {
  flex: 1;
  padding: 0.75rem 1rem;
  border-radius: 4px;
  font-weight: 600;
  font-size: 0.95rem;
  transition: transform 0.15s ease;
}

.logout-action.cancel {
  border: 1px solid #c3c6cd;
  background: #fff;
  color: #3c4049;
}

.logout-action.confirm {
  border: 1px solid #dc2626;
  background: #dc2626;
  color: #fff;
}

.logout-action:hover {
  transform: translateY(-1px);
}

.logout-confirm-overlay {
  position: fixed;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
  background: rgba(20, 22, 27, 0.35);
  min-height: 100vh;
  z-index: 400;
}
</style>
