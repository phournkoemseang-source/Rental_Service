<script setup>
import { localDate } from '@/utils/localize'
import { API_BASE } from '@/services/apiBase'
import { computed, ref, reactive, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import CommonFooter from '../../components/CommonFooter.vue'
import UserNavbar from '@/components/UserNavbar.vue'
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue'
import { useToast } from '@/composables/useToast'
import '../../css/MyBookings.css'
import '@/css/customer-responsive.css'

const router = useRouter()
const route = useRoute()
const { t, locale } = useI18n()
const toast = useToast()

const PLACEHOLDER_IMAGE =
  'data:image/svg+xml;utf8,' +
  encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="400" height="300" fill="#f1f2f4"/><g fill="none" stroke="#858a96" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"><circle cx="130" cy="190" r="38"/><circle cx="270" cy="190" r="38"/><path d="M130 190l45-70h50l45 70M175 120h-25M225 120l20-25h25"/></g></svg>'
  )
const onImageError = (event) => {
  if (event?.target && event.target.src !== PLACEHOLDER_IMAGE) event.target.src = PLACEHOLDER_IMAGE
}

const activeTab = ref('all')
const searchQuery = ref('')
const visibleCount = ref(4)
const showDetailModal = ref(false)
const detailLoading = ref(false)
const cancelModal = ref({
  visible: false,
  booking: null
})
const cancelLoading = ref(false)
const cancelError = ref('')
const detailError = ref('')
const selectedBooking = ref(null)
const selectedVehicle = ref(null)

const bookings = ref([])
const loading = ref(true)
const error = ref('')
// Load skipped ratings from localStorage
const loadSkippedRatings = () => {
  try {
    const stored = localStorage.getItem('ratingSkipped')
    return stored ? JSON.parse(stored) : {}
  } catch {
    return {}
  }
}

// Save skipped ratings to localStorage
const saveSkippedRatings = (data) => {
  try {
    localStorage.setItem('ratingSkipped', JSON.stringify(data))
  } catch {
    // Ignore storage errors
  }
}

const ratingSkipped = reactive(loadSkippedRatings())
const ratingStars = [1, 2, 3, 4, 5]
const ratingOverlay = ref({
  visible: false,
  booking: null
})
const overlayRatingValue = ref(0)
const overlayComment = ref('')
const overlayLoading = ref(false)
const overlayError = ref('')
const pollingTimer = ref(null)
const normalizeStatus = (status) => {
  if (status === null || status === undefined) return ''
  return String(status).toLowerCase().trim()
}

const isCompletedStatus = (status) => {
  const normalized = normalizeStatus(status)
  return normalized === 'completed' || normalized === 'complete'
}

const isBookingCompleted = (booking) => isCompletedStatus(booking?.status)
const bookingStatusMap = ref({})
const initialLoadDone = ref(false)

const getStoredToken = () => localStorage.getItem('auth_token') || localStorage.getItem('token') || ''

const getStoredUserRole = () => {
  const userStr = localStorage.getItem('user')
  if (!userStr) return null

  try {
    return JSON.parse(userStr)?.role ?? null
  } catch {
    return null
  }
}

// Polls are silent: the list stays on screen and errors don't replace it.
const fetchBookings = async ({ silent = false } = {}) => {
  if (!silent) {
    loading.value = true
    error.value = ''
  }
  try {
    const token = getStoredToken()
    const headers = { Accept: 'application/json' }
    if (token) headers.Authorization = `Bearer ${token}`
    
    const response = await fetch(`${API_BASE}/my-bookings`, { headers })
    if (!response.ok) {
      throw new Error(response.status >= 500 ? t('errorServer') : t('loadBookingsFailed'))
    }
    const raw = await response.json()
    const parsed = Array.isArray(raw) ? raw : raw.data || []
    bookings.value = parsed.map((entry) => {
      const vehicle = entry.vehicle || entry.vehicle_details || {}
      const vehicleName =
        entry.vehicle_name ||
        entry.vehicle?.name ||
        vehicle.name ||
        `${vehicle.brand || ''} ${vehicle.model || ''}`
          .trim()
          .replace(/\s+/g, ' ')
      const shop = entry.shop || entry.shop_details || {}
      return {
        ...entry,
        vehicle_name: vehicleName || '',
        shop_name: entry.shop_name && entry.shop_name !== 'N/A' ? entry.shop_name : shop.name || '',
      }
    })
    error.value = ''
    handleBookingStatusUpdates(bookings.value)
    openBookingFromQuery()
  } catch (e) {
    if (!silent) {
      error.value = e instanceof TypeError ? t('errorNetwork') : e.message || t('loadBookingsFailed')
    }
  } finally {
    if (!silent) loading.value = false
  }
}

// /my-bookings?booking=ID (from notifications / checkout) opens that booking once.
const openedFromQuery = ref('')
const openBookingFromQuery = () => {
  const raw = Array.isArray(route.query.booking) ? route.query.booking[0] : route.query.booking
  const wanted = raw ? String(raw) : ''
  if (!wanted || openedFromQuery.value === wanted) return
  const match = bookings.value.find((b) => String(b.id) === wanted)
  if (!match) return
  openedFromQuery.value = wanted
  openDetails(match)
}

watch(() => route.query.booking, () => {
  openedFromQuery.value = ''
  openBookingFromQuery()
})

const POLL_INTERVAL_MS = 15000


const startBookingPolling = () => {
  if (pollingTimer.value) {
    clearInterval(pollingTimer.value)
  }
  fetchBookings()
  pollingTimer.value = setInterval(() => fetchBookings({ silent: true }), POLL_INTERVAL_MS)
}

const activeMenuId = ref(null)

const toggleMenu = (event, bookingId) => {
  event.stopPropagation()
  if (activeMenuId.value === bookingId) {
    activeMenuId.value = null
  } else {
    activeMenuId.value = bookingId
  }
}

const closeAllMenus = () => {
  activeMenuId.value = null
}

const handleClickOutside = (event) => {
  if (!event.target.closest('.card-menu-container')) {
    closeAllMenus()
  }
}

onMounted(() => {
  startBookingPolling()
  window.addEventListener('click', handleClickOutside)
})

onBeforeUnmount(() => {
  if (pollingTimer.value) {
    clearInterval(pollingTimer.value)
    pollingTimer.value = null
  }
  window.removeEventListener('click', handleClickOutside)
})

const filteredBookings = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  return bookings.value.filter((b) => {
    const statusMatch = activeTab.value === 'all' || b.status === activeTab.value
    if (!statusMatch) return false
    if (!q) return true

    const haystack = [
      getBookingVehicleName(b),
      b.booking_code,
      b.shop_name,
      b.status,
      formatDate(b.start_date),
      formatDate(b.end_date),
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()

    return haystack.includes(q)
  })
})

const displayedBookings = computed(() => {
  return filteredBookings.value.slice(0, visibleCount.value)
})

const hasMoreBookings = computed(() => {
  return filteredBookings.value.length > visibleCount.value
})

const showMore = () => {
  visibleCount.value += 4
}

const showLess = () => {
  visibleCount.value = 4
}

const resetVisibleCount = () => {
  visibleCount.value = 4
}

// Reset visible count when filters change
watch([activeTab, searchQuery], () => {
  resetVisibleCount()
})

const getStatusClass = (status) => {
  const statusMap = {
    pending: 'status-pending',
    confirmed: 'status-confirmed',
    ongoing: 'status-confirmed',
    completed: 'status-completed',
    cancelled: 'status-cancelled',
    canceled: 'status-cancelled',
    rejected: 'status-cancelled',
  }
  return statusMap[status?.toLowerCase()] || 'status-pending'
}

const getStatusLabel = (status) => {
  const keys = {
    pending: 'pending',
    confirmed: 'confirmed',
    ongoing: 'statusOngoing',
    completed: 'completed',
    cancelled: 'cancelled',
    canceled: 'cancelled',
    rejected: 'statusRejected',
  }
  const key = keys[String(status || '').toLowerCase()]
  return key ? t(key) : t('pending')
}

const normalizePaymentStatus = (status) => (status || '').toString().trim().toLowerCase()

// "pending" means: QR sent and waiting for the shop, or pay at pick-up.
const getPaymentStatusLabel = (status, method) => {
  const normalized = normalizePaymentStatus(status)
  if (['paid', 'completed', 'settled', 'captured'].includes(normalized)) return t('paymentPaid')
  if (normalized === 'failed') return t('paymentFailed')
  if (normalized === 'refunded') return t('paymentRefunded')
  return String(method || '').toLowerCase() === 'qr' ? t('paymentAwaitingShop') : t('payAtPickup')
}

const getPaymentStatusClass = (status) => {
  const normalized = normalizePaymentStatus(status)
  if (['paid', 'completed', 'settled', 'captured'].includes(normalized)) {
    return 'payment-pill--paid'
  }
  if (normalized === 'failed') {
    return 'payment-pill--failed'
  }
  if (normalized === 'refunded') {
    return 'payment-pill--refunded'
  }
  return 'payment-pill--pending'
}


// Parse "YYYY-MM-DD" as a local date (no UTC shift); full timestamps as-is.
const toDate = (value) => {
  if (!value) return null
  const str = String(value)
  const m = str.match(/^(\d{4})-(\d{2})-(\d{2})$/)
  const date = m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date(str)
  return Number.isNaN(date.getTime()) ? null : date
}

const formatDate = (dateStr) => {
  const date = toDate(dateStr)
  if (!date) return '—'
  return localDate(date, { year: 'numeric', month: 'short', day: 'numeric' })
}

const formatShortDate = (dateStr) => {
  const date = toDate(dateStr)
  if (!date) return '—'
  return localDate(date, { month: 'short', day: 'numeric' })
}

// "Dec 10 → Dec 12" (end is the drop-off date)
const formatRange = (booking) => `${formatShortDate(booking?.start_date)} → ${formatShortDate(booking?.end_date)}`

const formatDateTime = (value) => {
  const date = toDate(value)
  if (!date) return '—'
  return localDate(date, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
}

const formatCurrency = (value) => {
  const amount = Number(value || 0)
  return new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

const getBookingDays = (booking) => Math.max(1, Number(booking?.total_days) || 1)

const getBookingImage = (booking) => {
  if (!booking) return PLACEHOLDER_IMAGE
  return booking.vehicle_image || booking.image_url || booking.image || PLACEHOLDER_IMAGE
}

const getBookingVehicleName = (booking) => {
  const explicitName = String(booking?.vehicle_custom_name || booking?.name || '').trim()
  if (explicitName) return explicitName

  const fallbackName = [
    booking?.vehicle_brand || booking?.brand,
    booking?.vehicle_model || booking?.model,
  ]
    .filter((part) => String(part || '').trim())
    .join(' ')
    .trim()

  if (fallbackName) return fallbackName

  const legacyName = String(booking?.vehicle_name || '').trim()
  return legacyName && legacyName !== 'N/A' ? legacyName : t('vehicle2')
}


const normalizeVehicle = (vehicle) => {
  if (!vehicle) return null
  return {
    id: vehicle.id || null,
    name: vehicle.name || '',
    brand: vehicle.brand || '',
    model: vehicle.model || '',
    category: vehicle.category || vehicle.type || '',
    year: vehicle.year || '',
    fuel_type: vehicle.fuel_type || vehicle.fuel || '',
    transmission: vehicle.transmission || '',
    seats: vehicle.seats || '',
    plate: vehicle.plate_number || vehicle.plate || '',
    price_per_day: Number(vehicle.price_per_day || vehicle.price || 0),
    status: vehicle.status || '',
    image_url: vehicle.image_url || vehicle.image || '',
    description: vehicle.description || '',
  }
}

const fetchVehicleFromApi = async (id) => {
  const token = getStoredToken()
  const headers = { Accept: 'application/json' }
  if (token) headers.Authorization = `Bearer ${token}`

  const response = await fetch(`${API_BASE}/vehicles/${id}`, { headers })
  if (!response.ok) {
    throw new Error('Failed to load vehicle from API')
  }
  const data = await response.json()
  return normalizeVehicle(data?.data || data)
}

const closeDetails = () => {
  showDetailModal.value = false
  selectedBooking.value = null
  selectedVehicle.value = null
  detailError.value = ''
}

const openCancelModal = (booking) => {
  cancelModal.value = {
    visible: true,
    booking
  }
  cancelError.value = ''
}

const closeCancelModal = () => {
  cancelModal.value = {
    visible: false,
    booking: null
  }
  cancelError.value = ''
}

const confirmCancelBooking = async () => {
  const booking = cancelModal.value.booking
  if (!booking?.id) return

  cancelLoading.value = true
  cancelError.value = ''

  try {
    const token = getStoredToken()
    const headers = {
      'Accept': 'application/json',
      'Content-Type': 'application/json'
    }
    if (token) headers.Authorization = `Bearer ${token}`

    const response = await fetch(`${API_BASE}/bookings/${booking.id}`, {
      method: 'PUT',
      headers,
      body: JSON.stringify({ status: 'cancelled' })
    })

    if (!response.ok) {
      const data = await response.json().catch(() => ({}))
      throw new Error(data.message || data.error || t('cancelBookingFailed'))
    }

    // Update the booking in the local list
    bookings.value = bookings.value.map((b) =>
      b.id === booking.id ? { ...b, status: 'cancelled' } : b
    )

    closeCancelModal()
    toast.success(t('bookingCancelled'))
  } catch (err) {
    cancelError.value = err instanceof TypeError ? t('errorNetwork') : err.message || t('cancelBookingFailed')
  } finally {
    cancelLoading.value = false
  }
}

const goHome = () => {
  const role = getStoredUserRole()

  if (role === 'admin') {
    router.push({ name: 'admin-dashboard' })
    return
  }

  if (role === 'shop_owner') {
    router.push({ name: 'dashboard' })
    return
  }

  router.push({ name: 'view_shop' })
}

const handleBack = () => {
  if (window.history.length > 1) {
    router.back()
  } else {
    goHome()
  }
}

const openDetails = async (booking) => {
  selectedBooking.value = booking
  selectedVehicle.value = null
  detailError.value = ''
  detailLoading.value = true

  try {
    const vehicleId = Number(booking?.vehicle_id || 0)
    if (vehicleId) {
      selectedVehicle.value = await fetchVehicleFromApi(vehicleId)
    } else {
      selectedVehicle.value = normalizeVehicle({})
    }
  } catch {
    // Show the booking even if the vehicle details can't be loaded.
    selectedVehicle.value = normalizeVehicle({})
  } finally {
    detailLoading.value = false
    showDetailModal.value = true
  }
}

const detailTitle = computed(() => {
  if (selectedVehicle.value?.name) {
    return selectedVehicle.value.name
  }
  if (selectedVehicle.value?.brand || selectedVehicle.value?.model) {
    return `${selectedVehicle.value.brand || ''} ${selectedVehicle.value.model || ''}`.trim()
  }
  return getBookingVehicleName(selectedBooking.value)
})

const detailDays = computed(() => getBookingDays(selectedBooking.value))

// History: "Created" first, then every status change from the server (status_logs).
const detailHistory = computed(() => {
  const booking = selectedBooking.value
  if (!booking) return []
  const items = [{ id: 'created', label: t('created2'), time: booking.created_at, active: false }]
  const logs = Array.isArray(booking.status_logs) ? booking.status_logs : []
  logs.forEach((log, index) => {
    items.push({
      id: log.id ?? `log-${index}`,
      label: getStatusLabel(log.status),
      time: log.changed_at,
      active: index === logs.length - 1,
    })
  })
  if (logs.length === 0) items[0].active = true
  return items
})

const detailPricePerDay = computed(() => {
  const fromBooking = Number(selectedBooking.value?.daily_rate || 0)
  if (fromBooking > 0) return fromBooking
  const fromVehicle = Number(selectedVehicle.value?.price_per_day || 0)
  if (fromVehicle > 0) return fromVehicle
  const total = Number(selectedBooking.value?.total_price || 0)
  const days = Number(detailDays.value || 1)
  return days > 0 ? total / days : total
})

const detailTotalAmount = computed(() => Number(selectedBooking.value?.total_price || 0))

const getAuthHeaders = () => {
  const token = getStoredToken()
  const headers = {
    Accept: 'application/json',
    'Content-Type': 'application/json'
  }
  if (token) {
    headers.Authorization = `Bearer ${token}`
  }
  return headers
}

const openRatingOverlay = (booking) => {
  overlayRatingValue.value = 0
  overlayComment.value = ''
  overlayError.value = ''
  overlayLoading.value = false
  ratingOverlay.value = {
    visible: true,
    booking
  }
}

const closeRatingOverlay = (markSkip = false) => {
  const bookingId = ratingOverlay.value.booking?.id
  ratingOverlay.value = {
    visible: false,
    booking: null
  }
  overlayRatingValue.value = 0
  overlayComment.value = ''
  overlayError.value = ''
  overlayLoading.value = false
  if (markSkip && bookingId) {
    ratingSkipped[bookingId] = true
  }
}

const maybeShowRatingOverlay = () => {
  if (ratingOverlay.value.visible) return
  const nextBooking = bookings.value.find(
    (b) => isBookingCompleted(b) && !b.rating && !ratingSkipped[b.id]
  )
  if (nextBooking) {
    openRatingOverlay(nextBooking)
  }
}

const handleBookingStatusUpdates = (allBookings) => {
  const previousStatuses = { ...bookingStatusMap.value }
  
  // Find bookings that just changed to completed status
  const newlyCompleted = initialLoadDone.value
    ? allBookings.find((booking) => {
        const prevStatus = previousStatuses[booking.id]
        return (
          !isCompletedStatus(prevStatus) &&
          isCompletedStatus(booking.status) &&
          !booking.rating &&
          !ratingSkipped[booking.id]
        )
      })
    : null

  bookingStatusMap.value = allBookings.reduce((map, booking) => {
    map[booking.id] = booking.status
    return map
  }, {})

  if (!initialLoadDone.value) {
    initialLoadDone.value = true
    // Show rating immediately for already completed bookings that haven't been rated/skipped
    maybeShowRatingOverlay()
    return
  }

  // Show rating when booking status changes TO completed
  if (newlyCompleted) {
    openRatingOverlay(newlyCompleted)
  }
  // Don't keep prompting for other completed bookings
}

const selectOverlayRating = (value) => {
  overlayRatingValue.value = value
  overlayError.value = ''
}

const submitRating = async () => {
  const booking = ratingOverlay.value.booking
  if (!booking?.id) return

  if (!overlayRatingValue.value) {
    overlayError.value = t('chooseStars')
    return
  }

  overlayLoading.value = true
  overlayError.value = ''

  try {
    const response = await fetch(`${API_BASE}/bookings/${booking.id}/rating`, {
      method: 'POST',
      headers: getAuthHeaders(),
      body: JSON.stringify({
        rating: overlayRatingValue.value,
        comment: overlayComment.value || ''
      })
    })

    if (!response.ok) {
      const data = await response.json().catch(() => ({}))
      overlayError.value = data.message || data.error || t('ratingSubmitFailed')
      return
    }

    const data = await response.json()
    markBookingRated(booking, data)
    closeRatingOverlay()
    // Don't call maybeShowRatingOverlay() - rating is optional, don't prompt for more
  } catch (err) {
    overlayError.value = err instanceof TypeError ? t('errorNetwork') : err.message || t('ratingSubmitFailed')
  } finally {
    overlayLoading.value = false
  }
}

const markBookingRated = (booking, ratingData) => {
  if (!booking?.id) return
  ratingSkipped[booking.id] = true
  saveSkippedRatings(ratingSkipped) // Persist to localStorage
  bookings.value = bookings.value.map((b) =>
    b.id === booking.id ? { ...b, rating: ratingData } : b
  )
}


const onCardKeydown = (event, booking) => {
  if (event.target !== event.currentTarget) return
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    openDetails(booking)
  }
}

const skipRating = () => {
  const booking = ratingOverlay.value.booking
  if (!booking?.id) return
  ratingSkipped[booking.id] = true
  saveSkippedRatings(ratingSkipped) // Persist to localStorage
  closeRatingOverlay()
  // Don't call maybeShowRatingOverlay() - stop prompting after skip
}

</script>

<template>
  <MobileCustomerLayout :title="$t('myBookings')" :show-back="false">
  <UserNavbar :show-fallback-message="false" />

  <div class="bookings-page">
    <!-- Back Button -->
    <div class="bookings-back-bar">
      <button class="btn-back-top" type="button" @click="handleBack">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        <span>{{ $t('back') }}</span>
      </button>
    </div>

    <section class="bookings-panel">
      <div class="panel-head">
        <div class="panel-head-text">
          <h1>{{ $t('myBookings') }}</h1>
          <p>{{ $t('viewAndManageYourVehicleRentals') }}</p>
        </div>
      </div>

      <div class="controls-row">
        <div class="tabs-row">
          <button type="button" class="tab-btn" :class="{ active: activeTab === 'all' }" :aria-pressed="activeTab === 'all'" @click="activeTab = 'all'">{{ $t('allBookings') }}</button>
          <button type="button" class="tab-btn" :class="{ active: activeTab === 'pending' }" :aria-pressed="activeTab === 'pending'" @click="activeTab = 'pending'">{{ $t('pending') }}</button>
          <button type="button" class="tab-btn" :class="{ active: activeTab === 'confirmed' }" :aria-pressed="activeTab === 'confirmed'" @click="activeTab = 'confirmed'">{{ $t('confirmed') }}</button>
          <button type="button" class="tab-btn" :class="{ active: activeTab === 'completed' }" :aria-pressed="activeTab === 'completed'" @click="activeTab = 'completed'">{{ $t('completed') }}</button>
          <button type="button" class="tab-btn" :class="{ active: activeTab === 'cancelled' }" :aria-pressed="activeTab === 'cancelled'" @click="activeTab = 'cancelled'">{{ $t('cancelled') }}</button>
        </div>

        <div class="search-row">
          <input
            v-model="searchQuery"
            type="text"
            class="search-input"
:placeholder="$t('customerSearchBookingsPlaceholder')"
            :aria-label="$t('customerSearchBookingsPlaceholder')"
          />
          <button type="button" class="search-btn" :aria-label="$t('search')">
            <svg class="search-icon-svg" viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="11" cy="11" r="7"></circle>
              <line x1="16.65" y1="16.65" x2="21" y2="21"></line>
            </svg>
          </button>
        </div>
      </div>
    </section>

    <section class="booking-list-wrap">
      <div class="booking-list-header">
        <span class="booking-list-title">{{ $t('bookings') }}</span>
        <!-- <button class="bookings-home-btn" type="button" @click="goHome">{{ $t('backToHome') }}</button> -->
      </div>
      <div v-if="loading" class="empty-state">{{ $t('loadingBookings') }}</div>
      <div v-else-if="error" class="empty-state empty-state--error" role="alert">
        <p>{{ error }}</p>
        <button type="button" class="see-more-btn" @click="fetchBookings()">{{ $t('retry') }}</button>
      </div>
      <div v-else-if="filteredBookings.length === 0" class="empty-state">
        <p>{{ $t('noBookingsFound') }}</p>
        <button v-if="bookings.length === 0" type="button" class="see-more-btn" @click="goHome">{{ $t('browseVehicles') }}</button>
      </div>
      <template v-else>
      <article
        v-for="booking in displayedBookings"
        :key="booking.id"
        class="booking-card"
        role="button"
        tabindex="0"
        :aria-label="$t('viewBookingDetails', { name: getBookingVehicleName(booking) })"
        @click="openDetails(booking)"
        @keydown="onCardKeydown($event, booking)"
      >
        <div class="booking-image">
          <img :src="getBookingImage(booking)" :alt="getBookingVehicleName(booking)" class="vehicle-img" @error="onImageError" />
        </div>


        <div class="booking-info">
          <div class="booking-header">
            <h3 class="vehicle-name">{{ getBookingVehicleName(booking) }}</h3>
            <div class="card-top-right">
              <span :class="['status-pill', getStatusClass(booking.status)]">{{ getStatusLabel(booking.status) }}</span>
              
              <div class="card-menu-container" @click.stop @keydown.stop>
                <button
                  type="button"
                  class="menu-trigger"
                  :aria-label="$t('bookingActions')"
                  :aria-expanded="activeMenuId === booking.id"
                  @click.stop="toggleMenu($event, booking.id)"
                >
                  <i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
                </button>
                <div v-if="activeMenuId === booking.id" class="menu-dropdown">
                  <button type="button" class="menu-item" @click="closeAllMenus(); openDetails(booking)">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i>{{ $t('viewDetails') }}</button>
                  <button
                    v-if="booking.status === 'pending' || booking.status === 'confirmed'"
                    type="button"
                    class="menu-item danger"
                    @click="closeAllMenus(); openCancelModal(booking)"
                  >
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>{{ $t('cancelBooking') }}</button>
                  <button
                    v-if="isBookingCompleted(booking) && !booking.rating"
                    type="button"
                    class="menu-item"
                    @click="closeAllMenus(); openRatingOverlay(booking)"
                  >
                    <i class="fa-solid fa-star" aria-hidden="true"></i>{{ $t('rateVehicle') }}</button>
                </div>
              </div>
            </div>
          </div>

          <p><span class="meta-label">{{ $t('bookingId4') }}</span> {{ booking.booking_code }}</p>
          <p v-if="booking.shop_name"><span class="meta-label">{{ $t('shop3') }}</span> {{ booking.shop_name }}</p>
          <p>
            <span class="meta-label">{{ $t('date2') }}</span>
            {{ formatRange(booking) }}
            ({{ $t('dayCount', getBookingDays(booking)) }})
          </p>
          <p>
            <span class="meta-label">{{ $t('payment') }}</span>
            <span class="payment-pill" :class="getPaymentStatusClass(booking.payment_status)">
              {{ getPaymentStatusLabel(booking.payment_status, booking.payment_method) }}
            </span>
          </p>
        </div>

        <div class="booking-price">
          <span class="price-value">{{ formatCurrency(booking.total_price) }}</span>
          <div v-if="booking.rating" class="rating-stars-right" :aria-label="$t('ratedNOutOf5', { n: booking.rating.rating })">
            <span
              v-for="star in ratingStars"
              :key="`history-star-${booking.id}-${star}`"
              class="rating-star"
              :class="{ filled: booking.rating.rating >= star }"
            >
              ★
            </span>
          </div>
        </div>
      </article>

      <div class="see-more-container">
        <button v-if="hasMoreBookings" class="see-more-btn" type="button" @click="showMore">
          {{ $t('seeMoreCount', { count: filteredBookings.length - visibleCount }) }}
        </button>
        <button v-else-if="visibleCount > 4" class="see-more-btn" type="button" @click="showLess">{{ $t('showLess') }}</button>
      </div>
      </template>
    </section>

    <div v-if="showDetailModal" class="detail-overlay" @click.self="closeDetails">
      <div class="detail-modal" role="dialog" aria-modal="true" :aria-label="detailTitle">
        <button class="detail-close" type="button" @click="closeDetails" :aria-label="$t('close')">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <line x1="6" y1="6" x2="18" y2="18"></line>
            <line x1="18" y1="6" x2="6" y2="18"></line>
          </svg>
        </button>


        <div v-if="detailError" class="detail-state detail-error">{{ detailError }}</div>
        <div v-else-if="selectedVehicle" class="detail-content detail-grid-layout">
          <div class="detail-left">
            <div class="detail-image-wrap detail-image-main">
              <img
                class="detail-image"
                :src="getBookingImage(selectedBooking)"
                :alt="detailTitle"
                @error="onImageError"
              />
            </div>
            
            <div class="history-section">
              <h3 class="history-title">
                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>{{ $t('bookingHistory') }}</h3>
              <div class="history-timeline">
                <div v-for="item in detailHistory" :key="item.id" class="history-item">
                  <div class="history-dot" :class="{ active: item.active }"></div>
                  <div class="history-content">
                    <span class="history-status">{{ item.label }}</span>
                    <span class="history-time">{{ formatDateTime(item.time) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="detail-rating-row" v-if="selectedBooking?.rating?.rating">
              <span class="detail-rating-label">{{ $t('rating') }}</span>
              <strong>{{ Number(selectedBooking.rating.rating).toFixed(1) }}</strong>
              <div class="detail-rating-stars" aria-hidden="true">
                <span
                  v-for="star in 5"
                  :key="`rating-${star}`"
                  :class="{ filled: star <= Math.round(selectedBooking.rating.rating) }"
                >★</span>
              </div>
            </div>
          </div>

          <div class="detail-right">
            <div class="detail-title-row">
              <div>
                <h2>{{ detailTitle }}</h2>
                <p class="detail-booking-code">{{ selectedBooking?.booking_code || `#${selectedBooking?.id || ''}` }}</p>
              </div>
              <span class="detail-status-badge" :class="getStatusClass(selectedBooking?.status)">
                {{ getStatusLabel(selectedBooking?.status) }}
              </span>
            </div>

            <div class="detail-price-row">
              <div class="detail-total-box">
                <span>{{ $t('total3') }}</span>
                <strong>{{ formatCurrency(detailTotalAmount) }}</strong>
              </div>
              <div>
                <p class="detail-price-label">{{ $t('pricePerDay2') }}</p>
                <strong class="detail-price">{{ formatCurrency(detailPricePerDay) }}</strong>
                <span class="detail-price-suffix">{{ $t('usd') }}</span>
              </div>
            </div>

            <div class="detail-section detail-section--compact">
              <div class="detail-row"><span>{{ $t('status') }}</span><strong>{{ getStatusLabel(selectedBooking?.status) }}</strong></div>
              <div class="detail-row"><span>{{ $t('shop') }}</span><strong>{{ selectedBooking?.shop_name || '—' }}</strong></div>
              <div class="detail-row"><span>{{ $t('rentalDate') }}</span><strong>{{ formatRange(selectedBooking) }}</strong></div>
              <div class="detail-row"><span>{{ $t('duration') }}</span><strong>{{ $t('dayCount', detailDays) }}</strong></div>
              <div class="detail-row"><span>{{ $t('payment') }}</span><strong>{{ getPaymentStatusLabel(selectedBooking?.payment_status, selectedBooking?.payment_method) }}</strong></div>
              <div v-if="selectedBooking?.contact_phone" class="detail-row"><span>{{ $t('phoneNumber3') }}</span><strong>{{ selectedBooking.contact_phone }}</strong></div>
            </div>


            <div class="detail-section detail-section--full">
              <div class="detail-grid detail-grid--info">
                <div class="detail-item detail-item--info">
                  <span>{{ $t('type') }}</span>
                  <strong>{{ selectedVehicle.category || '—' }}</strong>
                </div>
                <div class="detail-item detail-item--info">
                  <span>{{ $t('brand') }}</span>
                  <strong>{{ selectedVehicle.brand || '—' }}</strong>
                </div>
                <div class="detail-item detail-item--info">
                  <span>{{ $t('fuel') }}</span>
                  <strong>{{ selectedVehicle.fuel_type || '—' }}</strong>
                </div>
                <div class="detail-item detail-item--info">
                  <span>{{ $t('transmission') }}</span>
                  <strong>{{ selectedVehicle.transmission || '—' }}</strong>
                </div>
                <div class="detail-item detail-item--info">
                  <span>{{ $t('plate') }}</span>
                  <strong>{{ selectedVehicle.plate || selectedVehicle.plate_number || '—' }}</strong>
                </div>
                <div class="detail-item detail-item--info">
                  <span>{{ $t('status') }}</span>
                  <strong>{{ selectedVehicle.status || '—' }}</strong>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>


    <div
      v-if="ratingOverlay.visible && isBookingCompleted(ratingOverlay.booking)"
      class="rating-overlay-backdrop"
      role="dialog"
      aria-modal="true"
:aria-label="$t('rateYourExperience')"
      @click.self="skipRating"
    >
    <div class="rating-alert-card">
      <div class="rating-alert-hero">
        <div class="rating-alert-icon">
          <i class="fa-solid fa-star" aria-hidden="true"></i>
        </div>
      </div>
      <p class="rating-alert-title">{{ $t('rateYourExperience') }}</p>
      <p class="rating-alert-subtitle">
        {{ $t('rentalFinished', { name: getBookingVehicleName(ratingOverlay.booking) }) }}
      </p>
      <div class="rating-alert-stars">
        <button
          v-for="star in ratingStars"
          :key="`overlay-${star}`"
          type="button"
          :class="{ active: overlayRatingValue >= star }"
          :aria-label="$t('rateNStars', star)"
          :aria-pressed="overlayRatingValue === star"
          @click="selectOverlayRating(star)"
        >
          ★
        </button>
      </div>
      <textarea
        v-model="overlayComment"
        class="rating-alert-comment"
        rows="3"
:placeholder="$t('ratingCommentPlaceholder')"
      ></textarea>
      <div class="rating-alert-actions">
        <button
          type="button"
          class="rating-alert-submit"
          :disabled="overlayLoading"
          @click="submitRating"
        >
          {{ overlayLoading ? $t('submitting') : $t('submit') }}
        </button>
        <button type="button" class="rating-alert-skip" @click="skipRating">{{ $t('noThanks') }}</button>
      </div>
      <p v-if="overlayError" class="rating-alert-error">{{ overlayError }}</p>
    </div>
  </div>


  <!-- Cancel Booking Modal -->
  <div v-if="cancelModal.visible" class="cancel-modal-backdrop" @click.self="closeCancelModal">
    <div class="cancel-modal-card" role="dialog" aria-modal="true" :aria-label="$t('cancelBooking')">
      <div class="cancel-modal-header">
        <h2>{{ $t('cancelBooking') }}</h2>
        <button type="button" class="cancel-modal-close" :aria-label="$t('close')" @click="closeCancelModal">
          &times;
        </button>
      </div>
      <div class="cancel-modal-body">
        <p>{{ $t('areYouSureYouWantToCancelThisBooking') }}</p>
        <div class="cancel-modal-details">
          <p><strong>{{ $t('vehicle4') }}</strong> {{ getBookingVehicleName(cancelModal.booking) }}</p>
          <p><strong>{{ $t('bookingId4') }}</strong> {{ cancelModal.booking?.booking_code }}</p>
          <p><strong>{{ $t('date2') }}</strong> {{ formatRange(cancelModal.booking) }}</p>
          <p><strong>{{ $t('total2') }}</strong> {{ formatCurrency(cancelModal.booking?.total_price) }}</p>
        </div>
        <p class="cancel-warning">{{ $t('noteCancellationMayBeSubjectToTheShopSRefundPolicy') }}</p>
        <p v-if="cancelError" class="cancel-error">{{ cancelError }}</p>
      </div>
      <div class="cancel-modal-actions">
        <button type="button" class="cancel-modal-cancel" @click="closeCancelModal">{{ $t('keepBooking') }}</button>
        <button 
          type="button" 
          class="cancel-modal-confirm" 
          :disabled="cancelLoading"
          @click="confirmCancelBooking"
        >
          {{ cancelLoading ? $t('cancellingBooking') : $t('yesCancelBooking') }}
        </button>
      </div>
    </div>
  </div>
  
  <CommonFooter />
  </MobileCustomerLayout>
</template>
