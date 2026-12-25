<script setup>
import { localDate, term } from '@/utils/localize'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ratingApi, shopApi, vehicleApi } from '@/services/api'
import { haversineDistanceKm, getUserSavedLocation } from '@/utils/shopLocation'
import UserNavbar from '@/components/UserNavbar.vue'
import CommonFooter from '@/components/CommonFooter.vue'
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue'

const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()

// Neutral local placeholder (no hot-linked stock photos)
const PLACEHOLDER_IMAGE =
  'data:image/svg+xml;utf8,' +
  encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="400" height="300" fill="#f1f2f4"/><g fill="none" stroke="#858a96" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"><circle cx="130" cy="190" r="38"/><circle cx="270" cy="190" r="38"/><path d="M130 190l45-70h50l45 70M175 120h-25M225 120l20-25h25"/></g></svg>'
  )
const onImageError = (event) => {
  if (event?.target && event.target.src !== PLACEHOLDER_IMAGE) event.target.src = PLACEHOLDER_IMAGE
}

// Local (Cambodia) calendar date as YYYY-MM-DD; toISOString() would shift to UTC.
const toLocalYmd = (date) => {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}
const parseYmd = (value) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) return null
  const [y, m, d] = String(value).split('-').map(Number)
  return new Date(y, m - 1, d)
}
const addDaysYmd = (ymd, n) => {
  const date = parseYmd(ymd) || new Date()
  date.setDate(date.getDate() + n)
  return toLocalYmd(date)
}

const vehicleStatusLabel = (status) => {
  const key = String(status || 'available').toLowerCase()
  const map = {
    available: 'vehicleStatusAvailable',
    active: 'vehicleStatusAvailable',
    rented: 'vehicleStatusRented',
    booked: 'vehicleStatusRented',
    maintenance: 'vehicleStatusMaintenance',
    inactive: 'vehicleStatusUnavailable',
    unavailable: 'vehicleStatusUnavailable'
  }
  return map[key] ? t(map[key]) : String(status)
}

const vehicle = ref(null)
const shop = ref(null)
const loading = ref(true)
const error = ref(null)

const selectedImageIdx = ref(0)
const pickupDate = ref('')
const dropoffDate = ref('')
const includeInsurance = ref(false)

// ── Helpers ──

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || `${window.location.origin}/api`
const API_ROOT = API_BASE_URL.replace(/\/api\/?$/, '')

const resolveImage = (url) => {
  if (!url || typeof url !== 'string') return ''
  if (/^(https?:\/\/|data:|blob:)/i.test(url)) return url
  const clean = url.replace(/^\/+/, '')
  if (clean.startsWith('storage/')) return `${API_ROOT}/${clean}`
  return `${API_ROOT}/storage/${clean}`
}

const getVehicleImages = () => {
  const v = vehicle.value
  if (!v) return []
  const urls = []
  // photo_urls array from backend
  if (v.photo_urls && Array.isArray(v.photo_urls)) {
    v.photo_urls.forEach(u => { if (u) urls.push(resolveImage(u)) })
  }
  // image_url_full or image_url
  const single = v.image_url_full || v.image_url
  if (single && !urls.includes(resolveImage(single))) urls.push(resolveImage(single))
  // photos JSON field
  if (v.photos) {
    try {
      const parsed = typeof v.photos === 'string' ? JSON.parse(v.photos) : v.photos
      if (Array.isArray(parsed)) {
        parsed.forEach(u => {
          const r = resolveImage(u)
          if (r && !urls.includes(r)) urls.push(r)
        })
      }
    } catch { /* ignore */ }
  }
  if (!urls.length) {
    urls.push(PLACEHOLDER_IMAGE)
  }
  return urls
}

const images = computed(() => getVehicleImages())
const mainImage = computed(() => images.value[selectedImageIdx.value] || images.value[0] || '')

const minDate = computed(() => toLocalYmd(new Date()))

const days = computed(() => {
  const s = parseYmd(pickupDate.value)
  const e = parseYmd(dropoffDate.value)
  if (!s || !e) return 0
  const diff = Math.round((e.getTime() - s.getTime()) / 86400000)
  return diff > 0 ? diff : 0
})

// Same maths as checkout and the server: daily rate × days, flat insurance (opt-in) and taxes.
const dailyRate = computed(() => Number(vehicle.value?.price_per_day ?? vehicle.value?.price ?? 0))
const subtotal = computed(() => days.value * dailyRate.value)
const insuranceFee = computed(() => Number(vehicle.value?.insurance_fee ?? 0) || 0)
const insurance = computed(() => (includeInsurance.value && insuranceFee.value > 0 ? insuranceFee.value : 0))
const taxes = computed(() => Number(vehicle.value?.taxes_fee ?? 0) || 0)
const totalAmount = computed(() => subtotal.value + insurance.value + taxes.value)

const shopRating = computed(() => {
  if (!shop.value) return null
  const r = Number(shop.value?.average_rating ?? shop.value?.rating ?? 0)
  return r > 0 ? r.toFixed(1) : null
})

const shopAddress = computed(() => {
  if (!shop.value) return ''
  return shop.value?.address || shop.value?.location || shop.value?.city?.name || ''
})

const shopPhoneClean = computed(() => {
  if (!shop.value?.phone) return ''
  const digits = String(shop.value.phone).replace(/[^\d]/g, '')
  if (digits.startsWith('0')) return '855' + digits.slice(1)
  return digits
})

const userLocation = computed(() => getUserSavedLocation())

const shopDistanceText = computed(() => {
  const s = shop.value
  if (!s) return ''
  const lat = Number(s.latitude)
  const lng = Number(s.longitude)
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return ''
  const ul = userLocation.value
  if (!ul) return ''
  const km = haversineDistanceKm(ul.lat, ul.lng, lat, lng)
  if (km < 1) return t('distanceAway', { distance: `${Math.round(km * 1000)} m` })
  if (km < 10) return t('distanceAway', { distance: `${km.toFixed(1)} km` })
  return t('distanceAway', { distance: `${Math.round(km)} km` })
})

// ── Map URL ──

const mapEmbedUrl = computed(() => {
  const s = shop.value
  if (!s) return ''
  const lat = Number(s.latitude)
  const lng = Number(s.longitude)
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return ''
  // OpenStreetMap embed with marker pin
  const padding = 0.01
  const minLat = lat - padding
  const maxLat = lat + padding
  const minLng = lng - padding
  const maxLng = lng + padding
  return `https://www.openstreetmap.org/export/embed.html?bbox=${minLng},${minLat},${maxLng},${maxLat}&layer=mapnik&marker=${lat},${lng}`
})

const googleMapsUrl = computed(() => {
  const s = shop.value
  if (!s) return ''
  const lat = Number(s.latitude)
  const lng = Number(s.longitude)
  if (Number.isFinite(lat) && Number.isFinite(lng)) {
    return `https://www.google.com/maps?q=${lat},${lng}`
  }
  if (s.address) return `https://www.google.com/maps/search/${encodeURIComponent(s.address)}`
  return ''
})

// ── Actions ──

const selectImage = (idx) => { selectedImageIdx.value = idx }

const bookNow = () => {
  if (days.value <= 0 || !pickupDate.value || pickupDate.value < minDate.value) {
    pickupDate.value = minDate.value
    dropoffDate.value = addDaysYmd(minDate.value, 1)
  }
  const query = {
    startDate: pickupDate.value,
    endDate: dropoffDate.value,
    includeInsurance: insurance.value > 0 ? '1' : '0'
  }
  router.push({ name: 'booking', params: { id: route.params.id }, query })
}

const goBack = () => {
  if (window.history.length > 1) router.back()
  else router.push('/view_shop')
}

// ── Related Vehicles ──

const relatedVehicles = ref([])
const relatedLoading = ref(false)

const loadRelatedVehicles = async (shopId, excludeId) => {
  if (!shopId) return
  relatedLoading.value = true
  try {
    const resp = await vehicleApi.getAll({ shop_id: shopId, per_page: 50 })
    const all = resp?.data?.data || resp?.data || []
    relatedVehicles.value = (Array.isArray(all) ? all : [])
      .filter(v => Number(v.shop_id) === Number(shopId) && Number(v.id) !== Number(excludeId))
      .slice(0, 8)
      .map(v => ({
        id: v.id,
        name: v.name || `${v.brand || ''} ${v.model || ''}`.trim() || t('vehicle2'),
        type: v.type || '',
        price: Number(v.price_per_day ?? v.price ?? 0),
        image: resolveImage(v.image_url_full || v.image_url || '') || PLACEHOLDER_IMAGE,
        status: v.status || 'available'
      }))
  } catch {
    relatedVehicles.value = []
  } finally {
    relatedLoading.value = false
  }
}

// ── Ratings ──

const ratings = ref([])
const ratingsLoading = ref(false)
const avgRating = ref(0)
const totalRatings = ref(0)

const ratingDistribution = computed(() => {
  const dist = { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 }
  ratings.value.forEach(r => {
    const star = Math.round(Number(r.rating))
    if (star >= 1 && star <= 5) dist[star]++
  })
  return dist
})

const formatDate = (dateStr) => {
  if (!dateStr) return ''
  try {
    return localDate(new Date(dateStr), { year: 'numeric', month: 'short', day: 'numeric' })
  } catch { return dateStr }
}

const loadRatings = async (vehicleId) => {
  ratingsLoading.value = true
  ratings.value = []
  avgRating.value = 0
  totalRatings.value = 0
  try {
    const resp = await ratingApi.getVehicleSummary(vehicleId)
    const data = resp?.data || []
    if (data.length > 0) {
      const summary = data[0]
      avgRating.value = Number(summary.average_rating || 0)
      totalRatings.value = Number(summary.total_ratings || 0)
      ratings.value = (summary.ratings || []).slice(0, 20)
    }
  } catch {
    // Reviews are optional; the empty state is shown.
  } finally {
    ratingsLoading.value = false
  }
}

// ── Load Data ──

const loadPage = async () => {
  const vehicleId = Number(route.params.id)
  loading.value = true
  error.value = null
  vehicle.value = null
  shop.value = null
  selectedImageIdx.value = 0
  relatedVehicles.value = []

  if (!vehicleId || !Number.isFinite(vehicleId)) {
    error.value = t('vehicleNotFound')
    loading.value = false
    return
  }

  try {
    const vResp = await vehicleApi.getById(vehicleId)
    const vData = vResp?.data?.data || vResp?.data || null
    if (!vData || !vData.id) {
      error.value = t('vehicleNotFound')
      return
    }
    vehicle.value = vData

    const shopId = Number(vData.shop_id || vData.shop?.id)
    if (shopId) {
      try {
        const sResp = await shopApi.getById(shopId)
        shop.value = sResp?.data?.data || sResp?.data || null
      } catch {
        shop.value = vData.shop || null
      }
    }

    // Default dates: today → tomorrow (local time)
    if (!pickupDate.value || pickupDate.value < minDate.value) {
      pickupDate.value = minDate.value
    }
    if (!dropoffDate.value || dropoffDate.value <= pickupDate.value) {
      dropoffDate.value = addDaysYmd(pickupDate.value, 1)
    }

    loadRatings(vehicleId)
    loadRelatedVehicles(shopId, vehicleId)
  } catch (e) {
    const status = e?.response?.status
    if (status === 404) error.value = t('vehicleNotFound')
    else if (!e?.response) error.value = t('errorNetwork')
    else error.value = t('checkoutLoadError')
  } finally {
    loading.value = false
  }
}

const openRelated = (id) => {
  router.push({ name: 'vehicle-detail', params: { id: String(id) } })
}

// Reload when navigating between vehicles (same component instance is reused).
watch(
  () => route.params.id,
  (id, oldId) => {
    if (!id) return
    if (oldId !== undefined) window.scrollTo({ top: 0, behavior: 'smooth' })
    loadPage()
  },
  { immediate: true }
)
</script>

<template>
  <MobileCustomerLayout :show-back="false" :show-fab="false">
    <UserNavbar :show-back-button="false" :show-fallback-message="false" />
    <div class="vehicle-detail-page">

      <!-- ── Back Button Bar (visible on all screens) ── -->
      <div class="detail-back-bar">
        <button class="btn-back" type="button" @click="goBack">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          <span>{{ $t('back') }}</span>
        </button>
      </div>

      <!-- ── Loading ── -->
      <div v-if="loading" class="state-box">
        <div class="loading-spinner" />
        <p>{{ $t('loadingVehicleDetails') }}</p>
      </div>

      <!-- ── Error ── -->
      <div v-else-if="error" class="state-box error-state">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <p>{{ error }}</p>
        <div class="state-actions">
          <button class="btn-primary" type="button" @click="loadPage">{{ $t('retry') }}</button>
          <button class="btn-back" type="button" @click="goBack">{{ $t('goBack') }}</button>
        </div>
      </div>

      <!-- ── Main Content ── -->
      <template v-else-if="vehicle">
        <div class="detail-layout">
          <!-- Left Column: Images + Map -->
          <div class="detail-left">
            <!-- Main Image -->
            <div class="main-image-wrap">
              <img :src="mainImage" :alt="vehicle.name || $t('vehicle2')" class="main-image" @error="onImageError" />
              <span class="vehicle-status-badge" :class="'status-' + String(vehicle.status || 'available').toLowerCase()">
                {{ vehicleStatusLabel(vehicle.status) }}
              </span>
            </div>

            <!-- Thumbnail Strip -->
            <div v-if="images.length > 1" class="thumb-strip">
              <button
                v-for="(img, idx) in images"
                :key="idx"
                class="thumb-btn"
                :class="{ active: idx === selectedImageIdx }"
                type="button"
                :aria-label="$t('photoN', { n: idx + 1 })"
                @click="selectImage(idx)"
              >
                <img :src="img" alt="" @error="onImageError" />
              </button>
            </div>

            <!-- Shop Location Map -->
            <div v-if="mapEmbedUrl" class="map-card">
              <div class="map-card-header">
                <i class="fa-solid fa-location-dot"></i>
                <span>{{ shop?.name || $t('shopLocation') }}</span>
              </div>
              <div class="map-embed-wrap">
                <iframe
                  :src="mapEmbedUrl"
                  width="100%"
                  height="240"
                  style="border: 0; border-radius: 4px;"
                  loading="lazy"
                  referrerpolicy="no-referrer-when-downgrade"
:title="$t('shopLocation')"
                ></iframe>
              </div>
              <a v-if="googleMapsUrl" :href="googleMapsUrl" target="_blank" rel="noopener" class="map-directions-link">
                <i class="fa-solid fa-arrow-up-right-from-square"></i>{{ $t('openInGoogleMaps') }}</a>
            </div>
          </div>

          <!-- Right Column: Info + Booking -->
          <div class="detail-right">
            <!-- Vehicle Info -->
            <div class="vehicle-head">
              <h1 class="vehicle-title">{{ vehicle.name || [vehicle.brand, vehicle.model].filter(Boolean).join(' ') }}</h1>
              <div class="vehicle-meta-tags">
                <span v-if="vehicle.type" class="meta-tag">{{ term(vehicle.type) }}</span>
                <span v-if="vehicle.brand" class="meta-tag">{{ vehicle.brand }}</span>
                <span v-if="vehicle.transmission" class="meta-tag">{{ term(vehicle.transmission) }}</span>
                <span v-if="vehicle.fuel_type" class="meta-tag">{{ term(vehicle.fuel_type) }}</span>
              </div>
            </div>

            <!-- Price Display -->
            <div class="price-block">
              <span class="price-value">${{ dailyRate }}</span>
              <span class="price-unit">{{ $t('day2') }}</span>
            </div>

            <!-- Shop Info Bar -->
            <div v-if="shop" class="shop-info-bar">
              <div class="shop-info-left">
                <div class="shop-avatar-mini">
                  <img
                    v-if="shop.img_url_full || shop.img_url"
                    :src="shop.img_url_full || shop.img_url"
                    :alt="shop.name"
                    @error="e => e.target.style.display = 'none'"
                  />
                  <i v-else class="fa-solid fa-store"></i>
                </div>
                <div class="shop-info-text">
                  <strong>{{ shop.name }}</strong>
                  <span v-if="shopAddress" class="shop-address-mini">
                    <i class="fa-solid fa-location-dot"></i> {{ shopAddress }}
                  </span>
                  <span v-if="shopDistanceText" class="shop-distance-mini">
                    <i class="fa-solid fa-route"></i> {{ shopDistanceText }}
                  </span>
                  <span v-if="shop.phone" class="shop-phone-mini">
                    <i class="fa-solid fa-phone"></i> {{ shop.phone }}
                  </span>
                </div>
              </div>
              <div class="shop-info-actions">
                <div class="shop-rating-badge" v-if="shopRating">
                  <i class="fa-solid fa-star"></i> {{ shopRating }}
                </div>
                <div v-if="shop.phone" class="shop-contact-btns">
                  <a
                    :href="`https://wa.me/${shopPhoneClean}`"
                    target="_blank"
                    rel="noopener"
                    class="contact-btn whatsapp-btn"
                    :title="$t('chatOnWhatsApp')"
                    :aria-label="$t('chatOnWhatsApp')"
                  >
                    <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WhatsApp
                  </a>
                  <a
                    :href="`tel:${shop.phone}`"
                    class="contact-btn phone-btn"
                    :title="$t('callShop')"
                    :aria-label="$t('callShop')"
                  >
                    <i class="fa-solid fa-phone" aria-hidden="true"></i> {{ $t('callShop') }}
                  </a>
                </div>
              </div>
            </div>

            <!-- Quick Booking Pane -->
            <div class="booking-pane">
              <h3 class="pane-title">{{ $t('quickBooking') }}</h3>

              <div class="date-row">
                <div class="date-field">
                  <label>{{ $t('pickUp') }}</label>
                  <input
                    type="date"
                    v-model="pickupDate"
                    :min="minDate"
                    class="date-input"
                  />
                </div>
                <div class="date-arrow">
                  <i class="fa-solid fa-arrow-right"></i>
                </div>
                <div class="date-field">
                  <label>{{ $t('dropOff') }}</label>
                  <input
                    type="date"
                    v-model="dropoffDate"
                    :min="addDaysYmd(pickupDate || minDate, 1)"
                    class="date-input"
                  />
                </div>
              </div>

              <!-- Insurance Toggle (only when the shop offers insurance) -->
              <label v-if="insuranceFee > 0" class="insurance-toggle">
                <input type="checkbox" v-model="includeInsurance" />
                <span class="toggle-track">
                  <span class="toggle-thumb"></span>
                </span>
                <span class="toggle-label">{{ $t('insurancePerBooking') }} (+${{ insuranceFee.toFixed(2) }})</span>
              </label>

              <!-- Price Breakdown -->
              <div v-if="days > 0" class="price-breakdown">
                <div class="breakdown-row">
                  <span>${{ dailyRate }} × {{ $t('dayCount', days) }}</span>
                  <span>${{ subtotal.toFixed(2) }}</span>
                </div>
                <div v-if="insurance > 0" class="breakdown-row">
                  <span>{{ $t('insurance3') }}</span>
                  <span>${{ insurance.toFixed(2) }}</span>
                </div>
                <div v-if="taxes > 0" class="breakdown-row">
                  <span>{{ $t('taxesFee') }}</span>
                  <span>${{ taxes.toFixed(2) }}</span>
                </div>
                <div class="breakdown-row total-row">
                  <span>{{ $t('total3') }}</span>
                  <span class="total-amount">${{ totalAmount.toFixed(2) }}</span>
                </div>
              </div>
              <p v-else class="select-dates-hint">{{ $t('selectPickupDropOffDatesToSeePrice') }}</p>

              <!-- CTA Buttons -->
              <div class="cta-buttons">
                <button class="btn-book-now" type="button" @click="bookNow">
                  <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                  {{ $t('bookNowWithPrice', { price: totalAmount.toFixed(2) }) }}
                </button>
              </div>
            </div>

            <!-- Specs Grid -->
            <div class="specs-grid">
              <div v-if="vehicle.plate_number" class="spec-item">
                <span class="spec-label">{{ $t('plate') }}</span>
                <span class="spec-value">{{ vehicle.plate_number }}</span>
              </div>
              <div v-if="vehicle.total_vehicles" class="spec-item">
                <span class="spec-label">{{ $t('available') }}</span>
                <span class="spec-value">{{ $t('unitCount', Number(vehicle.total_vehicles)) }}</span>
              </div>
              <div v-if="vehicle.rider_details" class="spec-item">
                <span class="spec-label">{{ $t('riders') }}</span>
                <span class="spec-value">{{ vehicle.rider_details }}</span>
              </div>
              <div v-if="vehicle.taxes_fee" class="spec-item">
                <span class="spec-label">{{ $t('taxesFee') }}</span>
                <span class="spec-value">${{ Number(vehicle.taxes_fee).toFixed(2) }}</span>
              </div>
            </div>

            <!-- Description -->
            <div v-if="vehicle.description" class="description-block">
              <h3>{{ $t('aboutVehicle') }}</h3>
              <p>{{ vehicle.description }}</p>
            </div>

            <!-- ── Reviews Section ── -->
            <div class="reviews-section">
              <div class="reviews-header">
                <h3>
                  <i class="fa-solid fa-star star-filled" aria-hidden="true"></i>{{ $t('reviews') }}</h3>
                <span v-if="!ratingsLoading && totalRatings > 0" class="reviews-summary-badge">
                  {{ avgRating.toFixed(1) }} · {{ $t('reviewCount', totalRatings) }}
                </span>
              </div>

              <!-- Rating Distribution Bars -->
              <div v-if="totalRatings > 0" class="rating-distribution">
                <div v-for="star in [5,4,3,2,1]" :key="star" class="dist-row">
                  <span class="dist-label">{{ star }}<i class="fa-solid fa-star"></i></span>
                  <div class="dist-bar-bg">
                    <div
                      class="dist-bar-fill"
                      :style="{ width: (totalRatings > 0 ? (ratingDistribution[star] / totalRatings) * 100 : 0) + '%' }"
                    ></div>
                  </div>
                  <span class="dist-count">{{ ratingDistribution[star] }}</span>
                </div>
              </div>

              <!-- Loading -->
              <div v-if="ratingsLoading" class="reviews-loading">
                <div class="loading-spinner-sm" />
                <span>{{ $t('loadingReviews') }}</span>
              </div>

              <!-- No reviews -->
              <div v-else-if="totalRatings === 0" class="reviews-empty">
                <i class="fa-regular fa-message"></i>
                <p>{{ $t('noReviewsYetForThisVehicle') }}</p>
              </div>

              <!-- Review List -->
              <div v-else class="review-list">
                <div v-for="review in ratings" :key="review.id" class="review-item">
                  <div class="review-avatar">
                    <img
                      v-if="review.user_profile_picture"
                      :src="review.user_profile_picture"
                      :alt="review.user_name"
                      @error="e => e.target.style.display = 'none'"
                    />
                    <i v-else class="fa-regular fa-user"></i>
                  </div>
                  <div class="review-body">
                    <div class="review-top">
                      <strong class="review-author">{{ review.user_name || $t('anonymous') }}</strong>
                      <span class="review-date">{{ formatDate(review.created_at) }}</span>
                    </div>
                    <div class="review-stars" :aria-label="$t('ratedNOutOf5', { n: Math.round(Number(review.rating)) })">
                      <i
                        v-for="s in 5"
                        :key="s"
                        :class="[
                          'fa-solid fa-star',
                          { 'star-filled': s <= Math.round(Number(review.rating)), 'star-empty': s > Math.round(Number(review.rating)) }
                        ]"
                      ></i>
                    </div>
                    <p v-if="review.comment" class="review-comment">
                      {{ review.comment }}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>

      <!-- ── Related Vehicles ── -->
      <div class="related-section" v-if="!loading && vehicle">
        <template v-if="relatedLoading">
          <div class="related-header">
            <h3>{{ $t('moreFromShop') }}</h3>
          </div>
          <div class="related-loading">
            <div class="loading-spinner-sm" />
            <span>{{ $t('loadingSimilarVehicles') }}</span>
          </div>
        </template>
        <template v-else-if="relatedVehicles.length > 0">
          <div class="related-header">
            <h3>{{ shop?.name ? $t('moreFromShopName', { shop: shop.name }) : $t('moreFromShop') }}</h3>
            <span class="related-count">{{ $t('vehicleCount', relatedVehicles.length) }}</span>
          </div>
          <div class="related-scroll">
            <button
              v-for="rv in relatedVehicles"
              :key="rv.id"
              type="button"
              class="related-card"
              @click="openRelated(rv.id)"
            >
              <div class="related-card-img">
                <img :src="rv.image" :alt="rv.name" @error="onImageError" />
                <span class="related-card-status" :class="'status-' + String(rv.status).toLowerCase()">
                  {{ vehicleStatusLabel(rv.status) }}
                </span>
              </div>
              <div class="related-card-body">
                <strong class="related-card-name">{{ rv.name }}</strong>
                <span v-if="rv.type" class="related-card-type">{{ term(rv.type) }}</span>
                <div class="related-card-price">
                  <span class="related-price-value">${{ rv.price }}</span>
                  <span class="related-price-unit">{{ $t('perDayShort') }}</span>
                </div>
              </div>
            </button>
          </div>
        </template>
      </div>
    </div>
    <CommonFooter />
  </MobileCustomerLayout>
</template>

<style scoped>
.vehicle-detail-page {
  min-height: 100vh;
  background: #fff;
  padding: 0 0 40px;
}

/* ── Loading / Error ── */
.state-box {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  min-height: 60vh;
  gap: 16px;
  color: #4c505b;
}
.state-box p { font-size: 1rem; }
.error-state { color: #dc2626; }
.error-state i { font-size: 2.5rem; }
.loading-spinner {
  width: 40px; height: 40px;
  border: 4px solid #d9dbe0;
  border-top-color: #1639b8;
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
.state-actions {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  justify-content: center;
}
.btn-primary {
  padding: 10px 24px;
  border: none;
  border-radius: 4px;
  background: #1639b8;
  color: #fff;
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
}

/* ── Back Button Bar ── */
.detail-back-bar {
  max-width: 1280px;
  margin: 0 auto;
  padding: 12px 20px 0;
}
.btn-back {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 16px;
  border: none;
  border-radius: 4px;
  background: #fff;
  color: #4c505b;
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
  transition: all 0.2s ease;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
}
.btn-back:hover {
  background: #f7f7f9;
  color: #1639b8;
  transform: translateX(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}
.btn-back i {
  font-size: 0.85rem;
}

@media (max-width: 767px) {
  .detail-back-bar {
    padding: 8px 12px 0;
  }
  .btn-back {
    padding: 6px 12px;
    font-size: 0.85rem;
    background: transparent;
    box-shadow: none;
  }
  .btn-back:hover {
    background: rgba(0,0,0,0.04);
  }
}

/* ── Layout ── */
.detail-layout {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 32px;
  max-width: 1280px;
  margin: 0 auto;
  padding: 24px 20px;
}

@media (max-width: 900px) {
  .detail-layout { grid-template-columns: 1fr; gap: 24px; padding: 16px 12px; }
}

/* ── Left: Images + Map ── */
.detail-left {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.main-image-wrap {
  position: relative;
  border-radius: 6px;
  overflow: hidden;
  background: #f1f2f4;
  aspect-ratio: 4 / 3;
}
.main-image {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.vehicle-status-badge {
  position: absolute;
  top: 12px; right: 12px;
  padding: 5px 14px;
  border-radius: 6px;
  font-size: 0.72rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.status-available, .status-active { background: #dcfce7; color: #16a34a; }
.status-rented { background: #fef3c7; color: #d97706; }
.status-maintenance, .status-inactive { background: #fee2e2; color: #dc2626; }

/* Thumbnails */
.thumb-strip {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  padding: 4px 0;
}
.thumb-btn {
  flex-shrink: 0;
  width: 72px;
  height: 54px;
  border-radius: 4px;
  border: 2px solid transparent;
  overflow: hidden;
  cursor: pointer;
  padding: 0;
  transition: border-color 0.2s;
  background: #d9dbe0;
}
.thumb-btn:hover { border-color: #9db0ec; }
.thumb-btn.active { border-color: #1639b8; }
.thumb-btn img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

/* Map Card */
.map-card {
  background: #fff;
  border-radius: 6px;
  border: 1px solid #d9dbe0;
  overflow: hidden;
}
.map-card-header {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 12px 16px;
  font-weight: 600;
  font-size: 0.9rem;
  color: #14161b;
  border-bottom: 1px solid #f1f2f4;
}
.map-card-header i { color: #1639b8; }
.map-embed-wrap { line-height: 0; }
.map-directions-link {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 10px 16px;
  font-size: 0.82rem;
  color: #1639b8;
  text-decoration: none;
  border-top: 1px solid #f1f2f4;
  font-weight: 500;
}
.map-directions-link:hover { background: #f7f7f9; }

/* ── Right: Info + Booking ── */
.detail-right {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.vehicle-head { }
.vehicle-title {
  font-size: 1.6rem;
  font-weight: 800;
  color: #14161b;
  margin: 0 0 8px;
  line-height: 1.2;
}
.vehicle-meta-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.meta-tag {
  padding: 4px 12px;
  border-radius: 6px;
  background: #eef1fc;
  color: #0f2a8f;
  font-size: 0.78rem;
  font-weight: 600;
}

/* Price */
.price-block {
  display: flex;
  align-items: baseline;
  gap: 4px;
}
.price-value {
  font-size: 2.2rem;
  font-weight: 700;
  color: #14161b;
}
.price-unit {
  font-size: 1rem;
  color: #636874;
  font-weight: 500;
}

/* Shop Info Bar */
.shop-info-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  background: #fff;
  border: 1px solid #d9dbe0;
  border-radius: 6px;
  padding: 14px 16px;
  gap: 12px;
}
.shop-info-left {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}
.shop-avatar-mini {
  width: 48px;
  height: 48px;
  border-radius: 4px;
  background: #f1f2f4;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  overflow: hidden;
  color: #858a96;
  font-size: 1.2rem;
}
.shop-avatar-mini img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.shop-info-text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.shop-info-text strong {
  font-size: 0.95rem;
  color: #14161b;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.shop-address-mini,
.shop-phone-mini,
.shop-distance-mini {
  font-size: 0.78rem;
  color: #636874;
  display: flex;
  align-items: center;
  gap: 4px;
}
.shop-address-mini i,
.shop-phone-mini i,
.shop-distance-mini i {
  color: #1639b8;
  font-size: 0.7rem;
}
.shop-info-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.shop-rating-badge {
  display: flex;
  align-items: center;
  gap: 4px;
  padding: 6px 12px;
  border-radius: 6px;
  background: #fef3c7;
  color: #92400e;
  font-weight: 700;
  font-size: 0.85rem;
  flex-shrink: 0;
}
.shop-rating-badge i { color: #c98a00; }

.shop-contact-btns {
  display: flex;
  gap: 6px;
}
.contact-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  border: none;
  text-decoration: none;
  font-size: 1.05rem;
  transition: all 0.2s ease;
  cursor: pointer;
}
.whatsapp-btn {
  background: #25d366;
  color: #fff;
}
.whatsapp-btn:hover {
  background: #1da851;
  transform: scale(1.1);
  box-shadow: 0 4px 12px rgba(37, 211, 102, 0.35);
}
.phone-btn {
  background: #1639b8;
  color: #fff;
}
.phone-btn:hover {
  background: #0f2a8f;
  transform: scale(1.1);
  box-shadow: none;
}

/* Booking Pane */
.booking-pane {
  background: #fff;
  border: 1px solid #d9dbe0;
  border-radius: 6px;
  padding: 20px;
}
.pane-title {
  font-size: 1.05rem;
  font-weight: 700;
  color: #14161b;
  margin: 0 0 16px;
}

.date-row {
  display: flex;
  align-items: flex-end;
  gap: 8px;
}
.date-field {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.date-field label {
  font-size: 0.78rem;
  font-weight: 600;
  color: #4c505b;
}
.date-input {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid #d9dbe0;
  border-radius: 4px;
  font-size: 0.9rem;
  font-family: inherit;
  color: #14161b;
  background: #fff;
  box-sizing: border-box;
}
.date-input:focus {
  outline: none;
  border-color: #1639b8;
  box-shadow: 0 0 0 3px rgba(22, 57, 184, 0.12);
}
.date-arrow {
  padding-bottom: 10px;
  color: #858a96;
  font-size: 1rem;
}

/* Insurance Toggle */
.insurance-toggle {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: 14px;
  cursor: pointer;
  user-select: none;
}
.insurance-toggle input {
  position: absolute;
  opacity: 0;
  width: 0; height: 0;
}
.toggle-track {
  position: relative;
  width: 40px; height: 22px;
  background: #c3c6cd;
  border-radius: 11px;
  transition: background 0.2s;
  flex-shrink: 0;
}
.toggle-thumb {
  position: absolute;
  top: 2px; left: 2px;
  width: 18px; height: 18px;
  background: #fff;
  border-radius: 50%;
  transition: transform 0.2s;
  box-shadow: 0 1px 3px rgba(0,0,0,0.15);
}
.insurance-toggle input:checked + .toggle-track {
  background: #1639b8;
}
.insurance-toggle input:checked + .toggle-track .toggle-thumb {
  transform: translateX(18px);
}
.toggle-label {
  font-size: 0.85rem;
  color: #4c505b;
  font-weight: 500;
}

/* Price Breakdown */
.price-breakdown {
  margin-top: 16px;
  padding-top: 14px;
  border-top: 1px solid #f1f2f4;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.breakdown-row {
  display: flex;
  justify-content: space-between;
  font-size: 0.88rem;
  color: #4c505b;
}
.breakdown-row.total-row {
  padding-top: 10px;
  border-top: 1px dashed #d9dbe0;
  font-weight: 700;
  font-size: 1rem;
  color: #14161b;
}
.total-amount {
  color: #1639b8;
  font-size: 1.2rem;
  font-weight: 800;
}

.select-dates-hint {
  margin-top: 14px;
  font-size: 0.85rem;
  color: #858a96;
  text-align: center;
}

/* CTA */
.cta-buttons {
  margin-top: 16px;
}
.btn-book-now {
  width: 100%;
  padding: 14px;
  border: none;
  border-radius: 4px;
  background: #1639b8;
  color: #fff;
  font-size: 1.05rem;
  font-weight: 700;
  cursor: pointer;
  font-family: inherit;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  transition: transform 0.15s, box-shadow 0.2s;
  box-shadow: none;
}
.btn-book-now:hover {
  transform: translateY(-2px);
  box-shadow: none;
}
.btn-book-now:active {
  transform: translateY(0);
}

/* Specs Grid */
.specs-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 8px;
}
.spec-item {
  background: #fff;
  border: 1px solid #f1f2f4;
  border-radius: 4px;
  padding: 10px 14px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.spec-label {
  font-size: 0.72rem;
  color: #858a96;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}
.spec-value {
  font-size: 0.9rem;
  font-weight: 600;
  color: #14161b;
}

/* Description */
.description-block {
  background: #fff;
  border: 1px solid #f1f2f4;
  border-radius: 6px;
  padding: 16px;
}
.description-block h3 {
  font-size: 1rem;
  font-weight: 700;
  margin: 0 0 8px;
  color: #14161b;
}
.description-block p {
  font-size: 0.9rem;
  color: #4c505b;
  line-height: 1.6;
  margin: 0;
}

/* ── Reviews Section ── */
.reviews-section {
  background: #fff;
  border: 1px solid #d9dbe0;
  border-radius: 6px;
  padding: 20px;
}
.reviews-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
}
.reviews-header h3 {
  font-size: 1.05rem;
  font-weight: 700;
  margin: 0;
  color: #14161b;
  display: flex;
  align-items: center;
  gap: 6px;
}
.reviews-summary-badge {
  font-size: 0.85rem;
  font-weight: 600;
  color: #4c505b;
  background: #f7f7f9;
  padding: 4px 12px;
  border-radius: 6px;
  white-space: nowrap;
}

/* Distribution */
.rating-distribution {
  display: flex;
  flex-direction: column;
  gap: 5px;
  margin-bottom: 18px;
  padding-bottom: 16px;
  border-bottom: 1px solid #f1f2f4;
}
.dist-row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.dist-label {
  font-size: 0.78rem;
  font-weight: 600;
  color: #4c505b;
  min-width: 28px;
  display: flex;
  align-items: center;
  gap: 3px;
}
.dist-label i { font-size: 0.65rem; color: #c98a00; }
.dist-bar-bg {
  flex: 1;
  height: 6px;
  background: #f1f2f4;
  border-radius: 3px;
  overflow: hidden;
}
.dist-bar-fill {
  height: 100%;
  background: #c98a00;
  border-radius: 3px;
  transition: width 0.4s ease;
}
.dist-count {
  font-size: 0.75rem;
  font-weight: 600;
  color: #858a96;
  min-width: 20px;
  text-align: right;
}

/* Loading */
.reviews-loading {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 20px 0;
  color: #858a96;
  font-size: 0.88rem;
  justify-content: center;
}
.loading-spinner-sm {
  width: 18px; height: 18px;
  border: 2px solid #d9dbe0;
  border-top-color: #1639b8;
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}

/* Empty */
.reviews-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 24px 0;
  color: #858a96;
}
.reviews-empty i { font-size: 1.5rem; }
.reviews-empty p { font-size: 0.88rem; margin: 0; }

/* Review List */
.review-list {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.review-item {
  display: flex;
  gap: 12px;
  padding-bottom: 14px;
  border-bottom: 1px solid #f7f7f9;
}
.review-item:last-child { border-bottom: none; padding-bottom: 0; }
.review-avatar {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: #f1f2f4;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: #858a96;
  overflow: hidden;
  font-size: 1rem;
}
.review-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.review-body {
  flex: 1;
  min-width: 0;
}
.review-top {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 8px;
}
.review-author {
  font-size: 0.88rem;
  color: #14161b;
}
.review-date {
  font-size: 0.72rem;
  color: #858a96;
}
.review-stars {
  display: flex;
  gap: 2px;
  margin: 4px 0 6px;
}
.review-stars i {
  font-size: 0.78rem;
}
.star-filled {
  color: #c98a00;
}
.star-empty {
  color: #d9dbe0;
}
.review-comment {
  font-size: 0.85rem;
  color: #4c505b;
  line-height: 1.5;
  margin: 0;
}

/* ── Related Vehicles Section ── */
.related-section {
  max-width: 1280px;
  margin: 0 auto;
  padding: 0 20px 32px;
}
.related-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
}
.related-header h3 {
  font-size: 1.15rem;
  font-weight: 700;
  margin: 0;
  color: #14161b;
}
.related-count {
  font-size: 0.82rem;
  color: #636874;
  font-weight: 500;
}

.related-loading {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 24px 0;
  color: #858a96;
  font-size: 0.88rem;
  justify-content: center;
}

.related-scroll {
  display: flex;
  gap: 16px;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  scrollbar-width: thin;
  padding-bottom: 8px;
}
.related-scroll::-webkit-scrollbar {
  height: 6px;
}
.related-scroll::-webkit-scrollbar-track {
  background: #f1f2f4;
  border-radius: 3px;
}
.related-scroll::-webkit-scrollbar-thumb {
  background: #c3c6cd;
  border-radius: 3px;
}
.related-scroll::-webkit-scrollbar-thumb:hover {
  background: #858a96;
}

.related-card {
  min-width: 200px;
  max-width: 220px;
  flex-shrink: 0;
  padding: 0;
  text-align: left;
  font: inherit;
  color: inherit;
  display: block;
  scroll-snap-align: start;
  background: #fff;
  border: 1px solid #d9dbe0;
  border-radius: 6px;
  overflow: hidden;
  cursor: pointer;
  transition: all 0.2s ease;
}
.related-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 8px 24px rgba(0,0,0,0.08);
  border-color: #9db0ec;
}

.related-card-img {
  position: relative;
  height: 130px;
  background: #f1f2f4;
  overflow: hidden;
}
.related-card-img img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.related-card-status {
  position: absolute;
  top: 8px; right: 8px;
  padding: 3px 10px;
  border-radius: 6px;
  font-size: 0.62rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.related-card-body {
  padding: 12px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.related-card-name {
  font-size: 0.88rem;
  color: #14161b;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.related-card-type {
  font-size: 0.72rem;
  color: #636874;
  background: #f1f2f4;
  padding: 2px 8px;
  border-radius: 4px;
  align-self: flex-start;
}
.related-card-price {
  display: flex;
  align-items: baseline;
  gap: 2px;
}
.related-price-value {
  font-size: 1.05rem;
  font-weight: 800;
  color: #1639b8;
}
.related-price-unit {
  font-size: 0.72rem;
  color: #858a96;
}

/* ── Responsive ── */
@media (max-width: 768px) {
  .vehicle-title { font-size: 1.35rem; }
  .price-value { font-size: 1.8rem; }
  .specs-grid { grid-template-columns: repeat(2, 1fr); }
  .shop-info-bar { flex-direction: column; align-items: flex-start; }
}
@media (max-width: 480px) {
  .date-row { flex-direction: column; align-items: stretch; }
  .date-arrow { display: none; }
  .thumb-btn { width: 56px; height: 42px; }
  .booking-pane { padding: 16px; }
}

.shop-info-bar { flex-wrap: wrap; gap: 14px; }
.shop-avatar-mini { width: 84px; height: 64px; }
.contact-btn { gap: 8px; width: auto; height: 44px; padding: 0 16px; font-size: 0.95rem; font-weight: 600; text-decoration: none; border-radius: 4px; }
</style>
