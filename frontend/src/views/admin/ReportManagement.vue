<script setup>
import { shortMonths, term } from '@/utils/localize'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAdminStore, isRevenueBooking } from '../../stores/adminStore.js'

const admin = useAdminStore()
const route = useRoute()
const { t } = useI18n()
const LAST_PAYOUT_KEY = 'chong_choul_last_payout_date'

const ALL_CATEGORIES = 'All categories'
const monthNames = shortMonths()
const distributionColors = ['#1639b8', '#1639b8', '#16a34a', '#d97706', '#858a96']
const statusColors = { Ready: '#16a34a', Review: '#d97706', 'On Hold': '#dc2626' }

const selectedCategory = ref(ALL_CATEGORIES)
const chartReady = ref(false)
const detailModalVisible = ref(false)
const detailTitle = ref('')
const detailSubtitle = ref('')
const detailRows = ref([])
const hoveredBarIndex = ref(null)
const hoveredDonutName = ref('')

const isFinancialRoute = computed(() => route.path.startsWith('/admin/financials'))

const money0 = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 })
const money2 = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', minimumFractionDigits: 2, maximumFractionDigits: 2 })

const parseDate = (value) => {
  if (!value) return null
  const d = new Date(value)
  return Number.isNaN(d.getTime()) ? null : d
}

const normalizeCategory = (raw) => {
  // Same mapping as the Financials page so both pages agree.
  const text = String(raw || '').toLowerCase()
  if (text.includes('motor') || text.includes('moto') || text.includes('scooter')) return 'Motorbike Rental'
  if (text.includes('bicycle') || text.includes('cycle')) return 'Bicycle'
  if (text.includes('car')) return 'Car Rental'
  if (text.includes('bike')) return 'Motorbike Rental'
  return 'Other'
}

// Only revenue bookings reach here (paid / confirmed / completed).
// Paid & completed are ready for payout; confirmed rentals are still in progress.
const bookingStatus = (booking) => {
  const payout = String(booking.payout_status || '').toLowerCase()
  if (payout.includes('hold') || payout.includes('dispute')) return 'On Hold'
  if (String(booking.status || '').toLowerCase() === 'confirmed') return 'Review'
  return 'Ready'
}
const statusLabel = (status) => {
  if (status === 'Review') return t('adminPanel.reports.statusInProgress')
  if (status === 'On Hold') return t('adminPanel.reports.statusOnHold')
  return t('adminPanel.reports.statusReady')
}

const shopsById = computed(() => {
  const map = new Map()
  const shops = admin.state.shops || []
  shops.forEach((shop) => map.set(String(shop.id), shop))
  return map
})

const vehiclesById = computed(() => {
  const map = new Map()
  ;(admin.state.vehicles || []).forEach((vehicle) => map.set(String(vehicle.id), vehicle))
  return map
})

const bookings = computed(() => {
  const rows = (admin.state.bookings || []).filter(isRevenueBooking)
  return rows.map((booking) => {
    const vehicle = booking.vehicle || vehiclesById.value.get(String(booking.vehicle_id || ''))
    const shop = shopsById.value.get(String(booking.shop_id || booking.shopId || ''))
    const amount = Number(
      booking.total_amount ??
      booking.total_price ??
      booking.price ??
      booking.gross_amount ??
      booking.amount ??
      0
    )
    const commissionRate = Number(admin.state.commission_rate || 0.15)
    const commission = Math.max(0, Number(booking.commission ?? amount * commissionRate))
    const date = parseDate(booking.start_date || booking.created_at || booking.date)
    return {
      ...booking,
      _shop: shop,
      _amount: amount,
      _commission: commission,
      _net: Math.max(0, amount - commission),
      _date: date,
      _category: normalizeCategory(vehicle?.type || vehicle?.vehicle_type || booking.vehicle_type),
      _status: bookingStatus(booking)
    }
  })
})

const visibleCategoryOrder = ['Motorbike Rental', 'Car Rental', 'Bicycle', 'Other']
const categoryColors = {
  'Motorbike Rental': '#1639b8',
  'Car Rental': '#1639b8',
  Bicycle: '#16a34a',
  Other: '#858a96'
}
const spinnerColors = {
  [ALL_CATEGORIES]: '#0f2a8f',
  ...categoryColors
}

const hasData = computed(() => bookings.value.length > 0)

const distributionData = computed(() => {
  const rows = bookings.value
  const grouped = new Map()
  rows.forEach((row) => {
    if (!grouped.has(row._category)) grouped.set(row._category, { name: row._category, amount: 0, rows: [] })
    const item = grouped.get(row._category)
    item.amount += row._net
    item.rows.push(row)
  })
  const ordered = []
  visibleCategoryOrder.forEach((name) => {
    ordered.push(grouped.get(name) || { name, amount: 0, rows: [] })
  })

  const total = ordered.reduce((sum, item) => sum + item.amount, 0) || 1
  return ordered.map((item, idx) => ({
    ...item,
    share: item.amount / total,
    color: categoryColors[item.name] || distributionColors[idx % distributionColors.length]
  }))
})

watch(distributionData, () => {
  const names = distributionData.value.map((item) => item.name)
  if (selectedCategory.value !== ALL_CATEGORIES && !names.includes(selectedCategory.value)) selectedCategory.value = ALL_CATEGORIES
})

const filteredBookings = computed(() => selectedCategory.value === ALL_CATEGORIES ? bookings.value : bookings.value.filter((row) => row._category === selectedCategory.value))
const monthContext = computed(() => {
  const now = new Date()
  return {
    month: now.getMonth(),
    year: now.getFullYear(),
    label: `${monthNames[now.getMonth()]} ${now.getFullYear()}`
  }
})
const monthlyBookings = computed(() => {
  return bookings.value.filter((row) => row._date && row._date.getMonth() === monthContext.value.month && row._date.getFullYear() === monthContext.value.year)
})
const monthlyCategoryData = computed(() => {
  const rows = monthlyBookings.value
  const grouped = new Map()
  visibleCategoryOrder.forEach((name) => grouped.set(name, { name, amount: 0, rows: [], color: spinnerColors[name] || categoryColors[name] || '#1639b8' }))
  rows.forEach((row) => {
    if (!grouped.has(row._category)) return
    const item = grouped.get(row._category)
    item.amount += row._net
    item.rows.push(row)
  })
  const categories = visibleCategoryOrder.map((name) => grouped.get(name))
  const totalAmount = categories.reduce((sum, item) => sum + item.amount, 0)
  return [
    { name: ALL_CATEGORIES, amount: totalAmount, rows, color: spinnerColors[ALL_CATEGORIES] },
    ...categories
  ].map((item) => ({ ...item, amount: Math.round(item.amount || 0) }))
})
const halfLabel = (date) => date.getDate() <= 15 ? `${monthNames[date.getMonth()]} 1-15` : `${monthNames[date.getMonth()]} 16-${new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate()}`

const earningsSeries = computed(() => {
  const rows = filteredBookings.value
  const dates = rows.map((row) => row._date).filter(Boolean).sort((a, b) => b.getTime() - a.getTime())
  const ref = dates[0] || new Date()
  const labels = []
  const cursor = new Date(ref)
  for (let i = 0; i < 6; i += 1) {
    labels.unshift(halfLabel(cursor))
    cursor.setDate(cursor.getDate() - 15)
  }
  const grouped = new Map(labels.map((label) => [label, { label, earnings: 0, commission: 0, net: 0, rows: [] }]))
  rows.forEach((row) => {
    if (!row._date) return
    const label = halfLabel(row._date)
    if (!grouped.has(label)) return
    const item = grouped.get(label)
    item.earnings += row._amount
    item.commission += row._commission
    item.net += row._net
    item.rows.push(row)
  })
  return labels.map((label) => grouped.get(label))
})

const trendSeries = computed(() => {
  const rows = filteredBookings.value
  const dated = rows.filter((row) => row._date).sort((a, b) => b._date.getTime() - a._date.getTime())
  const ref = dated[0]?._date || new Date()
  const points = []
  for (let i = 7; i >= 0; i -= 1) {
    const start = new Date(ref)
    start.setDate(start.getDate() - (i * 7))
    points.push({ label: `${monthNames[start.getMonth()]} ${start.getDate()}`, amount: 0, rows: [] })
  }
  dated.forEach((row) => {
    const diff = Math.floor((ref.getTime() - row._date.getTime()) / 86400000)
    const index = 7 - Math.floor(diff / 7)
    if (index < 0 || index > 7) return
    points[index].amount += row._net
    points[index].rows.push(row)
  })
  return points
})

const statusData = computed(() => {
  const rows = filteredBookings.value
  const groups = {
    Ready: { status: 'Ready', amount: 0, rows: [], color: statusColors.Ready },
    Review: { status: 'Review', amount: 0, rows: [], color: statusColors.Review },
    'On Hold': { status: 'On Hold', amount: 0, rows: [], color: statusColors['On Hold'] }
  }
  rows.forEach((row) => {
    groups[row._status].amount += row._net
    groups[row._status].rows.push(row)
  })
  const ordered = [groups.Ready, groups.Review, groups['On Hold']]
  const sum = ordered.reduce((acc, item) => acc + item.amount, 0)
  const total = sum || 1
  return ordered.map((item, idx) => {
    if (!sum) return { ...item, percentage: 0 }
    if (idx === 2) return { ...item, percentage: Math.max(0, 100 - Math.round((ordered[0].amount / total) * 100) - Math.round((ordered[1].amount / total) * 100)) }
    return { ...item, percentage: Math.round((item.amount / total) * 100) }
  })
})

const niceMax = (value, floor = 1000) => value > 0 ? Math.ceil(value / (value < 2000 ? 250 : 500)) * (value < 2000 ? 250 : 500) : floor
const barMax = computed(() => {
  const raw = Math.max(...earningsSeries.value.flatMap((row) => [row.earnings, row.commission, row.net]), 0)
  return niceMax(raw)
})
const trendMax = computed(() => niceMax(Math.max(...trendSeries.value.map((row) => row.amount), 0), 500))

const donutSegments = (items, radius, field = 'amount') => {
  const circumference = 2 * Math.PI * radius
  const total = items.reduce((sum, item) => sum + Number(item[field] || 0), 0)
  let offset = 0
  return items.map((item, idx) => {
    const length = total > 0 ? (Number(item[field] || 0) / total) * circumference : 0
    const seg = { ...item, length, offset, circumference, delay: `${idx * 90}ms` }
    offset += length
    return seg
  })
}

const distributionSegments = computed(() => donutSegments(monthlyCategoryData.value, 72, 'amount'))
const statusSegments = computed(() => donutSegments(statusData.value, 56, 'percentage'))
const selectedShare = computed(() => {
  const data = monthlyCategoryData.value
  if (!data.length) return 0
  const totalEntry = data.find((item) => item.name === ALL_CATEGORIES)
  const totalAmount = totalEntry?.amount || 0
  if (!totalAmount) return 0
  if (selectedCategory.value === ALL_CATEGORIES) return 100
  const target = data.find((item) => item.name === selectedCategory.value)
  if (!target) return 0
  return Math.round((target.amount / totalAmount) * 100)
})

const selectedCategoryTitle = computed(() => selectedCategory.value === ALL_CATEGORIES ? term('All categories') : term(selectedCategory.value))
const totalNetAmount = computed(() => {
  return Math.round(bookings.value.reduce((sum, row) => sum + row._net, 0))
})
const categoryMetrics = computed(() => {
  const items = distributionData.value.map((item) => {
    const uniqueShops = new Set((item.rows || []).map((row) => String(row._shop?.id || row.shop_id || row.shopId || '')).filter(Boolean))
    const shopsCount = uniqueShops.size
    return {
      name: item.name,
      amount: Math.round(item.amount || 0),
      shopsCount,
      color: item.color
    }
  })

  const allShops = new Set(bookings.value.map((row) => String(row._shop?.id || row.shop_id || row.shopId || '')).filter(Boolean))
  const allAmount = totalNetAmount.value
  return [
    {
      name: ALL_CATEGORIES,
      amount: allAmount,
      shopsCount: allShops.size,
      color: '#1639b8'
    },
    ...items
  ]
})

const categoryCircleFilters = computed(() => {
  const metricsMap = new Map(monthlyCategoryData.value.map((item) => [item.name, item]))
  const shortName = (name) => {
    if (name === ALL_CATEGORIES) return 'ALL'
    if (name === 'Motorbike Rental') return 'MOTO'
    if (name === 'Car Rental') return 'CAR'
    if (name === 'Bicycle') return 'BIKE'
    if (name === 'Other') return 'OTHER'
    return String(name).slice(0, 4).toUpperCase()
  }
  return [ALL_CATEGORIES, ...visibleCategoryOrder].map((name) => {
    const item = metricsMap.get(name)
    return {
      name,
      short: shortName(name),
      amount: Math.round(item?.amount || 0),
      color: item?.color || spinnerColors[name] || categoryColors[name] || '#1639b8'
    }
  })
})

const activeCategoryMetric = computed(() => {
  const target = categoryMetrics.value.find((item) => item.name === selectedCategory.value)
  return target || categoryMetrics.value[0] || { amount: 0, shopsCount: 0 }
})

const kpiPendingAmount = computed(() => activeCategoryMetric.value.amount || 0)
const kpiShopsToPay = computed(() => activeCategoryMetric.value.shopsCount || 0)
// Last payout recorded on the Financials page (stored in this browser only).
const kpiLastPayout = ref(localStorage.getItem(LAST_PAYOUT_KEY) || '—')

const donutTooltipData = computed(() => {
  if (!hoveredDonutName.value) return null
  const item = monthlyCategoryData.value.find((entry) => entry.name === hoveredDonutName.value)
  if (!item) return null
  return {
    name: item.name,
    amount: Math.round(item.amount || 0),
    color: item.color
  }
})

const barTooltipData = computed(() => {
  const idx = hoveredBarIndex.value
  if (idx == null || idx < 0 || idx >= earningsSeries.value.length) return null
  const row = earningsSeries.value[idx]
  if (!row) return null

  const centerX = 105 + (idx * 113)
  const width = 190
  const height = 94
  const peak = Math.max(Number(row.earnings || 0), Number(row.commission || 0), Number(row.net || 0))
  const peakY = 268 - ((peak / (barMax.value || 1)) * 250)
  const x = Math.max(56, Math.min(centerX - (width / 2), 740 - width))
  const y = Math.max(18, peakY - height - 12)

  return { row, x, y, width, height }
})

const openDetail = (title, subtitle, rows) => {
  detailTitle.value = title
  detailSubtitle.value = subtitle
  detailRows.value = [...rows].sort((a, b) => (b._date?.getTime() || 0) - (a._date?.getTime() || 0)).map((row) => ({
    id: row.id || '-',
    shop: row._shop?.name || row.shop_name || `Booking #${row.id || '-'}`,
    category: row._category,
    status: statusLabel(row._status),
    date: row._date ? `${monthNames[row._date.getMonth()]} ${row._date.getDate()}, ${row._date.getFullYear()}` : '-',
    gross: row._amount,
    commission: row._commission,
    net: row._net
  }))
  detailModalVisible.value = true
}
const closeDetail = () => { detailModalVisible.value = false; detailRows.value = [] }
const selectCategory = (category) => { selectedCategory.value = category; hoveredDonutName.value = '' }
const selectCategoryAndDetail = (category) => {
  selectCategory(category)
  const rows = category === ALL_CATEGORIES
    ? monthlyBookings.value
    : monthlyBookings.value.filter((r) => r._category === category)
  openDetail(`${category} - ${monthContext.value.label}`, `${rows.length} booking record(s) this month`, rows)
}
const showCategoryDetail = (category) => {
  const rows = category === ALL_CATEGORIES ? bookings.value : bookings.value.filter((r) => r._category === category)
  openDetail(`${category} Overview`, `${rows.length} booking record(s)`, rows)
}
const showPeriodDetail = (period, metric) => openDetail(`${period.label} - ${metric}`, `${period.rows.length} booking record(s) in ${selectedCategory.value}`, period.rows)
const showTrendDetail = (point) => openDetail(`Pending Trend - ${point.label}`, `${point.rows.length} booking record(s)`, point.rows)
const showStatusDetail = (item) => openDetail(`Payout Status - ${statusLabel(item.status)}`, `${item.rows.length} booking record(s)`, item.rows)
const showBarTooltip = (idx) => { hoveredBarIndex.value = idx }
const hideBarTooltip = () => { hoveredBarIndex.value = null }
const showDonutTooltip = (name) => { hoveredDonutName.value = name }
const hideDonutTooltip = () => { hoveredDonutName.value = '' }

const retryLoad = () => admin.load({ force: true }).catch(() => {})

onMounted(async () => {
  try {
    await admin.load()
  } catch {
    // load() records failures in admin.loadError; the banner shows them.
  } finally {
    await nextTick()
    requestAnimationFrame(() => { chartReady.value = true })
  }
})
</script>

<template>
  <section class="report-page">
    <div v-if="admin.loadError" class="admin-state-banner" role="alert">
      <span>{{ $t('adminPanel.common.loadFailed', { error: admin.loadError }) }}</span>
      <button type="button" class="btn btn-ghost" :disabled="admin.isLoading" @click="retryLoad">{{ $t('adminPanel.common.retry') }}</button>
    </div>
    <div v-if="admin.isLoading && !admin.hasLoaded" class="admin-state-loading" role="status">
      <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
      <span>{{ $t('adminPanel.common.loading') }}</span>
    </div>

    <section class="report-card category-overview">
      <div class="category-overview-head">
        <div>
          <h2>{{ $t('payoutCategories') }}</h2>
        </div>
        <div class="active-filter">{{ $t('activeFilter') }}<strong>{{ selectedCategoryTitle }}</strong></div>
      </div>
      <div class="category-metric-grid">
        <button
          v-for="item in categoryMetrics"
          :key="item.name"
          type="button"
          class="metric-card"
          :class="{ active: selectedCategory === item.name }"
          @click="selectCategory(item.name)"
          @dblclick="showCategoryDetail(item.name)"
        >
          <div class="metric-title"><span class="metric-dot" :style="{ backgroundColor: item.color }"></span>{{ term(item.name) }}</div>
          <div class="metric-main">{{ item.shopsCount }}</div>
          <div class="metric-sub">
            <strong>{{ money0.format(item.amount) }}</strong>
          </div>
        </button>
      </div>
    </section>

    <section class="kpi-modern-grid">
      <article class="report-card kpi-card pending">
        <div class="kpi-top">
          <span class="kpi-label">{{ $t('pendingPayoutAmount2') }}</span>
          <span class="kpi-icon">$</span>
        </div>
        <div class="kpi-value">{{ money2.format(kpiPendingAmount) }}</div>
      </article>

      <article class="report-card kpi-card">
        <div class="kpi-top">
          <span class="kpi-label">{{ $t('numberOfShopsToPay') }}</span>
          <span class="kpi-icon">#</span>
        </div>
        <div class="kpi-value">{{ kpiShopsToPay }} <small>{{ $t('live') }}</small></div>
      </article>

      <article class="report-card kpi-card">
        <div class="kpi-top">
          <span class="kpi-label">{{ $t('lastPayoutDate2') }}</span>
          <span class="kpi-icon">*</span>
        </div>
        <div class="kpi-value">{{ kpiLastPayout }}</div>
      </article>
    </section>
    <section v-if="!hasData && admin.hasLoaded" class="report-card report-empty" role="status">
      <i class="fa-solid fa-chart-column" aria-hidden="true"></i>
      <h2>{{ $t('adminPanel.reports.emptyTitle') }}</h2>
      <p>{{ $t('adminPanel.reports.emptyText') }}</p>
    </section>

    <div v-if="hasData" class="report-grid">
      <article class="report-card span-2">
        <div class="card-head">
          <h2>{{ $t('totalEarningsNetPayoutsLast6Periods') }}</h2>
        </div>
        <svg class="chart-svg earnings-svg" viewBox="0 0 760 320" @mouseleave="hideBarTooltip">
          <line v-for="n in 5" :key="`by-${n}`" x1="56" :y1="18 + (n - 1) * 62.5" x2="740" :y2="18 + (n - 1) * 62.5"
            stroke="#d9dbe0" stroke-dasharray="4 4" />
          <text v-for="n in 5" :key="`bl-${n}`" x="48" :y="24 + (5 - n) * 62.5" class="axis-label" text-anchor="end">{{
            money0.format((barMax / 4) * (n - 1)) }}</text>
          <g v-for="(row, idx) in earningsSeries" :key="row.label" @mouseenter="showBarTooltip(idx)">
            <rect :x="72 + idx * 113" :y="268 - ((row.earnings / barMax) * 250)" width="18"
              :height="(row.earnings / barMax) * 250" fill="#1639b8" class="bar-shape"
              :style="{ animationDelay: `${chartReady ? idx * 80 : 0}ms`, transformOrigin: `${72 + idx * 113 + 9}px 268px` }"
              @click="showPeriodDetail(row, 'Total Earnings')" />
            <rect :x="95 + idx * 113" :y="268 - ((row.commission / barMax) * 250)" width="18"
              :height="(row.commission / barMax) * 250" fill="#d97706" class="bar-shape"
              :style="{ animationDelay: `${chartReady ? idx * 80 : 0}ms`, transformOrigin: `${95 + idx * 113 + 9}px 268px` }"
              @click="showPeriodDetail(row, 'Platform Commission')" />
            <rect :x="118 + idx * 113" :y="268 - ((row.net / barMax) * 250)" width="18"
              :height="(row.net / barMax) * 250" fill="#16a34a" class="bar-shape"
              :style="{ animationDelay: `${chartReady ? idx * 80 : 0}ms`, transformOrigin: `${118 + idx * 113 + 9}px 268px` }"
              @click="showPeriodDetail(row, 'Net Payout')" />
            <rect :x="66 + idx * 113" y="18" width="70" height="260" fill="transparent" class="bar-hover-hit" />
            <text :x="105 + idx * 113" y="296" class="axis-label x" text-anchor="middle">{{ row.label }}</text>
          </g>
          <g v-if="barTooltipData" class="bar-tooltip">
            <rect :x="barTooltipData.x" :y="barTooltipData.y" :width="barTooltipData.width" :height="barTooltipData.height" rx="11" />
            <text :x="barTooltipData.x + 10" :y="barTooltipData.y + 18" class="tooltip-title">{{ barTooltipData.row.label }}</text>
            <text :x="barTooltipData.x + 10" :y="barTooltipData.y + 40" class="tooltip-net">Net Payout : {{ money0.format(barTooltipData.row.net) }}</text>
            <text :x="barTooltipData.x + 10" :y="barTooltipData.y + 62" class="tooltip-commission">Platform Commission : {{ money0.format(barTooltipData.row.commission) }}</text>
            <text :x="barTooltipData.x + 10" :y="barTooltipData.y + 84" class="tooltip-earnings">Total Earnings : {{ money0.format(barTooltipData.row.earnings) }}</text>
          </g>
        </svg>
        <div class="legend-row">
          <button type="button" class="legend-chip"><span class="dot net"></span>{{ $t('netPayout') }}</button>
          <button type="button" class="legend-chip"><span class="dot commission"></span>{{ $t('platformCommission') }}</button>
          <button type="button" class="legend-chip"><span class="dot earning"></span>{{ $t('totalEarnings') }}</button>
        </div>
      </article>
            <article class="report-card">
        <div class="card-head">
          <h2>{{ $t('payoutDistributionByShopCategory') }}</h2>
        </div>
        <div class="donut-wrap" @mouseleave="hideDonutTooltip">
          <svg class="chart-svg" viewBox="0 0 220 220">
            <circle cx="110" cy="110" r="72" fill="none" stroke="#d9dbe0" stroke-width="16" />
            <g transform="rotate(-90 110 110)">
              <circle v-for="segment in distributionSegments" :key="segment.name" cx="110" cy="110" r="72" fill="none"
                :stroke="segment.color" stroke-width="16" stroke-linecap="round" class="donut-segment"
                :class="{ active: selectedCategory === segment.name }"
                :style="{ strokeDasharray: `${chartReady ? segment.length : 0} ${segment.circumference}`, strokeDashoffset: -segment.offset, transitionDelay: segment.delay }"
                @mouseenter="showDonutTooltip(segment.name)"
                @click="selectCategoryAndDetail(segment.name)" />
            </g>
          </svg>
          <div v-if="donutTooltipData" class="donut-tooltip" :style="{ color: donutTooltipData.color }">
            {{ term(donutTooltipData.name) }} : {{ money0.format(donutTooltipData.amount) }}
          </div>
          <div class="donut-center">
            <div class="donut-value">{{ selectedShare }}%</div>
            <div class="donut-label">{{ selectedCategory === ALL_CATEGORIES ? $t('uiAllCategories') : $t('uiSelected') }}</div>
            <div class="donut-month">{{ monthContext.label }}</div>
          </div>
          <div class="circle-filter-row">
            <button
              v-for="item in categoryCircleFilters"
              :key="`circle-${item.name}`"
              type="button"
              class="circle-filter-btn"
              :class="{ active: selectedCategory === item.name }"
              :title="item.name"
              @mouseenter="showDonutTooltip(item.name)"
              @click="selectCategoryAndDetail(item.name)"
            >
              <span class="circle-filter-core" :style="{ borderColor: item.color, color: item.color }">{{ term(item.short) }}</span>
            </button>
          </div>
        </div>
        <div class="category-list">
          <button
            v-for="item in categoryCircleFilters"
            :key="item.name"
            type="button"
            class="category-chip muted"
            :class="{ active: selectedCategory === item.name, all: item.name === ALL_CATEGORIES }"
            :title="item.name"
            @mouseenter="showDonutTooltip(item.name)"
            @click="selectCategory(item.name)"
          >
            <span class="dot" :style="{ backgroundColor: item.color }"></span>
            {{ item.name === ALL_CATEGORIES ? term(item.name) : `${term(item.name)} (${item.amount})` }}
          </button>
        </div>
      </article>
            <article class="report-card span-2">
        <div class="card-head">
          <h2>{{ $t('pendingPayoutTrendOverTime') }}</h2>
        </div>
        <svg class="chart-svg" viewBox="0 0 760 300">
          <line v-for="n in 5" :key="`ly-${n}`" x1="56" :y1="18 + (n - 1) * 58.5" x2="740" :y2="18 + (n - 1) * 58.5"
            stroke="#d9dbe0" stroke-dasharray="4 4" />
          <text v-for="n in 5" :key="`ll-${n}`" x="48" :y="24 + (5 - n) * 58.5" class="axis-label" text-anchor="end">{{
            money0.format((trendMax / 4) * (n - 1)) }}</text>
          <path
            :d="`M 56 252 ${trendSeries.map((point, idx) => `L ${56 + idx * 97.7} ${252 - ((point.amount / trendMax) * 234)}`).join(' ')}`"
            fill="none" stroke="#1639b8" stroke-width="3" stroke-linecap="round" class="line-main"
            :style="{ strokeDasharray: 1800, strokeDashoffset: chartReady ? 0 : 1800 }" />
          <path
            :d="`M 56 252 ${trendSeries.map((point, idx) => `L ${56 + idx * 97.7} ${252 - ((point.amount / trendMax) * 234)}`).join(' ')} L 740 252 Z`"
            fill="rgba(22, 57, 184, 0.15)" class="line-area" />
          <g v-for="(point, idx) in trendSeries" :key="point.label">
            <circle :cx="56 + idx * 97.7" :cy="252 - ((point.amount / trendMax) * 234)" r="5" class="line-point"
              :style="{ animationDelay: `${idx * 100}ms` }" @click="showTrendDetail(point)" />
            <text :x="56 + idx * 97.7" y="284" class="axis-label x" text-anchor="middle">{{ point.label }}</text>
          </g>
        </svg>
      </article>

      <article class="report-card">
        <div class="card-head">
          <h2>{{ $t('payoutStatus') }}</h2>
        </div>
        <div class="status-wrap">
          <svg class="chart-svg" viewBox="0 0 190 190">
            <circle cx="95" cy="95" r="56" fill="none" stroke="#d9dbe0" stroke-width="16" />
            <g transform="rotate(-90 95 95)">
              <circle v-for="segment in statusSegments" :key="segment.status" cx="95" cy="95" r="56" fill="none"
                :stroke="segment.color" stroke-width="16" stroke-linecap="round" class="status-segment"
                :style="{ strokeDasharray: `${chartReady ? segment.length : 0} ${segment.circumference}`, strokeDashoffset: -segment.offset, transitionDelay: segment.delay }"
                @click="showStatusDetail(segment)" />
            </g>
          </svg>
        </div>
        <div class="status-list">
          <button v-for="item in statusData" :key="item.status" type="button" class="status-item"
            @click="showStatusDetail(item)">
            <span class="dot" :style="{ backgroundColor: item.color }"></span>
            <span class="status-name">{{ statusLabel(item.status) }}</span>
            <span class="status-value">{{ item.percentage }}%</span>
          </button>
        </div>
      </article>
    </div>
        <transition name="modal-fade">
      <div v-if="detailModalVisible" class="detail-backdrop" @click.self="closeDetail">
        <div class="detail-modal">
          <div class="detail-head">
            <div>
              <h3>{{ detailTitle }}</h3>
              <p>{{ detailSubtitle }}</p>
            </div>
            <button class="close-btn" type="button" :aria-label="$t('adminPanel.common.close')" @click="closeDetail">
              <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
          </div>
          <div v-if="detailRows.length === 0" class="detail-empty">{{ $t('noRecordsFoundForThisChartSegment') }}</div>
          <div v-else class="detail-table-wrap">
            <table class="detail-table">
              <thead>
                <tr>
                  <th>{{ $t('shop') }}</th>
                  <th>{{ $t('category') }}</th>
                  <th>{{ $t('status') }}</th>
                  <th>{{ $t('date') }}</th>
                  <th>{{ $t('gross') }}</th>
                  <th>{{ $t('commission') }}</th>
                  <th>{{ $t('net') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in detailRows" :key="`${row.id}-${row.date}-${row.shop}`">
                  <td>{{ row.shop }}</td>
                  <td>{{ term(row.category) }}</td>
                  <td>{{ term(row.status) }}</td>
                  <td>{{ row.date }}</td>
                  <td>{{ money2.format(row.gross) }}</td>
                  <td>{{ money2.format(row.commission) }}</td>
                  <td>{{ money2.format(row.net) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </transition>
  </section>
</template>

<style scoped>
.report-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 40px 20px;
  text-align: center;
  color: #636874;
}

.report-empty i {
  font-size: 1.75rem;
  color: #858a96;
}

.report-empty h2 {
  margin: 0;
  font-size: 1.0625rem;
  color: #14161b;
}

.report-empty p {
  margin: 0;
  max-width: 420px;
  font-size: 1rem;
}

.report-page {
  --bg: #f7f7f9;
  --card: #fff;
  --stroke: #d9dbe0;
  --text: #14161b;
  --muted: #636874;
  --primary: #1639b8;
  --success: #16a34a;
  --warning: #d97706;
  --radius: 6px;
  font-family: var(--font-sans);
  color: var(--text);
  background: transparent;
  padding-bottom: .5rem
}

.report-head {
  margin-bottom: 1rem
}

.report-head h1 {
  margin: 0;
  font-size: 1.45rem
}

.category-overview {
  margin-bottom: 1rem;
}

.category-overview-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
  margin-bottom: .75rem;
}

.category-overview-head h2 {
  margin: 0;
  font-size: 1.2rem;
  color: #23262d;
}

.active-filter {
  color: #636874;
  font-size: 1rem;
}

.active-filter strong {
  color: #23262d;
}

.category-metric-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: .75rem;
}

.metric-card {
  border: 1px solid #d9dbe0;
  background: #f7f7f9;
  border-radius: 6px;
  text-align: left;
  padding: .72rem .8rem;
  cursor: pointer;
  transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease, background 160ms ease;
}

.metric-card:hover {
  transform: translateY(-2px);
}

.metric-card.active {
  background: #1639b8;
  border-color: #1639b8;
  color: #fff;
  box-shadow: none;
}

.metric-title {
  font-size: 0.9375rem;
  font-weight: 700;
  color: #636874;
  display: inline-flex;
  align-items: center;
  gap: .4rem;
}

.metric-card.active .metric-title {
  color: #dde3f9;
}

.metric-dot {
  width: 10px;
  height: 10px;
  border-radius: 999px;
}

.metric-main {
  margin-top: .7rem;
  font-weight: 700;
  font-size: 2rem;
  line-height: 1;
}

.metric-sub {
  margin-top: .35rem;
  display: flex;
  justify-content: flex-end;
  align-items: center;
  gap: .5rem;
  color: #636874;
  font-size: 1rem;
}

.metric-sub strong {
  color: #23262d;
}

.metric-card.active .metric-sub,
.metric-card.active .metric-sub strong {
  color: #fff;
}

.kpi-modern-grid {
  margin-bottom: 1rem;
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1rem;
}

.kpi-card {
  padding-bottom: 1rem;
}

.kpi-card.pending {
  background: #fff;
}

.kpi-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.kpi-label {
  color: #636874;
  font-size: 0.9375rem;
  font-weight: 700;
}

.kpi-icon {
  width: 36px;
  height: 36px;
  border-radius: 4px;
  display: grid;
  place-items: center;
  background: #eef1fc;
  color: #1639b8;
  font-weight: 800;
}

.kpi-value {
  margin-top: .8rem;
  font-size: 2.3rem;
  line-height: 1;
  font-weight: 700;
  color: #23262d;
}

.kpi-value small {
  font-size: 1.0625rem;
  color: #858a96;
  margin-left: .2rem;
}

.report-grid {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(300px, 1fr);
  gap: 1rem
}

.report-card {
  background: var(--card);
  border: 1px solid var(--stroke);
  border-radius: var(--radius);
  padding: 1rem 1rem .85rem;
  box-shadow: 0 14px 30px rgba(15, 36, 64, .06);
  animation: card-in .52s ease both
}

.report-card:nth-child(2) {
  animation-delay: 90ms
}

.report-card:nth-child(3) {
  animation-delay: 150ms
}

.report-card:nth-child(4) {
  animation-delay: 220ms
}

.span-2 {
  grid-column: 1
}

.card-head h2 {
  margin: 0;
  font-size: 1.1rem;
  color: #23262d
}

.chart-svg {
  width: 100%;
  display: block
}

.axis-label {
  font-size: 12px;
  fill: #636874;
  font-weight: 500
}

.axis-label.x {
  font-size: 11px
}

.bar-shape {
  cursor: pointer;
  transition: filter .2s ease;
  animation: bar-grow .62s cubic-bezier(.22, 1, .36, 1) both
}

.bar-shape:hover {
  filter: brightness(.92)
}

.earnings-svg .bar-hover-hit {
  cursor: pointer;
}

.bar-tooltip {
  pointer-events: none;
  animation: tooltip-pop 180ms ease;
}

.bar-tooltip rect {
  fill: rgba(20, 22, 27, 0.92);
  stroke: rgba(133, 138, 150, 0.25);
  stroke-width: 1;
  filter: drop-shadow(0 10px 22px rgba(2, 8, 23, 0.34));
}

.tooltip-title {
  fill: #d9dbe0;
  font-size: 12.5px;
  font-weight: 700;
}

.tooltip-net {
  fill: #16a34a;
  font-size: 12px;
  font-weight: 600;
}

.tooltip-commission {
  fill: #d97706;
  font-size: 12px;
  font-weight: 600;
}

.tooltip-earnings {
  fill: #1639b8;
  font-size: 12px;
  font-weight: 700;
}

.legend-row {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: .5rem;
  padding-bottom: .6rem
}

.legend-chip {
  border: none;
  background: #eef1fc;
  color: #23262d;
  font-weight: 600;
  font-size: 0.9375rem;
  border-radius: 4px;
  padding: .32rem .66rem;
  display: inline-flex;
  align-items: center;
  gap: .35rem
}

.dot {
  width: 10px;
  height: 10px;
  border-radius: 999px;
  display: inline-block
}

.dot.net {
  background: var(--success)
}

.dot.commission {
  background: var(--warning)
}

.dot.earning {
  background: var(--primary)
}

.donut-wrap {
  position: relative;
  width: min(240px, 100%);
  margin: .2rem auto .65rem
}

.circle-filter-row {
  margin-top: .35rem;
  display: flex;
  justify-content: center;
  gap: .45rem;
  flex-wrap: wrap;
}

.circle-filter-btn {
  border: none;
  background: transparent;
  padding: 0;
  cursor: pointer;
  transition: transform 150ms ease;
}

.circle-filter-btn:hover {
  transform: translateY(-2px);
}

.circle-filter-btn.active .circle-filter-core {
  background: #eef1fc;
  box-shadow: none;
}

.circle-filter-core {
  width: 44px;
  height: 44px;
  border-radius: 4px;
  border: 2px solid #1639b8;
  display: grid;
  place-items: center;
  font-size: 0.875rem;
  letter-spacing: .08em;
  font-weight: 800;
  background: #fff;
}

.donut-center {
  position: absolute;
  inset: 0 0 auto;
  aspect-ratio: 1;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  pointer-events: none
}

.donut-value {
  font-weight: 700;
  font-size: 1.1rem
}

.donut-label {
  color: var(--muted);
  font-size: 0.9375rem
}

.donut-month {
  margin-top: .2rem;
  color: #858a96;
  font-size: 0.875rem;
}
.donut-tooltip {
  position: absolute;
  left: 50%;
  bottom: 8px;
  transform: translateX(-50%);
  background: rgba(20, 22, 27, 0.92);
  border: 1px solid rgba(133, 138, 150, 0.26);
  border-radius: 4px;
  padding: .45rem .65rem;
  font-size: 1.0625rem;
  font-weight: 700;
  box-shadow: 0 14px 26px rgba(2, 8, 23, 0.3);
  animation: tooltip-pop 170ms ease;
  z-index: 2;
}

.donut-segment {
  cursor: pointer;
  transition: stroke-dasharray .72s ease, stroke-width .18s ease
}

.donut-segment.active {
  stroke-width: 19
}

.category-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: .5rem;
  margin-top: .25rem
}

.category-chip {
  border: 1px solid transparent;
  background: var(--primary);
  color: #fff;
  padding: .5rem .66rem;
  border-radius: 4px;
  font-size: 0.9375rem;
  font-weight: 600;
  display: inline-flex;
  gap: .42rem;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: transform .14s ease, box-shadow .14s ease, border-color .14s ease
}

.category-chip.muted {
  color: #3c4049;
  background: #d9dbe0
}

.category-chip.all {
  color: #3c4049;
}

.category-chip.active {
  box-shadow: none;
  transform: translateY(-1px);
  border-color: rgba(22, 57, 184, .35)
}

.line-main {
  transition: stroke-dashoffset .85s cubic-bezier(.22, 1, .36, 1)
}

.line-area {
  opacity: 0;
  animation: area-in .68s ease forwards;
  animation-delay: 220ms
}

.line-point {
  fill: #1639b8;
  stroke: #fff;
  stroke-width: 2;
  cursor: pointer;
  opacity: 0;
  animation: point-pop .42s ease forwards
}

.line-point:hover {
  fill: #0f2a8f
}

.status-wrap {
  width: min(200px, 100%);
  margin: 0 auto .35rem
}

.status-segment {
  cursor: pointer;
  transition: stroke-dasharray .72s ease, filter .18s ease
}

.status-segment:hover {
  filter: brightness(.92)
}

.status-list {
  margin-top: .4rem
}

.status-item {
  width: 100%;
  border: none;
  background: transparent;
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  column-gap: .6rem;
  padding: .34rem .2rem;
  color: #23262d;
  cursor: pointer;
  font-weight: 500
}

.status-name {
  text-align: left
}

.status-value {
  font-weight: 700
}

.detail-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(8, 16, 28, .45);
  display: flex;
  justify-content: center;
  align-items: center;
  z-index: 1400;
  padding: 1rem
}

.detail-modal {
  width: min(980px, 100%);
  max-height: 85vh;
  overflow: hidden;
  border-radius: 6px;
  border: 1px solid #d9dbe0;
  background: #fff;
  box-shadow: 0 20px 48px rgba(7, 19, 34, .28)
}

.detail-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: .75rem;
  border-bottom: 1px solid #d9dbe0;
  padding: .9rem 1rem
}

.detail-head h3 {
  margin: 0;
  font-size: 1.1rem
}

.detail-head p {
  margin: .2rem 0 0;
  color: #636874;
  font-size: 1rem
}

.close-btn {
  border: none;
  background: #f1f2f4;
  color: #3c4049;
  font-weight: 700;
  width: 32px;
  height: 32px;
  border-radius: 4px;
  cursor: pointer
}

.detail-empty {
  padding: 1rem;
  color: #636874
}

.detail-table-wrap {
  overflow: auto;
  max-height: calc(85vh - 76px)
}

.detail-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 1rem
}

.detail-table th,
.detail-table td {
  border-bottom: 1px solid #f1f2f4;
  padding: .62rem .7rem;
  text-align: left;
  white-space: nowrap
}

.detail-table th {
  position: sticky;
  top: 0;
  background: #f7f7f9;
  z-index: 1;
  color: #3c4049
}

.detail-table tbody tr:hover {
  background: #f7f7f9
}

.modal-fade-enter-active,
.modal-fade-leave-active {
  transition: opacity .18s ease
}

.modal-fade-enter-from,
.modal-fade-leave-to {
  opacity: 0
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(10px)
  }

  to {
    opacity: 1;
    transform: translateY(0)
  }
}

@keyframes bar-grow {
  from {
    transform: scaleY(.06);
    opacity: .5
  }

  to {
    transform: scaleY(1);
    opacity: 1
  }
}
@keyframes point-pop {
  from {
    opacity: 0;
    transform: scale(.35)
  }

  to {
    opacity: 1;
    transform: scale(1)
  }
}

@keyframes tooltip-pop {
  from {
    opacity: 0;
    transform: translateY(4px) scale(.97);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

@keyframes area-in {
  from {
    opacity: 0
  }

  to {
    opacity: 1
  }
}

@media (max-width:1100px) {
  .category-metric-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .kpi-modern-grid {
    grid-template-columns: 1fr;
  }

  .report-grid {
    grid-template-columns: 1fr
  }

  .span-2 {
    grid-column: auto
  }
}

@media (max-width:700px) {
  .category-overview-head {
    flex-direction: column;
  }

  .category-metric-grid {
    grid-template-columns: 1fr;
  }

  .report-card {
    padding: .85rem .72rem
  }

  .card-head h2 {
    font-size: 1.0625rem
  }

  .category-list {
    grid-template-columns: 1fr
  }
}
</style>
