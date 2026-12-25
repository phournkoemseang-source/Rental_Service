<script setup>
import { localDate, term } from '@/utils/localize'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import api, { paymentApi, shopApi } from '@/services/api'
import ConfirmModal from '@/components/ConfirmModal.vue'
import '../../css/Payment.css'

const { t } = useI18n()
const toast = useToast()

const getStoredUser = () => {
  if (typeof window === 'undefined') return null
  try {
    const raw = window.localStorage.getItem('user')
    if (!raw) return null
    const parsed = JSON.parse(raw)
    return parsed && typeof parsed === 'object' ? parsed : null
  } catch {
    return null
  }
}

const getCachedShop = (userId) => {
  if (!userId || typeof window === 'undefined') return null
  try {
    const raw = window.localStorage.getItem(`settings_shop_${userId}`)
    if (!raw) return null
    const parsed = JSON.parse(raw)
    return parsed && typeof parsed === 'object' ? parsed : null
  } catch {
    return null
  }
}

const currentShop = ref(null)

// The owner's own shop via GET /my-shop (204 / empty body when none)
const loadShop = async () => {
  try {
    const response = await shopApi.getMyShop()
    const data = response?.status === 204 ? null : response?.data
    currentShop.value = data?.id ? data : null
    return currentShop.value
  } catch (e) {
    console.error('Error fetching shop:', e)
    const cached = getCachedShop(getStoredUser()?.id)
    currentShop.value = cached?.id ? cached : null
    return currentShop.value
  }
}

// i18n keys for payment status labels
const STATUS_LABEL_KEYS = {
  pending: 'pending',
  paid: 'statusPaid',
  confirmed: 'confirmed',
  completed: 'completed',
  processing: 'statusProcessing',
  cancelled: 'cancelled',
  failed: 'statusFailed',
  refunded: 'refunded'
}

const normalizeStatus = (status) => {
  const raw = String(status || '').trim().toLowerCase()
  if (!raw) return 'pending'
  if (raw === 'canceled') return 'cancelled'
  return raw
}

const toStatusLabel = (statusKey, rawStatus) => {
  if (STATUS_LABEL_KEYS[statusKey]) return t(STATUS_LABEL_KEYS[statusKey])
  const fallback = (rawStatus || '').toString().trim()
  if (!fallback) return t('pending')
  return fallback
    .replace(/[_-]+/g, ' ')
    .replace(/\b\w/g, (match) => match.toUpperCase())
}

// Local calendar date key (YYYY-MM-DD) — not UTC, so "today" matches Cambodia time
const toLocalDateKey = (value) => {
  if (!value) return ''
  const date = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${date.getFullYear()}-${month}-${day}`
}

const formatCurrency = (amount) =>
  new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    maximumFractionDigits: 2
  }).format(Number(amount || 0))

const formatDateLabel = (value) => {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return localDate(date, {
    month: 'short',
    day: 'numeric',
    year: 'numeric'
  })
}

const formatTimeLabel = (value) => {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return localDate(date, { hour: 'numeric', minute: '2-digit' })
}

const mapPaymentToRow = (payment) => {
  const recordId = Number(payment?.payment_id ?? payment?.id)
  const bookingValue = payment?.booking_id || payment?.bookingId || payment?.booking?.id
  const reference = payment?.transaction_id || (Number.isFinite(recordId) && recordId > 0 ? `PAY-${recordId}` : '')
  const amountValue = Number(payment?.amount ?? payment?.total_price ?? 0)
  // Payment status (not the booking status)
  const rawStatus =
    payment?.payment_status ??
    payment?.raw_status ??
    payment?.status ??
    'pending'
  const rawStatusText = (rawStatus ?? '').toString().trim()
  const statusKey = normalizeStatus(rawStatusText || 'pending')
  const when = payment?.paid_at || payment?.created_at || ''

  const vehicle = payment?.booking?.vehicle || {}
  const vehicleName = [vehicle.brand, vehicle.model].filter(Boolean).join(' ') || vehicle.title || vehicle.name || ''
  const customerName = payment?.booking?.user?.name || ''
  const customerEmail = payment?.booking?.user?.email || ''

  return {
    paymentId: Number.isFinite(recordId) && recordId > 0 ? recordId : null,
    id: reference || '—',
    idMissing: !reference,
    bookingId: bookingValue ? `#${bookingValue}` : t('bookingNotLinked'),
    bookingIdMissing: !bookingValue,
    amount: Number.isFinite(amountValue) ? amountValue : 0,
    date: toLocalDateKey(when),
    dateLabel: formatDateLabel(when) || t('noDate'),
    dateLabelMissing: !when,
    timeLabel: formatTimeLabel(when),
    status: toStatusLabel(statusKey, rawStatusText),
    statusKey,
    customerName: customerName || t('unknownCustomer'),
    customerNameMissing: !customerName,
    customerEmail,
    customerEmailMissing: !customerEmail,
    vehicleName: vehicleName || t('unknownVehicle'),
    vehicleNameMissing: !vehicleName,
    vehicleType: vehicle.type || '',
    vehicleTypeMissing: !vehicle.type
  }
}

const filter = ref('all')
const loading = ref(true)
const error = ref('')
const payments = ref([])
const selectedPaymentIds = ref([])
const bulkDeleting = ref(false)
const showBulkDeleteConfirm = ref(false)

const statusOptions = computed(() => [
  { value: 'all', label: t('allStatus') },
  { value: 'paid', label: t('statusPaid') },
  { value: 'pending', label: t('pending') },
  { value: 'failed', label: t('statusFailed') },
  { value: 'refunded', label: t('refunded') }
])

const fetchPayments = async () => {
  try {
    loading.value = true
    error.value = ''

    const shop = await loadShop()
    const shopId = shop?.id

    if (!shopId) {
      payments.value = []
      return
    }

    const response = await api.get('/shop-payments')
    const payload = response?.data
    const allPayments = Array.isArray(payload)
      ? payload
      : Array.isArray(payload?.data)
        ? payload.data
        : Array.isArray(payload?.data?.data)
          ? payload.data.data
          : []

    const shopPayments = allPayments.filter((p) => {
      const paymentShopId = p.shop_id || p.booking?.shop_id || p.booking?.vehicle?.shop_id
      return Number(paymentShopId) === Number(shopId)
    })

    payments.value = shopPayments.map(mapPaymentToRow)
  } catch (err) {
    console.error('Error fetching payments:', err)
    error.value = t('failedToLoadPayments')
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchPayments()
})

const isRevenueStatus = (statusKey) => ['paid', 'confirmed', 'completed'].includes(statusKey)

const totalEarnings = computed(() =>
  payments.value
    .filter((payment) => isRevenueStatus(payment.statusKey))
    .reduce((sum, payment) => sum + payment.amount, 0)
)

const monthlyIncome = computed(() => {
  const now = new Date()
  const firstDayOfMonth = toLocalDateKey(new Date(now.getFullYear(), now.getMonth(), 1))

  return payments.value
    .filter((payment) => isRevenueStatus(payment.statusKey) && payment.date && payment.date >= firstDayOfMonth)
    .reduce((sum, payment) => sum + payment.amount, 0)
})

const todayEarnings = computed(() => {
  const today = toLocalDateKey(new Date())

  return payments.value
    .filter((payment) => isRevenueStatus(payment.statusKey) && payment.date === today)
    .reduce((sum, payment) => sum + payment.amount, 0)
})

const successfulCount = computed(() =>
  payments.value.filter((payment) => isRevenueStatus(payment.statusKey)).length
)

const pendingCount = computed(() =>
  payments.value.filter((payment) => payment.statusKey === 'pending').length
)

const averageTicket = computed(() => {
  const revenuePayments = payments.value.filter((payment) => isRevenueStatus(payment.statusKey))
  if (!revenuePayments.length) return 0

  return revenuePayments.reduce((sum, payment) => sum + payment.amount, 0) / revenuePayments.length
})

const filtered = computed(() =>
  payments.value.filter((payment) => filter.value === 'all' || payment.statusKey === filter.value)
)

const selectableFilteredPaymentIds = computed(() =>
  filtered.value
    .map((payment) => Number(payment.paymentId))
    .filter((paymentId) => Number.isFinite(paymentId) && paymentId > 0)
)

const selectedCount = computed(() => selectedPaymentIds.value.length)

const allSelectableFilteredSelected = computed(() =>
  selectableFilteredPaymentIds.value.length > 0 &&
  selectableFilteredPaymentIds.value.every((paymentId) => selectedPaymentIds.value.includes(paymentId))
)

watch(selectableFilteredPaymentIds, (visiblePaymentIds) => {
  const allowedIds = new Set(visiblePaymentIds)
  selectedPaymentIds.value = selectedPaymentIds.value.filter((paymentId) => allowedIds.has(paymentId))
})

const togglePaymentSelection = (payment) => {
  const paymentId = Number(payment?.paymentId)
  if (!Number.isFinite(paymentId) || paymentId <= 0) return

  if (selectedPaymentIds.value.includes(paymentId)) {
    selectedPaymentIds.value = selectedPaymentIds.value.filter((id) => id !== paymentId)
    return
  }

  selectedPaymentIds.value = [...selectedPaymentIds.value, paymentId]
}

const toggleSelectAllFiltered = () => {
  if (!selectableFilteredPaymentIds.value.length) return

  if (allSelectableFilteredSelected.value) {
    selectedPaymentIds.value = []
    return
  }

  selectedPaymentIds.value = [...selectableFilteredPaymentIds.value]
}

const requestBulkDelete = () => {
  if (!selectedPaymentIds.value.length) return
  showBulkDeleteConfirm.value = true
}

const removeSelectedPayments = async () => {
  const paymentIds = [...selectedPaymentIds.value]
  if (!paymentIds.length) return

  try {
    bulkDeleting.value = true

    const results = await Promise.allSettled(paymentIds.map((paymentId) => paymentApi.delete(paymentId)))
    const deletedIds = []
    let failedCount = 0

    results.forEach((result, index) => {
      if (result.status === 'fulfilled') {
        deletedIds.push(paymentIds[index])
      } else {
        failedCount += 1
      }
    })

    if (deletedIds.length) {
      payments.value = payments.value.filter((entry) => !deletedIds.includes(Number(entry.paymentId)))
      selectedPaymentIds.value = selectedPaymentIds.value.filter((id) => !deletedIds.includes(id))
    }

    if (failedCount === 0) {
      toast.success(t('paymentsDeletedSuccess', { count: deletedIds.length }))
      return
    }

    toast.error(t('paymentsDeletedPartial', { deleted: deletedIds.length, failed: failedCount }))
  } catch (err) {
    console.error('Error deleting selected payments:', err)
    toast.error(t('paymentsDeleteFailed'))
  } finally {
    bulkDeleting.value = false
  }
}
</script>

<template>
  <div class="payments-shell">
    <section class="stats-grid">
      <article class="stat-card stat-card--green">
        <div class="stat-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="12" y1="1" x2="12" y2="23"></line>
            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
          </svg>
        </div>
        <div class="stat-content">
          <span class="stat-label">{{ $t('totalEarnings') }}</span>
          <strong class="stat-number">{{ formatCurrency(totalEarnings) }}</strong>
        </div>
      </article>

      <article class="stat-card stat-card--blue">
        <div class="stat-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline>
            <polyline points="17 6 23 6 23 12"></polyline>
          </svg>
        </div>
        <div class="stat-content">
          <span class="stat-label">{{ $t('monthlyIncome') }}</span>
          <strong class="stat-number">{{ formatCurrency(monthlyIncome) }}</strong>
        </div>
      </article>

      <article class="stat-card stat-card--amber">
        <div class="stat-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
            <line x1="16" y1="2" x2="16" y2="6"></line>
            <line x1="8" y1="2" x2="8" y2="6"></line>
            <line x1="3" y1="10" x2="21" y2="10"></line>
          </svg>
        </div>
        <div class="stat-content">
          <span class="stat-label">{{ $t('todaySEarnings') }}</span>
          <strong class="stat-number">{{ formatCurrency(todayEarnings) }}</strong>
        </div>
      </article>

      <article class="stat-card stat-card--slate">
        <div class="stat-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
          </svg>
        </div>
        <div class="stat-content">
          <span class="stat-label">{{ $t('averageTicket') }}</span>
          <strong class="stat-number">{{ formatCurrency(averageTicket) }}</strong>
        </div>
      </article>
    </section>

    <section class="payments-panel">

      <div class="results-bar">
        <span class="results-count">{{ $t('recordsCount', { count: filtered.length }) }}</span>
        <div class="results-actions">
          <select v-model="filter" class="payments-status-filter" :aria-label="$t('filterByStatus')">
            <option v-for="option in statusOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
          </select>
          <button
            v-if="selectedCount > 0"
            class="bulk-delete-btn"
            :disabled="bulkDeleting"
            @click="requestBulkDelete"
          >
            {{ bulkDeleting ? $t('deleting') : $t('deleteSelectedCount', { count: selectedCount }) }}
          </button>
        </div>
      </div>

      <div class="table-container">
        <div v-if="loading" class="loading-state">
          <div class="spinner"></div>
          <p>{{ $t('loadingPaymentActivity') }}</p>
        </div>

        <div v-else-if="error" class="error-state">
          <p>{{ error }}</p>
          <button class="retry-btn" @click="fetchPayments">{{ $t('retry') }}</button>
        </div>

        <table v-else class="payments-table">
          <thead>
            <tr>
              <th class="select-cell">
                <input
                  class="select-checkbox"
                  type="checkbox"
                  :checked="allSelectableFilteredSelected"
                  :indeterminate.prop="selectedCount > 0 && !allSelectableFilteredSelected"
                  :disabled="!selectableFilteredPaymentIds.length || bulkDeleting"
                  :aria-label="$t('selectAll')"
                  @change="toggleSelectAllFiltered"
                />
              </th>
              <th>{{ $t('payment2') }}</th>
              <th>{{ $t('customer') }}</th>
              <th>{{ $t('vehicle') }}</th>
              <th>{{ $t('date') }}</th>
              <th>{{ $t('amount') }}</th>
              <th>{{ $t('status') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="filtered.length === 0">
              <td colspan="7" class="empty-state">
                <div class="empty-content">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <line x1="12" y1="1" x2="12" y2="23"></line>
                    <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                  </svg>
                  <h3>{{ $t('noPaymentActivityFound') }}</h3>
                  <p>{{ $t('tryChangingTheFiltersOrWaitForNewBookingActivityToAppear') }}</p>
                </div>
              </td>
            </tr>

            <tr v-for="payment in filtered" :key="`${payment.id}-${payment.bookingId}`" class="payment-row">
              <td class="select-cell" :data-label="$t('select')">
                <input
                  class="select-checkbox"
                  type="checkbox"
                  :checked="payment.paymentId ? selectedPaymentIds.includes(Number(payment.paymentId)) : false"
                  :disabled="!payment.paymentId || bulkDeleting"
                  :aria-label="$t('selectPayment', { id: payment.id })"
                  @change="togglePaymentSelection(payment)"
                />
              </td>
              <td class="primary-cell" :data-label="$t('payment2')">
                <div class="cell-stack">
                  <strong :class="{ 'cell-placeholder': payment.idMissing }">{{ payment.id }}</strong>
                  <span :class="{ 'cell-placeholder': payment.bookingIdMissing }">{{ payment.bookingId }}</span>
                </div>
              </td>
              <td :data-label="$t('customer')">
                <div class="cell-stack">
                  <strong :class="{ 'cell-placeholder': payment.customerNameMissing }">{{ payment.customerName }}</strong>
                  <span :class="{ 'cell-placeholder': payment.customerEmailMissing }">{{ payment.customerEmail }}</span>
                </div>
              </td>
              <td :data-label="$t('vehicle')">
                <div class="cell-stack">
                  <strong :class="{ 'cell-placeholder': payment.vehicleNameMissing }">{{ payment.vehicleName }}</strong>
                  <span :class="{ 'cell-placeholder': payment.vehicleTypeMissing }">{{ term(payment.vehicleType) }}</span>
                </div>
              </td>
              <td :data-label="$t('date')">
                <div class="cell-stack">
                  <strong :class="{ 'cell-placeholder': payment.dateLabelMissing }">{{ payment.dateLabel }}</strong>
                  <span v-if="payment.timeLabel">{{ payment.timeLabel }}</span>
                </div>
              </td>
              <td class="amount-cell" :data-label="$t('amount')">{{ formatCurrency(payment.amount) }}</td>
              <td class="status-cell" :data-label="$t('status')">
                <span :class="['payments-status-badge', payment.statusKey]">
                  {{ payment.status }}
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <ConfirmModal
      v-model="showBulkDeleteConfirm"
      :title="$t('deletePaymentsTitle')"
      :message="$t('deletePaymentsMessage', { count: selectedCount })"
      :helper-text="$t('actionCannotBeUndone')"
      :cancel-text="$t('cancel')"
      :confirm-text="$t('delete')"
      @confirm="removeSelectedPayments"
    />
  </div>
</template>
