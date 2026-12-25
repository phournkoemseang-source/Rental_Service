<template>
  <section class="shop-dashboard">
    <!-- Onboarding: No Shop Yet -->
    <div v-if="!hasShop" class="onboarding-card animate-fade-in-up">
      <div class="onboarding-main">
        <div class="onboarding-icon">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="48" height="48">
            <path d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" />
          </svg>
        </div>
        <h2>{{ $t('welcomeToDashboard') }}</h2>
        <p>{{ $t('createYourShopProfileAddVehiclesAndStartReceivingBookingsInJustAFewMinutes') }}</p>
        <button type="button" class="action-btn action-btn--primary" @click="$emit('create-shop')">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
            <path d="M12 5v14M5 12h14"/>
          </svg>{{ $t('createShop') }}</button>
      </div>
    </div>

    <!-- Shop front: the owner's own photo and name -->
    <header v-if="hasShop" class="front">
      <div class="front-text">
        <h2>{{ $t('welcomeBack', { name: ownerName }) }}</h2>
        <p class="front-shop">{{ shop?.name }}</p>
        <p v-if="shop?.address" class="front-address">{{ shop.address }}</p>
        <div class="front-actions">
          <button type="button" class="front-btn front-btn--main" @click="$emit('add-vehicle')">{{ $t('addNewVehicle') }}</button>
          <button type="button" class="front-btn" @click="$emit('navigate', 'my-shop')">{{ $t('manageMyShop') }}</button>
        </div>
      </div>
      <img v-if="shopPhoto && !photoFailed" class="front-photo" :src="shopPhoto" :alt="shop?.name || ''" @error="photoFailed = true" />
      <button v-else type="button" class="front-photo front-photo--empty" @click="$emit('edit-shop')">
        <i class="fa-solid fa-camera" aria-hidden="true"></i>
        {{ $t('shopSetup.addPhoto') }}
      </button>
    </header>

    <!-- Shop not active yet: explain the admin review -->
    <div v-if="hasShop && isShopWaitingReview" class="guide-banner guide-banner--info" role="status">
      <span class="guide-banner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20">
          <circle cx="12" cy="12" r="9"/>
          <path d="M12 7v5l3 2"/>
        </svg>
      </span>
      <div class="guide-banner-text">
        <strong>{{ $t('ownerGuide.reviewTitle') }}</strong>
        <span>{{ $t('ownerGuide.reviewDesc') }}</span>
      </div>
    </div>

    <!-- Bookings waiting for the owner's answer -->
    <div v-if="hasShop && pendingBookings > 0" class="guide-banner guide-banner--warn" role="status">
      <span class="guide-banner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20">
          <rect x="3" y="4" width="18" height="17" rx="2"/>
          <path d="M8 2v4M16 2v4M3 10h18"/>
          <path d="M12 14v3"/>
        </svg>
      </span>
      <div class="guide-banner-text">
        <strong>{{ $t('ownerGuide.pendingTitle', { count: pendingBookings }, pendingBookings) }}</strong>
        <span>{{ $t('ownerGuide.pendingDesc') }}</span>
      </div>
      <button type="button" class="guide-btn guide-btn--primary" @click="$emit('review-pending')">{{ $t('ownerGuide.reviewNow') }}</button>
    </div>

    <!-- Getting started checklist -->
    <div v-if="showGuide && !allDone" class="guide-card" :class="{ 'guide-card--onboarding': !hasShop }">
      <div class="guide-head">
        <div>
          <h3 class="guide-title">{{ $t('ownerGuide.title') }}</h3>
          <p class="guide-subtitle">{{ $t('ownerGuide.subtitle') }}</p>
        </div>
        <span class="guide-count">{{ $t('ownerGuide.progress', { done: doneCount, total: steps.length }) }}</span>
      </div>
      <div class="guide-progress" role="progressbar" :aria-valuenow="doneCount" aria-valuemin="0" :aria-valuemax="steps.length">
        <div class="guide-progress-fill" :style="{ width: `${progressPct}%` }"></div>
      </div>

      <ol class="guide-steps">
        <li
          v-for="(step, idx) in steps"
          :key="step.key"
          class="guide-step"
          :class="{ 'is-done': step.done, 'is-next': nextStep && nextStep.key === step.key }"
        >
          <span class="guide-step-mark" aria-hidden="true">
            <svg v-if="step.done" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" width="16" height="16">
              <polyline points="20 6 9 17 4 12"/>
            </svg>
            <template v-else>{{ idx + 1 }}</template>
          </span>
          <span class="guide-step-icon" aria-hidden="true" v-html="stepIcons[step.key]"></span>
          <div class="guide-step-body">
            <p class="guide-step-title">
              {{ step.title }}
              <span v-if="step.done" class="guide-step-tag guide-step-tag--done">{{ $t('ownerGuide.done') }}</span>
              <span v-else-if="nextStep && nextStep.key === step.key" class="guide-step-tag">{{ $t('ownerGuide.nextStep') }}</span>
            </p>
            <p class="guide-step-desc">{{ step.done ? step.doneDesc : step.desc }}</p>
          </div>
          <button
            v-if="!step.done && step.action"
            type="button"
            class="guide-btn"
            :class="nextStep && nextStep.key === step.key ? 'guide-btn--primary' : 'guide-btn--ghost'"
            :disabled="step.needsShop && !hasShop"
            :title="step.needsShop && !hasShop ? $t('ownerGuide.createShopFirst') : ''"
            @click="step.run()"
          >{{ step.action }}</button>
        </li>
      </ol>
    </div>

    <!-- All steps done: small calm row that can be hidden for good -->
    <div v-else-if="showGuide && allDone" class="guide-banner guide-banner--done" role="status">
      <span class="guide-banner-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" width="20" height="20">
          <polyline points="20 6 9 17 4 12"/>
        </svg>
      </span>
      <div class="guide-banner-text">
        <strong>{{ $t('ownerGuide.allDoneTitle') }}</strong>
        <span>{{ $t('ownerGuide.allDoneDesc') }}</span>
      </div>
      <button type="button" class="guide-btn guide-btn--ghost" @click="dismissGuide">{{ $t('ownerGuide.hide') }}</button>
    </div>

    <!-- Dashboard Content -->
    <div v-if="hasShop" class="dashboard-content">
      <!-- Quick Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-icon stat-icon--blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
              <rect x="3" y="4" width="18" height="17" rx="2"/>
              <path d="M8 2v4M16 2v4M3 10h18"/>
              <path d="m9.5 15 2 2 4-4"/>
            </svg>
          </div>
          <div class="stat-value">{{ totalBookings }}</div>
          <div class="stat-label">{{ $t('totalBookings') }}</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon stat-icon--green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
              <rect x="3" y="6" width="18" height="14" rx="2"/>
              <path d="M3 10h18"/>
              <path d="M16 14h3"/>
            </svg>
          </div>
          <div class="stat-value">${{ formatCurrency(totalEarnings) }}</div>
          <div class="stat-label">{{ $t('totalEarnings') }}</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon stat-icon--orange">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
              <circle cx="6.5" cy="17.5" r="3.5"/>
              <circle cx="17.5" cy="17.5" r="3.5"/>
              <path d="M7 17.5h4.5l2.5-4.5h3.5"/>
              <path d="M14 13h2.8l1.8 3.2"/>
            </svg>
          </div>
          <div class="stat-value">{{ totalVehicles }}</div>
          <div class="stat-label">{{ $t('myVehicles') }}</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon stat-icon--purple">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
              <path d="M12 3l2.8 5.8 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2-4.5-4.4 6.2-.9z"/>
            </svg>
          </div>
          <div class="stat-value">{{ averageRating }}</div>
          <div class="stat-label">{{ $t('rating') }}</div>
        </div>
      </div>

      <div class="dash-columns">
      <section>
      <h3 class="section-title">{{ $t('quickActions') }}</h3>
      <div class="action-cards">
        <button type="button" class="action-card" @click="$emit('navigate', 'bookings')">
          <span class="action-card-icon action-card-icon--green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="28" height="28">
              <rect x="3" y="4" width="18" height="17" rx="2"/>
              <path d="M8 2v4M16 2v4M3 10h18"/>
              <path d="m9.5 15 2 2 4-4"/>
            </svg>
          </span>
          <span class="action-card-title">{{ $t('viewBookings') }}</span>
          <span class="action-card-desc">{{ $t('viewBookingsDesc') }}</span>
        </button>

        <button type="button" class="action-card" @click="$emit('navigate', 'payments')">
          <span class="action-card-icon action-card-icon--purple">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="28" height="28">
              <rect x="3" y="6" width="18" height="14" rx="2"/>
              <path d="M3 10h18"/>
              <path d="M16 14h3"/>
            </svg>
          </span>
          <span class="action-card-title">{{ $t('viewPayments') }}</span>
          <span class="action-card-desc">{{ $t('viewPaymentsDesc') }}</span>
        </button>
      </div>

      </section>
      <section>
      <h3 class="section-title">{{ $t('recentActivity') }}</h3>
      <div class="activity-list">
        <div v-if="isLoading" class="activity-empty">{{ $t('loadingActivity') }}</div>
        <div v-else-if="recentActivity.length === 0" class="activity-empty">
          {{ $t('noActivity') }}
        </div>
        <div v-for="item in recentActivity" :key="item.id" class="activity-item">
          <div class="activity-dot"></div>
          <div class="activity-content">
            <p class="activity-action">{{ item.action }}</p>
            <span class="activity-time">{{ item.time }}</span>
          </div>
        </div>
      </div>
      </section>
      </div>
    </div>
  </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
  hasShop: Boolean,
  shop: { type: Object, default: null },
  ownerName: { type: String, default: '' },
  pendingBookings: { type: Number, default: 0 },
  totalBookings: { type: Number, default: 0 },
  totalEarnings: { type: Number, default: 0 },
  totalVehicles: { type: Number, default: 0 },
  averageRating: { type: [String, Number], default: '—' },
  isLoading: Boolean,
  recentActivity: { type: Array, default: () => [] }
})

const emit = defineEmits(['create-shop', 'edit-shop', 'open-qr', 'add-vehicle', 'review-pending', 'navigate'])

const formatCurrency = (value) => {
  const number = Number(value || 0)
  if (!Number.isFinite(number)) return '0'
  return number.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

// ─── Getting started checklist ──────────────────────────────────
// Every step is detected from the owner's real data, never stored by hand.
const hasValue = (value) => value !== null && value !== undefined && String(value).trim() !== ''

const shopStatus = computed(() => String(props.shop?.status || '').trim().toLowerCase())
const isShopWaitingReview = computed(() => ['pending', 'inactive'].includes(shopStatus.value))

const hasPhoto = computed(() => hasValue(props.shop?.img_url) || hasValue(props.shop?.img_url_full))
const shopPhoto = computed(() => props.shop?.img_url_full || props.shop?.img_url || '')
const photoFailed = ref(false)
watch(shopPhoto, () => { photoFailed.value = false })
const hasPhone = computed(() => hasValue(props.shop?.phone))
const hasLocation = computed(() =>
  hasValue(props.shop?.map_url) || (hasValue(props.shop?.latitude) && hasValue(props.shop?.longitude))
)
const hasQr = computed(() => hasValue(props.shop?.qr_img_url) || hasValue(props.shop?.qr_img_url_full))

const steps = computed(() => [
  {
    key: 'shop',
    done: props.hasShop,
    title: t('ownerGuide.stepShopTitle'),
    desc: t('ownerGuide.stepShopDesc'),
    doneDesc: t('ownerGuide.stepShopDone'),
    action: t('ownerGuide.stepShopAction'),
    needsShop: false,
    run: () => emit('create-shop')
  },
  {
    key: 'profile',
    done: props.hasShop && hasPhoto.value && hasPhone.value && hasLocation.value,
    title: t('ownerGuide.stepProfileTitle'),
    desc: t('ownerGuide.stepProfileDesc'),
    doneDesc: t('ownerGuide.stepProfileDone'),
    action: t('ownerGuide.stepProfileAction'),
    needsShop: true,
    // Open the form on the first thing that is still missing.
    run: () => emit('edit-shop', !hasPhone.value ? 1 : !hasLocation.value ? 2 : 3)
  },
  {
    key: 'qr',
    done: props.hasShop && hasQr.value,
    title: t('ownerGuide.stepQrTitle'),
    desc: t('ownerGuide.stepQrDesc'),
    doneDesc: t('ownerGuide.stepQrDone'),
    action: t('ownerGuide.stepQrAction'),
    needsShop: true,
    run: () => emit('open-qr')
  },
  {
    key: 'vehicle',
    done: props.hasShop && props.totalVehicles > 0,
    title: t('ownerGuide.stepVehicleTitle'),
    desc: t('ownerGuide.stepVehicleDesc'),
    doneDesc: t('ownerGuide.stepVehicleDone'),
    action: t('ownerGuide.stepVehicleAction'),
    needsShop: true,
    run: () => emit('add-vehicle')
  },
  {
    key: 'booking',
    done: props.hasShop && props.totalBookings > 0,
    title: t('ownerGuide.stepBookingTitle'),
    desc: t('ownerGuide.stepBookingDesc'),
    doneDesc: t('ownerGuide.stepBookingDone'),
    // Nothing to click while waiting — customers find the shop on their own.
    action: '',
    needsShop: true,
    run: () => emit('navigate', 'bookings')
  }
])

const doneCount = computed(() => steps.value.filter((step) => step.done).length)
const allDone = computed(() => doneCount.value === steps.value.length)
const progressPct = computed(() => Math.round((doneCount.value / steps.value.length) * 100))
const nextStep = computed(() => steps.value.find((step) => !step.done) || null)

// Hiding the finished checklist is remembered per shop on this device.
const guideKey = computed(() => (props.shop?.id ? `shop-guide-dismissed-${props.shop.id}` : ''))
const readDismissed = () => {
  if (!guideKey.value) return false
  try {
    return localStorage.getItem(guideKey.value) === '1'
  } catch {
    return false
  }
}
const dismissed = ref(readDismissed())
watch(guideKey, () => { dismissed.value = readDismissed() })

const showGuide = computed(() => !(allDone.value && dismissed.value))

const dismissGuide = () => {
  dismissed.value = true
  if (!guideKey.value) return
  try {
    localStorage.setItem(guideKey.value, '1')
  } catch {
    // Storage blocked (private mode): hiding still works for this visit.
  }
}

// Simple line icons (static markup) for each step.
const stepIcons = {
  shop: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9"/><path d="M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0z"/><path d="M5 13v8h14v-8"/><path d="M10 21v-4h4v4"/></svg>',
  profile: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>',
  qr: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/></svg>',
  vehicle: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="6.5" cy="17.5" r="3.5"/><circle cx="17.5" cy="17.5" r="3.5"/><path d="M7 17.5h4.5l2.5-4.5h3.5"/><path d="M14 13h2.8l1.8 3.2"/></svg>',
  booking: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/><path d="m9.5 15 2 2 4-4"/></svg>'
}
</script>

<style scoped>
.shop-dashboard {
  padding: 0;
  max-width: 100%;
  margin: 0;
}

/* ─── Onboarding — Clean Hero ──────────────────────────────────── */
.onboarding-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  padding: 40px 32px 36px;
  margin-bottom: 16px;
  background: #ffffff;
  border-radius: 6px;
  border: 1px solid #eef0f4;
  width: 100%;
  position: relative;
  overflow: hidden;
  box-shadow: 0 4px 24px rgba(0, 0, 0, 0.06);
}

.onboarding-card::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 4px;
  background: #1639b8;
}

.onboarding-main {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0;
  margin-bottom: 0;
}

.onboarding-icon {
  width: 72px;
  height: 72px;
  border-radius: 6px;
  background: #1639b8;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  box-shadow: none;
  margin-bottom: 20px;
}

.onboarding-icon svg {
  width: 32px;
  height: 32px;
}

.onboarding-card h2 {
  font-size: 1.5rem;
  font-weight: 800;
  color: #14161b;
  margin: 0 0 12px;
  letter-spacing: -0.02em;
}

.onboarding-card p {
  font-size: 1rem;
  color: #4c505b;
  max-width: 460px;
  margin: 0 0 28px;
  line-height: 1.6;
}

.action-btn {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  padding: 14px 32px;
  border-radius: 6px;
  font-weight: 700;
  font-size: 1rem;
  cursor: pointer;
  border: none;
  transition: all 250ms ease;
}

.action-btn--primary {
  background: #1639b8;
  color: #fff;
  box-shadow: none;
}

.action-btn--primary:hover {
  transform: translateY(-3px) scale(1.02);
  box-shadow: none;
}

.action-btn--primary:active {
  transform: translateY(-1px) scale(0.98);
}

.action-btn svg {
  transition: transform 0.2s ease;
}

.action-btn--primary:hover svg {
  transform: rotate(90deg);
}

/* ─── Stepper Track ───────────────────────────────────────────── */
.stepper-track {
  width: 100%;
  max-width: 720px;
  background: #f7f7f9;
  border-radius: 16px;
  padding: 24px 20px;
  border: 1px solid #eef0f4;
}

/* ─── Stepper ─────────────────────────────────────────────────── */
.onboarding-steps {
  display: flex;
  align-items: flex-start;
  justify-content: center;
  gap: 0;
  margin-top: 0;
  width: 100%;
  max-width: 640px;
}

.step {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  flex: 1;
  position: relative;
}

.step-circle {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: #1639b8;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 700;
  font-size: 1rem;
  flex-shrink: 0;
  z-index: 1;
  box-shadow: none;
}

.step-label {
  font-size: 0.9375rem;
  color: #3c4049;
  font-weight: 600;
  text-align: center;
  line-height: 1.4;
  padding: 0 6px;
}

.step-line {
  position: absolute;
  top: 20px;
  left: 50%;
  width: 100%;
  height: 2px;
  background: #c3c6cd;
  z-index: 0;
}

.step:last-child .step-line {
  display: none;
}

/* ─── Getting started guide ──────────────────────────────────── */
.guide-banner {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  border-radius: 6px;
  border: 1px solid #dde3f9;
  background: #eef1fc;
  margin-bottom: 16px;
}

.guide-banner-icon {
  width: 36px;
  height: 36px;
  border-radius: 4px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  background: #dde3f9;
  color: #1639b8;
}

.guide-banner-text {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.guide-banner-text strong {
  font-size: 1rem;
  color: #14161b;
}

.guide-banner-text span {
  font-size: 0.9375rem;
  color: #4c505b;
  line-height: 1.45;
}

.guide-banner--warn {
  background: #fffbeb;
  border-color: #fde68a;
}

.guide-banner--warn .guide-banner-icon {
  background: #fef3c7;
  color: #d97706;
}

.guide-banner--done {
  background: #f0fdf4;
  border-color: #bbf7d0;
}

.guide-banner--done .guide-banner-icon {
  background: #dcfce7;
  color: #16a34a;
}

.guide-card {
  background: #fff;
  border: 1px solid #d9dbe0;
  border-radius: 6px;
  padding: 18px 18px 8px;
  margin-bottom: 24px;
}

.guide-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.guide-title {
  font-size: 1.0625rem;
  font-weight: 800;
  color: #14161b;
  margin: 0 0 2px;
}

.guide-subtitle {
  font-size: 0.9375rem;
  color: #636874;
  margin: 0;
}

.guide-count {
  flex-shrink: 0;
  font-size: 0.9375rem;
  font-weight: 700;
  color: #1639b8;
  background: #eef1fc;
  border-radius: 4px;
  padding: 4px 10px;
}

.guide-progress {
  height: 8px;
  border-radius: 999px;
  background: #f1f2f4;
  overflow: hidden;
  margin-bottom: 8px;
}

.guide-progress-fill {
  height: 100%;
  border-radius: inherit;
  background: #1639b8;
  transition: width 400ms ease;
}

.guide-steps {
  list-style: none;
  margin: 0;
  padding: 0;
}

.guide-step {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 4px;
  border-bottom: 1px solid #f1f2f4;
}

.guide-step:last-child {
  border-bottom: none;
}

.guide-step.is-next {
  background: #f7f7f9;
  border-radius: 4px;
  padding: 12px 10px;
  border-bottom-color: transparent;
}

.guide-step-mark {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.9375rem;
  font-weight: 700;
  border: 2px solid #c3c6cd;
  color: #636874;
  background: #fff;
}

.guide-step.is-next .guide-step-mark {
  border-color: #1639b8;
  color: #1639b8;
}

.guide-step.is-done .guide-step-mark {
  border-color: #16a34a;
  background: #16a34a;
  color: #fff;
}

.guide-step-icon {
  width: 34px;
  height: 34px;
  border-radius: 4px;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #eef1fc;
  color: #1639b8;
}

.guide-step-icon :deep(svg) {
  width: 18px;
  height: 18px;
}

.guide-step.is-done .guide-step-icon {
  background: #f1f2f4;
  color: #858a96;
}

.guide-step-body {
  flex: 1;
  min-width: 0;
}

.guide-step-title {
  margin: 0 0 2px;
  font-size: 1rem;
  font-weight: 700;
  color: #14161b;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}

.guide-step.is-done .guide-step-title {
  color: #636874;
}

.guide-step-desc {
  margin: 0;
  font-size: 0.9375rem;
  color: #636874;
  line-height: 1.45;
}

.guide-step-tag {
  font-size: 0.875rem;
  font-weight: 700;
  color: #1639b8;
  background: #dde3f9;
  border-radius: 4px;
  padding: 2px 8px;
}

.guide-step-tag--done {
  color: #16a34a;
  background: #dcfce7;
}

.guide-btn {
  flex-shrink: 0;
  font-family: inherit;
  font-size: 0.9375rem;
  font-weight: 700;
  border-radius: 4px;
  padding: 9px 14px;
  cursor: pointer;
  border: 1px solid transparent;
  transition: background 180ms ease, border-color 180ms ease, color 180ms ease;
  white-space: nowrap;
}

.guide-btn--primary {
  background: #1639b8;
  color: #fff;
}

.guide-btn--primary:hover:not(:disabled) {
  background: #0f2a8f;
}

.guide-btn--ghost {
  background: #fff;
  color: #1639b8;
  border-color: #dde3f9;
}

.guide-btn--ghost:hover:not(:disabled) {
  background: #eef1fc;
}

.guide-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.guide-btn:focus-visible {
  outline: 2px solid #1639b8;
  outline-offset: 2px;
}

/* ─── Stats Grid ─────────────────────────────────────────────── */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  margin-bottom: 24px;
}

.stat-card {
  background: #fff;
  border-radius: 6px;
  border: 1px solid #d9dbe0;
  padding: 14px 16px;
  text-align: center;
  transition: transform 200ms ease, box-shadow 200ms ease;
}

.stat-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
}

.stat-icon {
  width: 32px;
  height: 32px;
  margin: 0 auto 8px;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.stat-icon--blue { background: #eef1fc; color: #1639b8; }
.stat-icon--green { background: #f0fdf4; color: #16a34a; }
.stat-icon--orange { background: #fffbeb; color: #d97706; }
.stat-icon--purple { background: #eef1fc; color: #1639b8; }

.stat-value {
  font-size: 1.15rem;
  font-weight: 800;
  color: #14161b;
  line-height: 1.1;
  margin-bottom: 2px;
}

.stat-label {
  font-size: 0.875rem;
  font-weight: 600;
  color: #858a96;
}

/* ─── Section Title ──────────────────────────────────────────── */
.section-title {
  font-size: 1rem;
  font-weight: 700;
  color: #14161b;
  margin-bottom: 12px;
}

/* ─── Action Cards Grid ──────────────────────────────────────── */
.action-cards {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 12px;
  margin-bottom: 24px;
}

.action-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding: 16px;
  background: #fff;
  border-radius: 6px;
  border: 1px solid #d9dbe0;
  cursor: pointer;
  transition: all 200ms ease;
  text-align: left;
  font-family: inherit;
}

.action-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 6px 18px rgba(0, 0, 0, 0.07);
  border-color: #1639b8;
}

.action-card-icon {
  width: 36px;
  height: 36px;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.action-card-icon svg {
  width: 20px;
  height: 20px;
}

.action-card-icon--blue { background: #eef1fc; color: #1639b8; }
.action-card-icon--green { background: #f0fdf4; color: #16a34a; }
.action-card-icon--orange { background: #fffbeb; color: #d97706; }
.action-card-icon--purple { background: #eef1fc; color: #1639b8; }

.action-card-title {
  font-size: 0.9375rem;
  font-weight: 700;
  color: #14161b;
}

.action-card-desc {
  font-size: 0.875rem;
  color: #636874;
  line-height: 1.4;
}

/* ─── Activity List ──────────────────────────────────────────── */
.activity-list {
  background: #fff;
  border-radius: 6px;
  border: 1px solid #d9dbe0;
  padding: 12px;
}

.activity-empty {
  text-align: center;
  padding: 24px;
  color: #858a96;
  font-size: 0.9375rem;
}

.activity-item {
  display: flex;
  gap: 10px;
  padding: 8px 0;
  border-bottom: 1px solid #f1f2f4;
}

.activity-item:last-child {
  border-bottom: none;
}

.activity-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #1639b8;
  margin-top: 4px;
  flex-shrink: 0;
}

.activity-content {
  flex: 1;
}

.activity-action {
  font-size: 0.9375rem;
  color: #23262d;
  margin-bottom: 2px;
}

.activity-time {
  font-size: 0.875rem;
  color: #858a96;
}

/* ─── Responsive ─────────────────────────────────────────────── */
@media (max-width: 768px) {
  .guide-step {
    flex-wrap: wrap;
  }
  .guide-step .guide-btn {
    margin-left: 40px;
    width: calc(100% - 40px);
  }
  .guide-step-icon {
    display: none;
  }
  .guide-banner {
    flex-wrap: wrap;
  }
  .guide-banner .guide-btn {
    width: 100%;
  }
  .stats-grid {
    grid-template-columns: repeat(2, 1fr);
  }
  .action-cards {
    grid-template-columns: 1fr;
  }
  .onboarding-card {
    padding: 36px 20px 44px;
    border-radius: 6px;
  }
  .onboarding-card h2 {
    font-size: 1.3rem;
  }
  .onboarding-card p {
    font-size: 1rem;
  }
  .stepper-track {
    padding: 20px 14px;
    border-radius: 14px;
  }
  .onboarding-steps {
    flex-direction: column;
    align-items: center;
    gap: 14px;
    width: 100%;
    max-width: 280px;
  }
  .step {
    flex-direction: row;
    justify-content: center;
    width: 100%;
    gap: 10px;
  }
  .step-line {
    display: none;
  }
  .onboarding-icon {
    width: 64px;
    height: 64px;
  }
  .onboarding-icon svg {
    width: 28px;
    height: 28px;
  }
  .action-btn {
    padding: 12px 24px;
    font-size: 1rem;
  }
  .step-circle {
    width: 36px;
    height: 36px;
    font-size: 0.9375rem;
  }
}

@media (max-width: 480px) {
  .stats-grid {
    grid-template-columns: 1fr;
  }
  .stat-card {
    display: flex;
    align-items: center;
    gap: 12px;
    text-align: left;
    padding: 12px;
  }
  .stat-icon {
    margin: 0;
  }
  .stat-value {
    font-size: 1.0625rem;
  }
  .shop-dashboard {
    padding: 10px;
  }
}

/* ─── Shop front and ruled lists (same look as the home page) ─── */
.front { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 42%); min-height: 270px; margin-bottom: 28px; overflow: hidden; border-radius: 6px; background: #1639b8; color: #fff; }
.front-text { display: flex; flex-direction: column; align-items: flex-start; justify-content: center; padding: 32px 36px; }
.front h2 { margin: 0 0 10px; font-family: var(--font-serif); font-size: clamp(1.7rem, 2.6vw, 2.4rem); font-weight: 400; line-height: 1.3; color: #fff; text-wrap: balance; }
.front p { margin: 0; color: #fff; }
.front .front-shop { font-size: 1.2rem; font-weight: 600; }
.front .front-address { font-size: 1.0625rem; color: #dde3f9; }
.front-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
.front-btn { min-height: 48px; padding: 0 20px; font: inherit; font-size: 1.0625rem; font-weight: 600; color: #fff; cursor: pointer; border: 1px solid rgba(255, 255, 255, 0.6); border-radius: 4px; background: transparent; }
.front-btn:hover { background: rgba(255, 255, 255, 0.12); }
.front-btn--main, .front-btn--main:hover { color: #14161b; border-color: #ffd02e; background: #ffd02e; }
.front-btn:focus-visible, .front-photo--empty:focus-visible { outline: 3px solid #ffd02e; outline-offset: 2px; }
.front-photo { display: block; width: 100%; height: 100%; min-height: 0; max-height: 340px; object-fit: cover; }
.front-photo--empty { max-height: none; display: grid; place-content: center; justify-items: center; gap: 12px; padding: 24px; font: inherit; font-size: 1.0625rem; font-weight: 600; color: #fff; cursor: pointer; border: 0; background: #0f2a8f; }
.front-photo--empty i { font-size: 2rem; color: #ffd02e; }

.guide-card { padding: 0; border: 0; border-radius: 0; background: transparent; }
.guide-title, .section-title { font-family: var(--font-serif); font-size: 1.45rem; font-weight: 400; line-height: 1.4; color: var(--o-ink); }
.guide-subtitle, .guide-step-desc { font-size: 1rem; color: var(--o-muted); }
.guide-steps { border-top: 2px solid var(--o-rule); }
.guide-step, .guide-step.is-next { padding: 16px 0; border-radius: 0; border-bottom: 1px solid var(--o-line); background: transparent; }
.guide-step-title, .guide-banner-text strong { font-size: 1.0625rem; color: var(--o-ink); }
.guide-step-tag { text-transform: none; letter-spacing: 0; }
.guide-step-icon { display: none; }
.guide-step-mark { width: 34px; height: 34px; }
.guide-progress { height: 6px; margin-bottom: 18px; }

.dash-columns { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 48px; }
.section-title { margin: 0 0 12px; }
.action-cards { grid-template-columns: minmax(0, 1fr); gap: 0; margin: 0; border-top: 2px solid var(--o-rule); }
.dash-columns .action-card { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 2px 16px; align-items: center; padding: 18px 0; border: 0; border-bottom: 1px solid var(--o-line); border-radius: 0; background: transparent; box-shadow: none; transform: none; }
.action-card-icon { grid-row: 1 / 3; width: 46px; height: 46px; background: var(--o-tint); color: var(--o-tint-text); }
.action-card-title { font-size: 1.0625rem; color: var(--o-ink); }
.action-card:hover .action-card-title { text-decoration: underline; text-underline-offset: 4px; }
.action-card-desc { font-size: 1rem; color: var(--o-muted); }
.dash-columns .activity-list { padding: 0; border: 0; border-top: 2px solid var(--o-rule); border-radius: 0; background: transparent; }
.activity-item { padding: 14px 0; border-color: var(--o-line); }
.activity-dot { display: none; }
.activity-content { display: flex; justify-content: space-between; gap: 16px; }
.activity-action { margin: 0; font-size: 1.0625rem; color: var(--o-ink); }
.activity-time { flex: none; font-size: 1rem; color: var(--o-muted); }

@media (max-width: 1000px) {
  .dash-columns { grid-template-columns: minmax(0, 1fr); gap: 32px; }
}
@media (max-width: 768px) {
  .shop-dashboard { padding: 0; }
  .front { grid-template-columns: minmax(0, 1fr); min-height: 0; }
  .front-photo { order: -1; height: 190px; }
  .front-photo--empty { height: 130px; }
  .front-text { padding: 22px 20px 24px; }
  .front-btn { flex: 1 1 auto; }
  .guide-step .guide-btn { width: calc(100% - 46px); margin-left: 46px; }
}
</style>
