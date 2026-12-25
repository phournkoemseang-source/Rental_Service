<script setup>
import { localDate, term } from '@/utils/localize'
// Neutral placeholder for vehicles without a photo (or whose photo fails to load).
const VEHICLE_PLACEHOLDER =
  'data:image/svg+xml;utf8,' +
  encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 110"><rect width="160" height="110" fill="#f1f2f4"/><path d="M48 68h64l-8-18a6 6 0 0 0-5.5-4h-37a6 6 0 0 0-5.5 4z" fill="#c3c6cd"/><circle cx="60" cy="72" r="7" fill="#858a96"/><circle cx="100" cy="72" r="7" fill="#858a96"/></svg>')
const useVehiclePlaceholder = (event) => {
  if (event?.target && event.target.src !== VEHICLE_PLACEHOLDER) event.target.src = VEHICLE_PLACEHOLDER
}
import { API_BASE } from '@/services/apiBase'
import { computed, ref, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import '../../css/Booking.css'

const emit = defineEmits(['changed'])
const { t } = useI18n()
const toast = useToast()

const props = defineProps({
  initialTab: { type: String, default: 'all' },
})
const BOOKING_TABS = ['all', 'pending', 'confirmed', 'completed', 'cancelled']
const activeTab = ref(BOOKING_TABS.includes(props.initialTab) ? props.initialTab : 'all')
const searchQuery = ref('')
const visibleCount = ref(4)
const bookings = ref([])
const loading = ref(true)
const error = ref(null)
const processing = ref(false)
// One confirmation dialog for every status change: accept / reject / complete / cancel
const confirmationModal = ref({
  visible: false,
  booking: null,
  action: ''
})
const showDetailModal = ref(false)
const selectedBookingDetail = ref(null)

const buildVehicleName = (booking) => {
  const explicitName = booking?.vehicle_name ? String(booking.vehicle_name).trim() : ''
  if (explicitName) {
    return explicitName
  }

  const fallbackParts = [
    booking?.vehicle?.name,
    booking?.vehicle?.brand,
    booking?.vehicle?.model
  ]
    .filter((part) => part && String(part).trim())
    .map((part) => String(part).trim())

  if (fallbackParts.length) {
    return fallbackParts.join(' ')
  }

  return 'N/A'
}

const buildVehicleImageUrl = (booking) => {
  return (
    booking?.image ||
    booking?.vehicle_image ||
    booking?.vehicle?.image_url_full ||
    booking?.vehicle?.image_url ||
    booking?.vehicle?.img_url ||
    ''
  )
}

const getStoredToken = () => localStorage.getItem('auth_token') || localStorage.getItem('token') || ''

// Local YYYY-MM-DD (no UTC shift) of start_date + N days
const addDaysKey = (dateStr, days) => {
  if (!dateStr) return null
  const [y, m, d] = String(dateStr).slice(0, 10).split('-').map(Number)
  if (!y || !m || !d) return null
  const date = new Date(y, m - 1, d + Number(days || 0))
  const mm = String(date.getMonth() + 1).padStart(2, '0')
  const dd = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${mm}-${dd}`
}

const fetchShopBookings = async ({ silent = false } = {}) => {
  if (!silent) loading.value = true
  error.value = null
  try {
    const token = getStoredToken()
    const headers = { Accept: 'application/json' }
    if (token) headers.Authorization = `Bearer ${token}`

    const response = await fetch(`${API_BASE}/shop-bookings`, { headers })

    if (!response.ok) {
      const errorData = await response.json().catch(() => ({}))
      const errorMsg = errorData.message || errorData.error || `HTTP error! status: ${response.status}`
      throw new Error(errorMsg)
    }

    const data = await response.json()
    const allBookings = Array.isArray(data) ? data : (data.data || [])

    bookings.value = allBookings.map((booking) => {
      const payment = booking.payment || {}
      const vehicleData = booking.vehicle_details || booking.vehicle || null
      const totalDays = Math.max(1, Number(booking.total_days) || 1)

      return {
        id: booking.id,
        vehicle_id: booking.vehicle_id,
        vehicle_name: buildVehicleName(booking),
        booking_code: booking.booking_code || `#${booking.id}`,
        shop_name: booking.shop?.name || booking.shop_name || 'N/A',
        shop_image: booking.shop?.img_url_full || booking.shop?.img_url || booking.shop_image || '',
        start_date: booking.start_date,
        // Return date = pick-up date + total_days (same rule as the backend)
        end_date: booking.end_date || addDaysKey(booking.start_date, totalDays),
        total_price: booking.total_price,
        status: booking.status,
        image: buildVehicleImageUrl(booking),
        total_days: totalDays,
        daily_rate: booking.daily_rate,
        created_at: booking.created_at || null,
        customer_name: booking.customer_name || booking.user?.name || 'N/A',
        customer_email: booking.customer_email || booking.user?.email || 'N/A',
        customer_phone: booking.customer_phone || booking.user?.phone || 'N/A',
        vehicle_details: vehicleData,
        shop_details: booking.shop || null,
        user_details: booking.user || null,
        payment_status: payment.status || payment.payment_status || booking.payment_status || 'pending',
        payment_method: payment.method || payment.payment_method || payment.payment_type || booking.payment_method || 'N/A',
        paid_at: payment.paid_at || payment.payment_date || null,
        transaction_id: payment.transaction_id || booking.transaction_id || null,
      }
    })
  } catch (e) {
    error.value = e.message || t('unableToLoadBookings')
    console.error('Error fetching shop bookings:', e)
  } finally {
    loading.value = false
  }
}

// Returns '' on success, otherwise the error message (the list is left untouched)
const updateBookingStatus = async (bookingId, newStatus, extra = {}) => {
  processing.value = true
  try {
    const token = getStoredToken()
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    }
    if (token) headers.Authorization = `Bearer ${token}`

    const response = await fetch(`${API_BASE}/bookings/${bookingId}`, {
      method: 'PUT',
      headers,
      body: JSON.stringify({ status: newStatus, ...extra })
    })

    if (!response.ok) {
      const data = await response.json().catch(() => ({}))
      return data.message || data.error || t('failedToUpdateBooking')
    }

    await fetchShopBookings({ silent: true })
    emit('changed')
    return ''
  } catch (e) {
    console.error('Error updating booking:', e)
    return e.message || t('failedToUpdateBooking')
  } finally {
    processing.value = false
  }
}

const ACTIONS = {
  accept: { status: 'confirmed', title: 'confirmAcceptTitle', message: 'confirmAcceptMessage', button: 'yesAcceptBooking', success: 'bookingAcceptedSuccess', tone: 'success' },
  reject: { status: 'cancelled', title: 'confirmRejectTitle', message: 'confirmRejectMessage', button: 'yesRejectBooking', success: 'bookingRejectedSuccess', tone: 'danger' },
  complete: { status: 'completed', title: 'completeThisBooking', message: 'confirmCompleteMessage', button: 'yesCompleteBooking', success: 'bookingCompletedSuccess', tone: 'success' },
  cancel: { status: 'cancelled', title: 'cancelBooking', message: 'confirmCancelMessage', button: 'yesCancelBooking', success: 'bookingCancelledSuccess', tone: 'danger' },
  markPaid: { title: 'confirmMarkPaidTitle', message: 'confirmMarkPaidMessage', button: 'yesMarkPaid', success: 'markedPaidSuccess', tone: 'success' },
}

const isPaid = (booking) => String(booking?.payment_status || '').toLowerCase() === 'paid'

// The shop confirms the money arrived (QR transfer or cash at pick-up).
// POST /payments updates the booking's payment, or creates one for cash bookings.
const markBookingPaid = async (booking) => {
  processing.value = true
  try {
    const token = getStoredToken()
    const headers = { 'Content-Type': 'application/json', Accept: 'application/json' }
    if (token) headers.Authorization = `Bearer ${token}`

    const method = booking.payment_method && booking.payment_method !== 'N/A' ? booking.payment_method : 'cash'
    const response = await fetch(`${API_BASE}/payments`, {
      method: 'POST',
      headers,
      body: JSON.stringify({
        booking_id: booking.id,
        transaction_id: booking.transaction_id || `PAY-${booking.id}`,
        amount: Number(booking.total_price || 0),
        payment_method: method,
        payment_status: 'paid',
        paid_at: new Date().toISOString(),
      }),
    })

    if (!response.ok) {
      const data = await response.json().catch(() => ({}))
      return data.message || data.error || t('failedToMarkPaid')
    }

    await fetchShopBookings({ silent: true })
    emit('changed')
    return ''
  } catch (e) {
    console.error('Error marking payment as paid:', e)
    return e.message || t('failedToMarkPaid')
  } finally {
    processing.value = false
  }
}
const currentAction = computed(() => ACTIONS[confirmationModal.value.action] || ACTIONS.accept)

const openBookingConfirmation = (booking, action) => {
  confirmationModal.value = {
    visible: true,
    booking,
    action
  }
}

const closeBookingConfirmation = () => {
  if (processing.value) return
  confirmationModal.value = {
    visible: false,
    booking: null,
    action: ''
  }
}

const confirmBookingAction = async () => {
  const { booking, action } = confirmationModal.value
  const config = ACTIONS[action]
  if (!booking?.id || !config) return

  const errorMessage = action === 'markPaid'
    ? await markBookingPaid(booking)
    : await updateBookingStatus(booking.id, config.status)
  if (!errorMessage) {
    confirmationModal.value = { visible: false, booking: null, action: '' }
    toast.success(t(config.success))
  } else {
    toast.error(errorMessage)
  }
}

const openBookingDetails = (booking) => {
  selectedBookingDetail.value = booking
  showDetailModal.value = true
}

const closeBookingDetails = () => {
  showDetailModal.value = false
  selectedBookingDetail.value = null
}

const detailVehicleData = computed(() => {
  const v = selectedBookingDetail.value
  if (!v) return {}
  // Try multiple sources for vehicle data
  return v.vehicle_details || v.vehicle || v.vehicle_id ? {
    brand: v.vehicle_details?.brand || v.vehicle?.brand || v.brand || v.vehicle_name?.split(' ')[0] || 'N/A',
    fuel_type: v.vehicle_details?.fuel_type || v.vehicle?.fuel_type || v.fuel_type || 'N/A',
    transmission: v.vehicle_details?.transmission || v.vehicle?.transmission || v.transmission || 'N/A',
    plate: v.vehicle_details?.plate || v.vehicle?.plate || v.vehicle_details?.plate_number || v.vehicle?.plate_number || v.plate_number || 'N/A',
    status: v.vehicle_details?.status || v.vehicle?.status || v.status || 'N/A',
    name: v.vehicle_details?.name || v.vehicle?.name || v.vehicle_name || 'N/A',
    model: v.vehicle_details?.model || v.vehicle?.model || v.model || 'N/A',
    total_vehicles: v.vehicle_details?.total_vehicles || v.vehicle?.total_vehicles || v.total_vehicles,
    rider_details: v.vehicle_details?.rider_details || v.vehicle?.rider_details || v.rider_details,
    insurance_fee: v.vehicle_details?.insurance_fee || v.vehicle?.insurance_fee || v.insurance_fee,
    taxes_fee: v.vehicle_details?.taxes_fee || v.vehicle?.taxes_fee || v.taxes_fee,
  } : {}
})
const detailCustomerData = computed(() => selectedBookingDetail.value?.user_details || {})
const detailShopData = computed(() => selectedBookingDetail.value?.shop_details || {})
const detailDaysCount = computed(() => Number(selectedBookingDetail.value?.total_days) || 0)
const detailPricePerDay = computed(() => {
  const booking = selectedBookingDetail.value
  if (!booking) return 0
  if (booking.daily_rate) return Number(booking.daily_rate)
  const total = Number(booking.total_price || 0)
  const days = detailDaysCount.value || 1
  return days > 0 ? total / days : total
})
const detailTotalAmount = computed(() => Number(selectedBookingDetail.value?.total_price || 0))
const detailStatusText = computed(() => getStatusLabel(selectedBookingDetail.value?.status))
const detailBookingCode = computed(() => selectedBookingDetail.value?.booking_code || `BK-${selectedBookingDetail.value?.id || ''}`)
onMounted(() => {
  fetchShopBookings()
})

const filteredBookings = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()

  return bookings.value.filter((b) => {
    const statusMatch = activeTab.value === 'all' || b.status === activeTab.value
    if (!statusMatch) return false

    if (!q) return true

    const haystack = [
      b.vehicle_name,
      b.booking_code,
      b.shop_name,
      b.status,
      b.customer_name,
      formatDate(b.start_date),
      formatDate(b.end_date),
    ]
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
  const map = {
    pending: 'status-pending',
    confirmed: 'status-confirmed',
    completed: 'status-completed',
    cancelled: 'status-cancelled',
  }
  return map[status?.toLowerCase()] || 'status-pending'
}

const getStatusLabel = (status) => {
  const keys = ['pending', 'confirmed', 'completed', 'cancelled']
  const key = String(status || '').toLowerCase()
  return keys.includes(key) ? t(key) : t('pending')
}

const getPaymentStatusClass = (status) => {
  const map = {
    pending: 'payment-pending',
    paid: 'payment-paid',
    failed: 'payment-failed',
    refunded: 'payment-refunded',
  }
  return map[status?.toLowerCase()] || 'payment-pending'
}

const getPaymentStatusLabel = (status, method) => {
  const key = String(status || '').toLowerCase()
  if (key === 'paid') return t('statusPaid')
  if (key === 'failed') return t('statusFailed')
  if (key === 'refunded') return t('refunded')
  // The customer sent a QR transfer that the shop has not checked yet.
  if (String(method || '').toLowerCase() === 'qr') return t('paymentAwaitingCheck')
  return t('unpaid')
}

const formatDate = (dateStr) => {
  if (!dateStr) return 'N/A'
  const d = new Date(dateStr)
  return localDate(d, { year: 'numeric', month: 'short', day: 'numeric' })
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

const formatDays = (days) => t('daysCount', Number(days) || 0)
</script>

<template>
  <div class="bookings-page">
    <section class="bookings-panel">
      <div class="controls-row">
        <div class="tabs-row">
          <button class="tab-btn" :class="{ active: activeTab === 'all' }" @click="activeTab = 'all'">{{ $t('allBookings') }}</button>
          <button class="tab-btn" :class="{ active: activeTab === 'pending' }" @click="activeTab = 'pending'">{{ $t('pending') }}</button>
          <button class="tab-btn" :class="{ active: activeTab === 'confirmed' }" @click="activeTab = 'confirmed'">{{ $t('confirmed') }}</button>
          <button class="tab-btn" :class="{ active: activeTab === 'completed' }" @click="activeTab = 'completed'">{{ $t('completed') }}</button>
          <button class="tab-btn" :class="{ active: activeTab === 'cancelled' }" @click="activeTab = 'cancelled'">{{ $t('cancelled') }}</button>
        </div>

        <div class="search-row">
          <input
            v-model="searchQuery"
            type="text"
            class="search-input"
            :placeholder="t('searchBookingsPlaceholder')"
            :aria-label="t('searchBookingsPlaceholder')"
          />
          <button type="button" class="search-btn" :aria-label="t('search')">
            <svg class="search-icon-svg" viewBox="0 0 24 24" aria-hidden="true">
              <circle cx="11" cy="11" r="7"></circle>
              <line x1="16.65" y1="16.65" x2="21" y2="21"></line>
            </svg>
          </button>
        </div>
      </div>
    </section>

    <section class="booking-list-wrap">
      <div v-if="loading" class="empty-state">{{ $t('loadingBookings') }}</div>
      <div v-else-if="error && bookings.length === 0" class="empty-state">
        {{ error }}
        <button type="button" class="see-more-btn" @click="fetchShopBookings()">{{ $t('retry') }}</button>
      </div>
      <div v-else-if="filteredBookings.length === 0" class="empty-state">{{ $t('noBookingsFound') }}</div>

      <article v-for="booking in displayedBookings" :key="booking.id" class="booking-card">
        <div class="booking-image">
          <img :src="booking.image || VEHICLE_PLACEHOLDER" :alt="booking.vehicle_name" class="vehicle-img" @error="useVehiclePlaceholder" />
        </div>

        <div class="booking-info">
          <div class="booking-header">
            <h3 class="vehicle-name">{{ booking.vehicle_name }}</h3>
            <span :class="['status-pill', getStatusClass(booking.status)]">{{ getStatusLabel(booking.status) }}</span>
          </div>

          <p><span class="meta-label">{{ $t('bookingId4') }}</span> {{ booking.booking_code || 'N/A' }}</p>
          <p><span class="meta-label">{{ $t('customer4') }}</span> {{ booking.customer_name || 'N/A' }}</p>
          <p><span class="meta-label">{{ $t('contact2') }}</span> {{ booking.customer_phone || booking.customer_email || 'N/A' }}</p>
          <p>
            <span class="meta-label">{{ $t('date2') }}</span>
            {{ $t('dateRange', { start: formatDate(booking.start_date), end: formatDate(booking.end_date) }) }}
            ({{ formatDays(booking.total_days) }})
          </p>
          <p>
            <span class="meta-label">{{ $t('payment') }}</span>
            <span :class="['payment-status', getPaymentStatusClass(booking.payment_status)]">
              {{ getPaymentStatusLabel(booking.payment_status, booking.payment_method) }}
            </span>
          </p>

          <div class="action-buttons">
            <template v-if="booking.status === 'pending'">
              <button
                type="button"
                class="action-btn btn-view"
                @click="openBookingDetails(booking)"
              >
                <i class="fa-solid fa-file-lines"></i>{{ $t('view') }}</button>
              <button
                type="button"
                class="action-btn btn-green"
                @click="openBookingConfirmation(booking, 'accept')"
                :disabled="processing"
              >
                <i class="fa-solid fa-check"></i>{{ $t('accept') }}</button>
              <button
                type="button"
                class="action-btn btn-red"
                @click="openBookingConfirmation(booking, 'reject')"
                :disabled="processing"
              >
                <i class="fa-solid fa-xmark"></i>{{ $t('reject') }}</button>
            </template>
            <template v-else-if="booking.status === 'confirmed'">
              <button
                type="button"
                class="action-btn btn-gold"
                @click="openBookingDetails(booking)"
              >
                <i class="fa-solid fa-file-lines"></i>{{ $t('view') }}</button>
              <button
                type="button"
                class="action-btn btn-complete"
                @click="openBookingConfirmation(booking, 'complete')"
                :disabled="processing"
              >
                <i class="fa-solid fa-flag-checkered"></i>{{ $t('complete') }}</button>
              <button
                v-if="!isPaid(booking)"
                type="button"
                class="action-btn btn-green"
                @click="openBookingConfirmation(booking, 'markPaid')"
                :disabled="processing"
              >
                <i class="fa-solid fa-money-bill-wave"></i>{{ $t('markAsPaid') }}</button>
              <button
                type="button"
                class="action-btn btn-red"
                @click="openBookingConfirmation(booking, 'cancel')"
                :disabled="processing"
              >
                <i class="fa-solid fa-ban"></i>{{ $t('cancelBooking') }}</button>
            </template>
            <template v-else-if="booking.status === 'completed'">
              <button
                type="button"
                class="action-btn btn-view"
                @click="openBookingDetails(booking)"
              >
                <i class="fa-solid fa-file-lines"></i>{{ $t('view') }}</button>
              <button
                v-if="!isPaid(booking)"
                type="button"
                class="action-btn btn-green"
                @click="openBookingConfirmation(booking, 'markPaid')"
                :disabled="processing"
              >
                <i class="fa-solid fa-money-bill-wave"></i>{{ $t('markAsPaid') }}</button>
            </template>
            <template v-else-if="booking.status === 'cancelled'">
              <button
                type="button"
                class="action-btn btn-view"
                @click="openBookingDetails(booking)"
              >
                <i class="fa-solid fa-file-lines"></i>{{ $t('view') }}</button>
            </template>
          </div>
        </div>

        <div class="booking-price">
          <span class="price-value">{{ formatCurrency(booking.total_price) }}</span>
        </div>
      </article>
      
      <div class="see-more-container">
        <button v-if="hasMoreBookings" class="see-more-btn" type="button" @click="showMore">
          {{ $t('seeMoreCount', { count: filteredBookings.length - visibleCount }) }}
        </button>
        <button v-else-if="visibleCount > 4" class="see-more-btn" type="button" @click="showLess">{{ $t('showLess') }}</button>
      </div>
    </section>

    <div
      v-if="confirmationModal.visible"
      class="confirm-modal-backdrop"
      role="dialog"
      aria-modal="true"
      @click.self="closeBookingConfirmation"
    >
      <div class="confirm-modal-card">
        <div class="confirm-modal-header">
          <h2>{{ $t(currentAction.title) }}</h2>
        </div>
        <div class="confirm-modal-body">
          <p>{{ $t(currentAction.message, { vehicle: confirmationModal.booking?.vehicle_name || '—', customer: confirmationModal.booking?.customer_name || '—' }) }}</p>
          <p class="confirm-modal-period">
            {{ $t('dateRange', { start: formatDate(confirmationModal.booking?.start_date), end: formatDate(confirmationModal.booking?.end_date) }) }}
            ({{ formatDays(confirmationModal.booking?.total_days) }})
          </p>
          <p class="confirm-modal-detail">
            <span>{{ $t('total2') }}</span>
            {{ formatCurrency(confirmationModal.booking?.total_price || 0) }}
          </p>
          <p v-if="!['accept', 'markPaid'].includes(confirmationModal.action)" class="confirm-modal-note">{{ $t('actionCannotBeUndone') }}</p>
        </div>
        <div class="confirm-modal-actions">
          <button type="button" class="confirm-cancel-btn" :disabled="processing" @click="closeBookingConfirmation">{{ $t('goBack') }}</button>
          <button
            type="button"
            class="confirm-submit-btn"
            :class="{ reject: currentAction.tone === 'danger' }"
            :disabled="processing"
            @click="confirmBookingAction"
          >
            {{ processing ? $t('processing') : $t(currentAction.button) }}
          </button>
        </div>
      </div>
    </div>
    <div
      v-if="showDetailModal"
      class="booking-detail-backdrop"
      @click.self="closeBookingDetails"
    >
      <div class="booking-detail-card">
        <button
          type="button"
          class="booking-detail-close"
:aria-label="t('close')"
          @click="closeBookingDetails"
        >
          <span aria-hidden="true">&times;</span>
        </button>
        <div class="booking-detail-header">
          <div>
            <h3>{{ selectedBookingDetail?.vehicle_name || $t('bookingDetail') }}</h3>
            <p class="booking-detail-code">{{ detailBookingCode }}</p>
          </div>
          <span :class="['status-pill', getStatusClass(selectedBookingDetail?.status)]">
            {{ detailStatusText }}
          </span>
        </div>

        <div class="booking-detail-highlight">
          <div class="highlight-chip">
            <div class="chip-icon" aria-hidden="true"><i class="fa-regular fa-calendar"></i></div>
            <div>
              <span>{{ $t('pickupDate') }}</span>
              <strong>{{ formatDate(selectedBookingDetail?.start_date) }}</strong>
            </div>
          </div>
          <div class="highlight-chip neon">
            <div class="chip-icon" aria-hidden="true"><i class="fa-solid fa-circle-info"></i></div>
            <div>
              <span>{{ $t('currentStatus') }}</span>
              <strong>{{ detailStatusText }}</strong>
            </div>
          </div>
        </div>

        <div class="booking-detail-cards">
          <div class="detail-card">
          <div class="detail-card-row">
            <span>{{ $t('duration') }}</span>
            <strong>{{ formatDays(detailDaysCount) }}</strong>
            </div>
            <div class="detail-card-row">
              <span>{{ $t('dailyRate') }}</span>
              <strong>{{ formatCurrency(detailPricePerDay) }}</strong>
            </div>
            <div class="detail-card-row">
              <span>{{ $t('total3') }}</span>
              <strong>{{ formatCurrency(detailTotalAmount) }}</strong>
            </div>
          </div>
          <div class="detail-card detail-card--info">
            <div class="detail-card-row">
              <span>{{ $t('shop') }}</span>
              <strong>{{ selectedBookingDetail?.shop_name || detailShopData?.name || 'N/A' }}</strong>
            </div>
            <div class="detail-card-row">
              <span>{{ $t('customer') }}</span>
              <strong>{{ detailCustomerData?.name || selectedBookingDetail?.customer_name || 'N/A' }}</strong>
            </div>
            <div class="detail-card-row">
              <span>{{ $t('contact') }}</span>
              <strong>
                {{ selectedBookingDetail?.customer_phone || selectedBookingDetail?.customer_email || detailCustomerData?.phone || 'N/A' }}
              </strong>
            </div>
          </div>
        </div>

        <div class="booking-detail-vehicle">
          <h4>{{ $t('vehicleSpecs') }}</h4>
          <div class="booking-detail-specs">
            <span>{{ $t('name3') }}<strong>{{ detailVehicleData?.name || 'N/A' }}</strong></span>
            <span>{{ $t('brand2') }}<strong>{{ detailVehicleData?.brand || 'N/A' }}</strong></span>
            <span>{{ $t('fuel2') }}<strong>{{ term(detailVehicleData?.fuel_type) || 'N/A' }}</strong></span>
            <span>{{ $t('transmission2') }}<strong>{{ term(detailVehicleData?.transmission) || 'N/A' }}</strong></span>
            <span>{{ $t('plate2') }}<strong>{{ detailVehicleData?.plate || 'N/A' }}</strong></span>
            <span>{{ $t('status3') }}<strong>{{ term(detailVehicleData?.status) || 'N/A' }}</strong></span>
            <span v-if="detailVehicleData?.total_vehicles">{{ $t('total2') }}<strong>{{ detailVehicleData.total_vehicles }}</strong></span>
            <span v-if="detailVehicleData?.rider_details">{{ $t('rider') }}<strong>{{ detailVehicleData.rider_details }}</strong></span>
            <span v-if="detailVehicleData?.insurance_fee">{{ $t('insurance2') }}<strong>${{ detailVehicleData.insurance_fee }}</strong></span>
            <span v-if="detailVehicleData?.taxes_fee">{{ $t('taxes') }}<strong>${{ detailVehicleData.taxes_fee }}</strong></span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>


