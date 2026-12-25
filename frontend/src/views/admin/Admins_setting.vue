<template>
  <div class="main-content">
    <section class="admin-page">
      <!-- Main Grid -->
      <div class="content-grid">
        <!-- Profile Summary Card -->
        <div class="card profile-card">
          <div class="profile-avatar-large">
            <img v-if="profileAvatarUrl" :src="profileAvatarUrl" :alt="$t('profilePhoto')">
            <span v-else>{{ profileInitials }}</span>
          </div>
          <h3 class="profile-name">{{ userProfile.name || '—' }}</h3>
          <p class="profile-email">{{ userProfile.email || '—' }}</p>
          <p class="profile-meta">
            {{ userProfile.jobTitle || term(userProfile.role) || '—' }}
            <span v-if="userProfile.phone"> · {{ userProfile.phone }}</span>
          </p>
          <p class="profile-bio" v-if="userProfile.bio">{{ userProfile.bio }}</p>
          <button class="btn-primary" @click="goToUpdateProfile">{{ $t('updateProfile') }}</button>
          <div class="profile-stats">
            <div class="stat-item">
              <span class="stat-value">{{ totalShops }}</span>
              <span class="stat-label">{{ $t('totalShops') }}</span>
            </div>
            <div class="stat-divider"></div>
            <div class="stat-item">
              <span class="stat-value">{{ averageRating }}</span>
              <span class="stat-label">{{ $t('rating') }}</span>
            </div>
          </div>
        </div>

        <!-- Right Column Cards -->
        <div class="right-column">
          <!-- General Preferences -->
          <div class="card preferences-card">
            <h3 class="card-title">{{ $t('generalPreferences') }}</h3>
            <div class="preference-section preference-section--stacked">
              <label class="preference-label">{{ $t('language') }}</label>
              <LanguageSwitcher variant="wide" />
            </div>
          </div>

          <!-- System Roles -->
          <div class="card roles-card">
            <h3 class="card-title">{{ $t('systemRoles') }}</h3>
            <div class="roles-list">
              <div class="role-item">
                <span class="role-name">{{ $t('admin') }}</span>
                <span class="role-badge admin">{{ adminCount }} {{ $t('users') }}</span>
              </div>
              <div class="role-item">
                <span class="role-name">{{ $t('shopOwner') }}</span>
                <span class="role-badge shop">{{ shopOwnerCount }} {{ $t('users') }}</span>
              </div>
              <div class="role-item">
                <span class="role-name">{{ $t('customer') }}</span>
                <span class="role-badge customer">{{ customerCount }} {{ $t('users') }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Status Dashboard -->
      <div class="status-dashboard">
        <!-- Last Login -->
        <div class="card status-card">
          <div class="status-icon last-login">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10"/>
              <polyline points="12 6 12 12 16 14"/>
            </svg>
          </div>
          <div class="status-content">
            <span class="status-label">{{ $t('lastLogin') }}</span>
            <span class="status-value">{{ lastLoginTime || '—' }}</span>
            <span v-if="lastLoginIp" class="status-detail">{{ lastLoginIp }}</span>
          </div>
        </div>

      </div>
    </section>
  </div>
</template>

<script setup>
import { localDate, term } from '@/utils/localize'
import { API_BASE, API_ORIGIN } from '@/services/apiBase'
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { useRouter } from 'vue-router'
import LanguageSwitcher from '@/components/LanguageSwitcher.vue'
import { CAMBODIA_TIMEZONE } from '@/utils/cambodiaTime.js'

const router = useRouter()

const readStoredUser = () => {
  try {
    return JSON.parse(localStorage.getItem('user') || 'null') || {}
  } catch {
    return {}
  }
}

const toProfile = (user = {}) => ({
  name: user.name || localStorage.getItem('user_name') || '',
  email: user.email || localStorage.getItem('user_email') || '',
  phone: user.phone || localStorage.getItem('user_phone') || '',
  jobTitle: user.job_title || localStorage.getItem('user_job_title') || '',
  role: user.role ? String(user.role).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : '',
  bio: user.bio || localStorage.getItem('user_bio') || '',
  profile_picture: user.profile_picture || user.avatar_url || localStorage.getItem('user_profile_picture') || ''
})

const userProfile = ref(toProfile(readStoredUser()))

const authHeaders = () => {
  const token = localStorage.getItem('auth_token')
  const headers = { Accept: 'application/json' }
  if (token) headers.Authorization = `Bearer ${token}`
  return headers
}

// Load the current admin profile from the API and keep localStorage in sync.
const fetchUserProfile = async () => {
  if (!localStorage.getItem('auth_token')) return
  try {
    const response = await fetch(`${API_BASE}/auth/me`, { headers: authHeaders() })
    if (!response.ok) return
    const data = await response.json()
    const user = data.user || {}
    if (!user.name && !user.email) return

    userProfile.value = toProfile(user)
    localStorage.setItem('user', JSON.stringify(user))
    localStorage.setItem('user_name', userProfile.value.name)
    localStorage.setItem('user_email', userProfile.value.email)
    localStorage.setItem('user_phone', userProfile.value.phone)
    localStorage.setItem('user_job_title', userProfile.value.jobTitle)
    localStorage.setItem('user_bio', userProfile.value.bio)
    localStorage.setItem('user_profile_picture', userProfile.value.profile_picture)
  } catch (error) {
    console.error('Failed to fetch profile:', error)
  }
}

const onStorage = (e) => {
  if (e.key === 'user' || e.key === 'user_profile_picture') {
    userProfile.value = toProfile(readStoredUser())
  }
}

const resolveImageUrl = (path) => {
  if (!path) return ''
  if (path.startsWith('http')) return path
  return `${API_ORIGIN}/storage/${path}`
}

const profileAvatarUrl = computed(() => resolveImageUrl(userProfile.value.profile_picture))
const profileInitials = computed(() => {
  if (!userProfile.value.name) return 'AD'
  return userProfile.value.name
    .split(' ')
    .filter(Boolean)
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase()
})

// Stats data from API
const totalShops = ref(0)
const averageRating = ref('—')
const adminCount = ref(0)
const shopOwnerCount = ref(0)
const customerCount = ref(0)
const lastLoginTime = ref('')
const lastLoginIp = ref('')

const formatCambodiaDateTime = (value) => {
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return ''
  return localDate(d, {
    timeZone: CAMBODIA_TIMEZONE,
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true
  })
}

const fetchAdminStats = async () => {
  try {
    const response = await fetch(`${API_BASE}/admin/stats`, { headers: authHeaders() })
    if (!response.ok) throw new Error('Failed to fetch stats')
    const data = await response.json()
    totalShops.value = data.total_shops || 0
    const rating = Number(data.average_rating ?? data.rating)
    averageRating.value = Number.isFinite(rating) && rating > 0 ? rating.toFixed(1) : '—'
    adminCount.value = data.admin_count || 0
    shopOwnerCount.value = data.shop_owner_count || 0
    customerCount.value = data.customer_count || 0
    lastLoginIp.value = data.last_login_ip || ''
    lastLoginTime.value = data.last_login ? formatCambodiaDateTime(data.last_login) : ''
  } catch (error) {
    console.error('Failed to fetch admin stats:', error)
  }
}

const goToUpdateProfile = () => {
  router.push('/admin/profile')
}

onMounted(() => {
  fetchAdminStats()
  fetchUserProfile()
  window.addEventListener('storage', onStorage)
})

onBeforeUnmount(() => {
  window.removeEventListener('storage', onStorage)
})
</script>


<style scoped src="@/css/Admin_setting.css"></style>
