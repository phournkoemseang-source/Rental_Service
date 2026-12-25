<script setup>
import { localDate, term } from '@/utils/localize'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAdminStore } from '../../stores/adminStore.js'
import { useToast } from '../../composables/useToast.js'
import { bookingApi } from '../../services/api.js'
import ConfirmModal from '../../components/ConfirmModal.vue'

const admin = useAdminStore()
const route = useRoute()
const router = useRouter()
const toast = useToast()
const { t } = useI18n()

const STATUS_TABS = ['all', 'pending', 'confirmed', 'paid', 'completed', 'cancelled']
// ?status=pending (etc.) preselects a tab (used by the dashboard's "Needs your attention" links).
const tabFromQuery = (value) => {
  const tab = String(value || '').trim().toLowerCase()
  return STATUS_TABS.includes(tab) ? tab : null
}
const activeTab = ref(tabFromQuery(route.query.status) || 'all')
const showCancel = ref(false)
const cancelTarget = ref(null)
const cancelling = ref(false)

const page = ref(1)
const perPage = 8
const animated = ref(false)

const showView = ref(false)
const selectedBooking = ref(null)

const query = computed(() => String(route.query.q || '').trim().toLowerCase())

const statusLabel = (booking) => {
  const raw = String(booking?.status || booking?.deposit_status || 'pending').trim().toUpperCase()
  if (raw === 'COMPLETE') return 'COMPLETED'
  if (raw === 'CANCELED') return 'CANCELLED'
  if (raw === 'APPROVED') return 'CONFIRMED'
  return raw || 'PENDING'
}

const paymentStatusOf = (booking) => {
  const raw = String(booking?.payment_status ?? booking?.payment?.payment_status ?? '').trim().toLowerCase()
  return raw || 'unpaid'
}

const paymentBadgeClass = (status) => {
  if (status === 'paid' || status === 'completed' || status === 'success') return 'badge badge-green'
  if (status === 'refunded') return 'badge badge-gray'
  if (status === 'failed') return 'badge badge-red'
  return 'badge badge-yellow'
}

const paymentLabel = (status) => {
  const known = ['paid', 'pending', 'unpaid', 'refunded', 'failed']
  if (status === 'completed' || status === 'success') return t('adminPanel.bookings.payment.paid')
  return known.includes(status) ? t(`adminPanel.bookings.payment.${status}`) : status.toUpperCase()
}

const normalizedBookings = computed(() => {
  return (admin.state.bookings || []).map((booking) => ({
    ...booking,
    _userName: booking.user?.name || booking.customer_name || 'Unknown User',
    _userEmail: booking.user?.email || booking.customer_email || '',
    _vehicleName: booking.vehicle?.name || booking.vehicle_name || `${booking.vehicle?.brand || booking.brand || ''} ${booking.vehicle?.model || booking.model || ''}`.trim(),
    _plate: booking.vehicle?.plate_number || booking.plate_number || booking.vehicle_plate || 'No Plate',
    _days: Number(booking.total_days ?? booking.days ?? 1) || 1,
    _total: Number(booking.total_amount ?? booking.total_price ?? booking.price ?? 0) || 0,
    _statusLabel: statusLabel(booking),
    _paymentStatus: paymentStatusOf(booking),
  }))
})

const tabCounts = computed(() => {
  const counts = { all: normalizedBookings.value.length }
  normalizedBookings.value.forEach((b) => {
    const key = b._statusLabel.toLowerCase()
    counts[key] = (counts[key] || 0) + 1
  })
  return counts
})

// Hide the "Paid" tab when no booking uses that status.
const visibleTabs = computed(() => STATUS_TABS.filter((tab) => tab !== 'paid' || tabCounts.value.paid))

const filteredBookings = computed(() => {
  const all = activeTab.value === 'all'
    ? normalizedBookings.value
    : normalizedBookings.value.filter((b) => b._statusLabel.toLowerCase() === activeTab.value)
  if (!query.value) return all

  return all.filter(b => {
    const hay = `${b.id} ${b._userName || ''} ${b._vehicleName || ''} ${b._statusLabel || ''}`.toLowerCase()
    return hay.includes(query.value)
  })
})

const paginatedBookings = computed(() => {
  const start = (page.value - 1) * perPage
  return filteredBookings.value.slice(start, start + perPage)
})

const totalPages = computed(() => Math.ceil(filteredBookings.value.length / perPage))

const statusBadgeClass = (status) => {
  const s = String(status || '').toUpperCase()
  if (s === 'COMPLETED') return 'badge badge-green'
  if (s === 'PAID') return 'badge badge-cyan'
  if (s === 'PENDING') return 'badge badge-yellow'
  if (s === 'CANCELLED') return 'badge badge-red'
  if (s === 'CONFIRMED') return 'badge badge-blue'
  return 'badge'
}

const formatCurrency = (val) => {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(val || 0)
}

const formatDate = (dateStr) => {
  if (!dateStr) return '—'
  return localDate(new Date(dateStr), {
    year: 'numeric',
    month: 'short',
    day: 'numeric'
  })
}

const openView = (booking) => {
  selectedBooking.value = booking
  showView.value = true
}

const closeView = () => {
  showView.value = false
  selectedBooking.value = null
}

const canCancel = (booking) => ['PENDING', 'CONFIRMED'].includes(booking?._statusLabel)

const askCancel = (booking) => {
  cancelTarget.value = booking
  showCancel.value = true
}

const confirmCancel = async () => {
  const booking = cancelTarget.value
  if (!booking || cancelling.value) return
  cancelling.value = true
  try {
    await bookingApi.update(booking.id, { status: 'cancelled' })
    toast.success(t('adminPanel.bookings.cancelled', { id: booking.id }))
    if (selectedBooking.value?.id === booking.id) closeView()
    await admin.load({ force: true })
  } catch (error) {
    toast.error(error?.response?.data?.message || t('adminPanel.bookings.cancelFailed'))
  } finally {
    cancelling.value = false
    cancelTarget.value = null
  }
}

const reload = () => admin.load({ force: true }).catch(() => {})

// Deep link from notifications: ?focusBooking=<id> opens that booking's details.
const focusBookingId = computed(() => Number(route.query.focusBooking || 0))
const tryFocusBooking = () => {
  const id = focusBookingId.value
  if (!id || !admin.hasLoaded) return
  const match = normalizedBookings.value.find((b) => Number(b.id) === id)
  if (match) openView(match)
  else toast.warning(t('adminPanel.bookings.notFound', { id }))
  const nextQuery = { ...route.query }
  delete nextQuery.focusBooking
  router.replace({ query: nextQuery })
}

onMounted(async () => {
  await admin.load().catch(() => {})
  animated.value = true
  tryFocusBooking()
})

watch(focusBookingId, () => tryFocusBooking())

watch(
  () => route.query.status,
  (value) => {
    const tab = tabFromQuery(value)
    if (tab) activeTab.value = tab
  }
)

// Reset page when query or tab changes
watch([query, activeTab], () => {
  page.value = 1
})
</script>

<template>
  <section class="admin-page">
    <div class="card">
      <div class="card-toolbar">
        <div class="filters">
          <div class="tabs" role="tablist">
            <button
              v-for="tab in visibleTabs"
              :key="tab"
              type="button"
              role="tab"
              class="tab"
              :class="{ active: activeTab === tab }"
              :aria-selected="activeTab === tab"
              @click="activeTab = tab"
            >
              {{ $t(`adminPanel.bookings.tabs.${tab}`) }}
              <span class="tab-count">{{ tabCounts[tab] || 0 }}</span>
            </button>
          </div>
        </div>
        <div class="toolbar-right">
          <span class="muted small">{{ $t('adminPanel.bookings.found', { count: filteredBookings.length }) }}</span>
        </div>
      </div>

      <div v-if="admin.loadError" class="admin-state-banner" role="alert">
        <span>{{ $t('adminPanel.common.loadFailed', { error: admin.loadError }) }}</span>
        <button type="button" class="btn btn-ghost" :disabled="admin.isLoading" @click="reload">{{ $t('adminPanel.common.retry') }}</button>
      </div>

      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>{{ $t('id') }}</th>
              <th>{{ $t('customer2') }}</th>
              <th>{{ $t('vehicle3') }}</th>
              <th>{{ $t('rentalPeriod') }}</th>
              <th class="num">{{ $t('total') }}</th>
              <th>{{ $t('status2') }}</th>
              <th>{{ $t('adminPanel.bookings.paymentColumn') }}</th>
              <th class="actions">{{ $t('actions2') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="booking in paginatedBookings" :key="booking.id">
              <td :data-label="$t('id')"><span class="muted">#{{ booking.id }}</span></td>
              <td :data-label="$t('customer2')">
                <div class="shop-meta">
                  <div class="shop-name">{{ booking._userName }}</div>
                  <div class="shop-id">{{ booking._userEmail }}</div>
                </div>
              </td>
              <td :data-label="$t('vehicle3')">
                <div class="shop-meta">
                  <div class="shop-name">{{ booking._vehicleName || $t('uiVehicleNotAssigned') }}</div>
                  <div class="shop-id">{{ booking._plate }}</div>
                </div>
              </td>
              <td :data-label="$t('rentalPeriod')">
                <div class="shop-meta">
                  <div class="shop-name">{{ formatDate(booking.start_date) }}</div>
                  <div class="shop-id">{{ $t('daysCount', booking._days) }}</div>
                </div>
              </td>
              <td :data-label="$t('total')" class="num"><strong>{{ formatCurrency(booking._total) }}</strong></td>
              <td :data-label="$t('status2')" class="status-col"><span :class="statusBadgeClass(booking._statusLabel)">{{ term(booking._statusLabel) }}</span></td>
              <td :data-label="$t('adminPanel.bookings.paymentColumn')"><span :class="paymentBadgeClass(booking._paymentStatus)">{{ paymentLabel(booking._paymentStatus) }}</span></td>
              <td :data-label="$t('actions2')" class="actions">
                <button
                  type="button"
                  class="icon-action"
                  :title="$t('adminPanel.bookings.viewDetails')"
                  :aria-label="$t('adminPanel.bookings.viewDetails')"
                  @click="openView(booking)"
                >
                  <i class="fa-regular fa-eye" aria-hidden="true"></i>
                </button>
                <button
                  v-if="canCancel(booking)"
                  type="button"
                  class="icon-action danger"
                  :title="$t('adminPanel.bookings.cancelAction')"
                  :aria-label="$t('adminPanel.bookings.cancelAction')"
                  :disabled="cancelling"
                  @click="askCancel(booking)"
                >
                  <i class="fa-solid fa-ban" aria-hidden="true"></i>
                </button>
              </td>
            </tr>
            <tr v-if="admin.isLoading && !admin.hasLoaded">
              <td colspan="8"><div class="admin-state-loading">{{ $t('adminPanel.common.loading') }}</div></td>
            </tr>
            <tr v-else-if="!paginatedBookings.length">
              <td colspan="8" class="table-empty">{{ $t('noBookingsFoundMatchingYourCriteria') }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="table-footer" v-if="totalPages > 1">
        <div class="muted small">{{ $t('adminPanel.bookings.showing', { shown: paginatedBookings.length, total: filteredBookings.length }) }}</div>
        <div class="pager">
          <button
            type="button"
            class="pager-btn"
            :disabled="page <= 1"
            :aria-label="$t('adminPanel.common.prevPage')"
            @click="page = Math.max(1, page - 1)"
          >‹</button>
          <button
            v-for="p in totalPages"
            :key="p"
            type="button"
            class="pager-btn"
            :class="{ 'is-active': page === p }"
            :aria-current="page === p ? 'page' : undefined"
            @click="page = p"
          >
            {{ p }}
          </button>
          <button
            type="button"
            class="pager-btn"
            :disabled="page >= totalPages"
            :aria-label="$t('adminPanel.common.nextPage')"
            @click="page = Math.min(totalPages, page + 1)"
          >›</button>
        </div>
      </div>
    </div>

    <!-- View Details Modal -->
    <div v-if="showView" class="modal-backdrop" @click.self="closeView">
      <div class="modal">
        <div class="modal-head">
          <div>
            <div class="modal-title">{{ $t('adminPanel.bookings.detailsTitle', { id: selectedBooking?.id }) }}</div>
            <div class="modal-sub">{{ $t('comprehensiveOverviewOfTheRentalTransaction') }}</div>
          </div>
          <button type="button" class="icon-action" :aria-label="$t('adminPanel.common.close')" :title="$t('adminPanel.common.close')" @click="closeView"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body">
          <div class="form-grid">
            <div class="field span-2">
              <span class="field-label">{{ $t('customerInformation') }}</span>
              <div class="pill-input pill-input--loose">
                <strong>{{ selectedBooking?.user?.name }}</strong><br/>
                <span class="muted">{{ selectedBooking?.user?.email }}</span><br/>
                <span class="muted">{{ selectedBooking?.user?.phone || 'No phone provided' }}</span>
              </div>
            </div>
            
            <div class="field">
              <span class="field-label">{{ $t('vehicle') }}</span>
              <input :value="selectedBooking?._vehicleName || '—'" readonly />
            </div>
            
            <div class="field">
              <span class="field-label">{{ $t('rentalShop') }}</span>
              <input :value="selectedBooking?.shop?.name || 'N/A'" readonly />
            </div>

            <div class="field">
              <span class="field-label">{{ $t('startDate') }}</span>
              <input :value="formatDate(selectedBooking?.start_date)" readonly />
            </div>

            <div class="field">
              <span class="field-label">{{ $t('duration') }}</span>
              <input :value="$t('daysCount', selectedBooking?._days || 1)" readonly />
            </div>

            <div class="field">
              <span class="field-label">{{ $t('totalAmount2') }}</span>
               <input :value="formatCurrency(selectedBooking?._total)" readonly />
            </div>

            <div class="field">
              <span class="field-label">{{ $t('status') }}</span>
              <input :value="term((selectedBooking?._statusLabel || 'PENDING').replace(/^(.)(.*)$/, (_, a, b) => a + b.toLowerCase()))" readonly />
            </div>

            <div class="field">
              <span class="field-label">{{ $t('adminPanel.bookings.paymentColumn') }}</span>
              <input :value="paymentLabel(selectedBooking?._paymentStatus || 'unpaid')" readonly />
            </div>
          </div>
        </div>
        <div class="modal-actions">
          <button
            v-if="canCancel(selectedBooking)"
            type="button"
            class="btn btn-danger"
            :disabled="cancelling"
            @click="askCancel(selectedBooking)"
          >{{ $t('adminPanel.bookings.cancelAction') }}</button>
          <button type="button" class="btn btn-primary" @click="closeView">{{ $t('close') }}</button>
        </div>
      </div>
    </div>

    <ConfirmModal
      v-model="showCancel"
      :title="$t('adminPanel.bookings.cancelTitle')"
      :message="$t('adminPanel.bookings.cancelMessage', { id: cancelTarget?.id ?? '' })"
      :helper-text="$t('adminPanel.bookings.cancelHelper')"
      :confirm-text="$t('adminPanel.bookings.cancelConfirm')"
      :cancel-text="$t('adminPanel.bookings.keep')"
      variant="warning"
      @confirm="confirmCancel"
      @cancel="cancelTarget = null"
    />
  </section>
</template>

<style scoped>
.status-col {
  vertical-align: middle;
}
.tab-count {
  display: inline-block;
  min-width: 20px;
  margin-left: 6px;
  padding: 0 6px;
  border-radius: 4px;
  background: #f1f2f4;
  color: #636874;
  font-size: 0.875rem;
  font-weight: 600;
  text-align: center;
}
.tab.active .tab-count {
  background: #dde3f9;
  color: #0f2a8f;
}
.icon-action.danger:hover:not(:disabled) {
  color: #dc2626;
}
</style>
