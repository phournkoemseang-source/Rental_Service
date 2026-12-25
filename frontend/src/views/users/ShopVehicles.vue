<script setup>
import { term } from '@/utils/localize'
import { whatsappNumber } from '@/utils/phone'
import { API_ORIGIN } from '@/services/apiBase'
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api, { vehicleApi, shopApi, ratingApi } from '@/services/api'
import { readStoredLocation } from '@/utils/locationAccess'
import { extractCoordinatesFromMapUrl, haversineDistanceKm } from '@/utils/shopLocation'
import CommonFooter from '../../components/CommonFooter.vue'
import '../../css/ShopVehicle.css'
import '@/css/customer-responsive.css'
import UserNavbar from '@/components/UserNavbar.vue'
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue'
import { cacheSelectedShop, clearSelectedShopCache } from '@/utils/shopSelectionCache'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

const shopId = computed(() => route.params.id)
const vehicles = ref([])
const selectedCategory = ref('all')
const shop = ref(null)
const shopDisplayName = computed(() => shop.value?.name || '')
const isLoading = ref(true)
const error = ref('')
const shopError = ref('')
const isLoadingShop = ref(false)
const ratingSummaryMap = ref({})
const mapMode = ref('satellite')
const isLocating = ref(false)
const initialLocation = readStoredLocation()
const originCoords = ref(
  initialLocation ? { lat: Number(initialLocation.lat), lng: Number(initialLocation.lng) } : null
)

const shopPhotoBroken = ref(false)
const shopPhotoIndex = ref(0)
const shopPhotos = computed(() => shop.value?.photos_full || [])
const showShopPhoto = (index) => {
  shopPhotoIndex.value = index
  shopPhotoBroken.value = false
}

const getShopImage = () => {
  if (!shop.value) return ''
  // Use img_url_full accessor from backend if available
  if (shop.value.img_url_full) {
    return shop.value.img_url_full
  }
  const img = shop.value.img_url || shop.value.image || shop.value.cover || ''
  if (!img) return ''
  if (/^(https?:\/\/|data:|blob:)/i.test(img)) return img
  const normalized = String(img).replace(/^\/+/, '')
  if (normalized.startsWith('storage/')) return `${getApiOrigin()}/${normalized}`
  return `${getApiOrigin()}/storage/${normalized.replace(/^storage\//, '')}`
}

const getApiOrigin = () => API_ORIGIN

const resolveVehicleImageUrl = (value) => {
  if (!value || typeof value !== 'string') return value
  // If it's already a full URL (http, https, data, blob), return as-is
  if (
    value.startsWith('http://') ||
    value.startsWith('https://') ||
    value.startsWith('blob:') ||
    value.startsWith('data:')
  ) {
    return value
  }
  const clean = value.replace(/^\/+/, '')
  if (clean.startsWith('storage/')) {
    return `${getApiOrigin()}/${clean}`
  }
  return `${getApiOrigin()}/storage/${clean}`
}

const normalizeType = (raw) => {
  const t = String(raw || '').trim().toLowerCase()
  if (!t) return ''
  // Prefer explicit car detection before motorbike keywords
  if (t.includes('car') || t.includes('suv')) return 'car'
  if (t.includes('bicy')) return 'bicycle'
  if (['motorbike', 'motorbikes', 'motor', 'moto', 'motorbike ', 'motorbike-', 'motorcycle', 'motorcycles', 'scooter', 'scooters', 'bike'].some(k => t.includes(k))) {
    return 'motorbike'
  }
  return t
}

const normalizeVehicle = (vehicle) => {
  let parsedPhotos = []
  try {
    if (vehicle.photos) {
      if (Array.isArray(vehicle.photos)) {
        parsedPhotos = vehicle.photos
      } else if (typeof vehicle.photos === 'string') {
        parsedPhotos = JSON.parse(vehicle.photos)
      }
    }
  } catch (e) {
    parsedPhotos = []
  }


  // Priority: image_url_full (backend accessor) > photo_urls > image_url > photos
  let imageUrl = ''
  if (vehicle.image_url_full) {
    imageUrl = vehicle.image_url_full
  } else if (vehicle.photo_urls && Array.isArray(vehicle.photo_urls) && vehicle.photo_urls.length > 0) {
    imageUrl = vehicle.photo_urls[0]
  } else if (vehicle.image_url) {
    imageUrl = vehicle.image_url
  } else if (parsedPhotos.length > 0) {
    imageUrl = parsedPhotos[0]
  }

  const normalizedType = normalizeType(vehicle.type || vehicle.category || vehicle.vehicle_type || vehicle.kind || vehicle.name)

  return {
    id: vehicle.id,
    name: vehicle.name || [vehicle.brand, vehicle.model].filter(Boolean).join(' ') || t('vehicle2'),
    brand: vehicle.brand || '',
    model: vehicle.model || '',
    type: normalizedType,
    plate_number: vehicle.plate_number || vehicle.plate || '',
    price_per_day: Number(vehicle.price_per_day || vehicle.price || 0),
    fuel_type: vehicle.fuel_type || vehicle.fuel || '',
    transmission: vehicle.transmission || '',
    status: vehicle.status || 'available',
    description: vehicle.description || '',
    imageUrl: resolveVehicleImageUrl(imageUrl),
    photos: parsedPhotos,
    photoUrls: vehicle.photo_urls || [],
    rating: typeof vehicle.rating === 'number' || !Number.isNaN(Number(vehicle.rating)) ? Number(vehicle.rating) : null,
    ratingCount: Number(vehicle.rating_count ?? 0),
    total_vehicles: vehicle.total_vehicles ?? 1,
    available_vehicles:
      typeof vehicle.available_vehicles === 'number'
        ? Math.max(0, Math.trunc(vehicle.available_vehicles))
        : null,
    rider_details: vehicle.rider_details || '',
    insurance_fee: vehicle.insurance_fee ?? 0,
    taxes_fee: vehicle.taxes_fee ?? 0
  }
}

// `silent` refreshes keep the current grid on screen (no loading flash).
const fetchVehicles = async ({ silent = false } = {}) => {
  if (!silent) {
    isLoading.value = true
    error.value = ''
  }

  try {
    const bookingsReady = fetchActiveBookings()
    const response = await vehicleApi.getAll({ shop_id: shopId.value, per_page: 500 })
    const data = response.data.data || response.data || []
    vehicles.value = (Array.isArray(data) ? data : [])
      .filter((v) => !v.shop_id || String(v.shop_id) === String(shopId.value))
      .map(normalizeVehicle)
    error.value = ''

    await bookingsReady
  } catch {
    if (!silent) error.value = t('loadVehiclesFailed')
  } finally {
    if (!silent) isLoading.value = false
  }
}

// Fetch active bookings to calculate available vehicles
const activeBookingsMap = ref({})

const fetchActiveBookings = async () => {
  const token = localStorage.getItem('token') || localStorage.getItem('auth_token')
  if (!token) {
    activeBookingsMap.value = {}
    return
  }

  try {
    const response = await api.get('/bookings', { params: { shop_id: shopId.value } })
    const result = response?.data
    const bookings = Array.isArray(result?.data) ? result.data : Array.isArray(result) ? result : []

    // Count only bookings that occupy a unit TODAY: start_date <= today < start_date + total_days.
    const today = toLocalYmd(new Date())
    const counts = {}
    bookings.forEach((booking) => {
      const status = String(booking.status || '').toLowerCase()
      if (['returned', 'completed', 'cancelled', 'canceled', 'rejected'].includes(status)) return
      const start = String(booking.start_date || '').slice(0, 10)
      if (!start) return
      const end = addDaysYmd(start, Math.max(1, Number(booking.total_days) || 1))
      if (start <= today && today < end) {
        counts[booking.vehicle_id] = (counts[booking.vehicle_id] || 0) + 1
      }
    })
    activeBookingsMap.value = counts
  } catch {
    activeBookingsMap.value = {}
  }
}

// Local (Cambodia) calendar dates as YYYY-MM-DD strings
function toLocalYmd(date) {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}
function addDaysYmd(ymd, n) {
  const [y, m, d] = String(ymd).split('-').map(Number)
  const date = new Date(y, (m || 1) - 1, d || 1)
  date.setDate(date.getDate() + n)
  return toLocalYmd(date)
}

// Units free today (total - bookings overlapping today)
const getAvailableVehicles = (vehicle) => {
  const total = Number(vehicle.total_vehicles) || 1
  const activeBookings = activeBookingsMap.value[vehicle.id] || 0
  return Math.max(0, total - activeBookings)
}


const buildRatingSummaryMap = (summaries) => {
  const map = {}
  if (!Array.isArray(summaries)) {
    ratingSummaryMap.value = {}
    return
  }
  summaries.forEach((entry) => {
    const vehicleId = Number(entry?.id)
    if (!vehicleId) return
    const avg = entry.average_rating
    const count = entry.total_ratings
    map[vehicleId] = {
      averageRating:
        avg === null || avg === undefined ? null : Number(avg),
      totalRatings: Number(count || 0),
    }
  })
  ratingSummaryMap.value = map
}

const fetchVehicleRatingSummary = async () => {
  try {
    const response = await ratingApi.getVehicleRatingsSummary()
    const entries = Array.isArray(response.data) ? response.data : []
    buildRatingSummaryMap(entries)
  } catch {
    ratingSummaryMap.value = {}
  }
}

const fetchShop = async () => {
  isLoadingShop.value = true
  shopError.value = ''
  try {
    const response = await shopApi.getById(shopId.value)
    shop.value = response.data?.data || response.data || null
  } catch {
    shopError.value = t('loadShopFailed')
    shop.value = null
  } finally {
    isLoadingShop.value = false
  }
}

const syncShopSelectionCache = () => {
  const parsedId = Number(shopId.value)
  if (Number.isFinite(parsedId) && parsedId > 0) {
    cacheSelectedShop(parsedId, shopDisplayName.value)
    return
  }
  clearSelectedShopCache()
}

watch([() => shopId.value, shopDisplayName], syncShopSelectionCache, { immediate: true })

const goBack = () => {
  if (window.history.length > 1) {
    router.back()
  } else {
    router.push('/view_shop')
  }
}

const viewVehicleDetails = (vehicle) => {
  router.push({ path: `/vehicles/${vehicle.id}`, query: route.query })
}

const getStatusClass = (status) => {
  const s = String(status).toLowerCase()
  if (s === 'available') return 'status-available'
  if (s === 'rented') return 'status-rented'
  if (s === 'maintenance') return 'status-maintenance'
  return 'status-available'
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

// Status shown on the card: "Booked today" when every unit is out today.
const cardStatus = (vehicle) => {
  const s = String(vehicle.status || 'available').toLowerCase()
  if (s === 'available' && getAvailableVehicles(vehicle) <= 0) {
    return { cls: 'status-rented', label: t('bookedToday') }
  }
  return { cls: getStatusClass(vehicle.status), label: vehicleStatusLabel(vehicle.status) }
}

const vehiclesWithRatingInfo = computed(() => {
  return vehicles.value.map((vehicle) => {
    const idKey = Number(vehicle?.id)
    const summary = ratingSummaryMap.value[idKey]
    if (!summary) return vehicle
    return {
      ...vehicle,
      rating:
        summary.averageRating !== null && summary.averageRating !== undefined
          ? summary.averageRating
          : vehicle.rating,
      ratingCount:
        summary.totalRatings !== undefined
          ? summary.totalRatings
          : vehicle.ratingCount,
    }
  })
})

const filteredVehicles = computed(() => {
  const source = vehiclesWithRatingInfo.value
  if (selectedCategory.value === 'all') return source
  return source.filter((v) => {
    const type = normalizeType(v.type || v.category || v.vehicle_type || v.kind || v.name)
    if (type === selectedCategory.value) return true
    // looser matching: e.g., "motorbikes", "motor" or text mentions
    const text = `${v.name || ''} ${v.brand || ''} ${v.model || ''} ${v.description || ''}`.toLowerCase()
    if (selectedCategory.value === 'motorbike') {
      return ['motor', 'moto', 'bike', 'scooter'].some((k) => type.includes(k) || text.includes(k))
    }
    if (selectedCategory.value === 'bicycle') {
      return ['bicy', 'cycle', 'bike'].some((k) => type.includes(k) || text.includes(k))
    }
    if (selectedCategory.value === 'car') {
      return ['car', 'suv', 'auto', 'sedan', 'truck'].some((k) => type.includes(k) || text.includes(k))
    }
  return false
})
})

const categoryButtons = [
  { labelKey: 'categoryAll', value: 'all' },
  { labelKey: 'categoryMotorbikes', value: 'motorbike' },
  { labelKey: 'categoryBicycles', value: 'bicycle' },
  { labelKey: 'categoryCars', value: 'car' }
]

// Refresh availability quietly when the user comes back to this tab
const handleWindowFocus = () => {
  if (document.visibilityState === 'visible' && !isLoading.value) {
    fetchVehicles({ silent: true })
  }
}

onMounted(() => {
  window.scrollTo(0, 0)
  fetchVehicles()
  fetchShop()
  fetchVehicleRatingSummary()
  window.addEventListener('focus', handleWindowFocus)
})

onBeforeUnmount(() => {
  window.removeEventListener('focus', handleWindowFocus)
})

// Navigating from one shop to another reuses this component
watch(shopId, (next, prev) => {
  if (!next || next === prev) return
  selectedCategory.value = 'all'
  shopPhotoBroken.value = false
  fetchVehicles()
  fetchShop()
})

const selectedShopCoords = computed(() => {
  if (!shop.value) return null
  let lat = shop.value.latitude ?? shop.value.lat
  let lng = shop.value.longitude ?? shop.value.lng
  if (lat == null || lng == null) {
    const parsed = extractCoordinatesFromMapUrl(shop.value.map_url || shop.value.location || '')
    lat = parsed?.lat
    lng = parsed?.lng
  }
  if (lat == null || lng == null) return null
  const parsedLat = Number(lat)
  const parsedLng = Number(lng)
  if (!Number.isFinite(parsedLat) || !Number.isFinite(parsedLng)) return null
  return { lat: parsedLat, lng: parsedLng }
})

const selectedShopMapLink = computed(() => String(shop.value?.map_url || shop.value?.location || '').trim())

const distanceKm = computed(() => {
  const origin = originCoords.value
  const dest = selectedShopCoords.value
  if (!origin || !dest) return null
  return haversineDistanceKm(origin.lat, origin.lng, dest.lat, dest.lng)
})

// Optional: Google Maps Embed API key to render the richer place card UI when available
const googleMapsEmbedKey = import.meta.env?.VITE_GOOGLE_MAPS_EMBED_KEY || ''

const mapEmbedUrl = computed(() => {
  const coords = selectedShopCoords.value
  const name = shop.value?.name || 'Shop'
  const address = shop.value?.address || ''
  const fallback = 'Siem Reap, Cambodia'
  const queryParts = []
  if (name) queryParts.push(name)
  if (address) queryParts.push(address)
  const baseQuery = queryParts.join(', ') || fallback

  // Directions pages cannot be framed; "Route" mode keeps the place map and
  // the "Open in Google Maps" button opens turn-by-turn directions.
  if (googleMapsEmbedKey) {
    const placeTarget = coords ? `${coords.lat},${coords.lng}` : baseQuery
    const mapType = mapMode.value === 'satellite' ? 'satellite' : 'roadmap'
    return `https://www.google.com/maps/embed/v1/place?key=${googleMapsEmbedKey}&q=${encodeURIComponent(placeTarget)}&maptype=${mapType}`
  }

  const tile = mapMode.value === 'satellite' ? 'k' : 'm'
  if (coords) {
    return `https://www.google.com/maps?q=${encodeURIComponent(baseQuery)}&ll=${coords.lat},${coords.lng}&t=${tile}&z=18&output=embed`
  }

  return `https://www.google.com/maps?q=${encodeURIComponent(baseQuery)}&t=${tile}&z=16&output=embed`
})

const useMyLocation = () => {
  if (isLocating.value) return
  if (!navigator?.geolocation) return

  isLocating.value = true
  navigator.geolocation.getCurrentPosition(
    (position) => {
      originCoords.value = {
        lat: Number(position.coords.latitude),
        lng: Number(position.coords.longitude),
      }
      isLocating.value = false
    },
    () => {
      isLocating.value = false
    },
    { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
  )
}

const openMap = () => {
  const mapLink = selectedShopMapLink.value
  if (mapLink && /^https?:\/\//i.test(mapLink) && mapMode.value !== 'route') {
    window.open(mapLink, '_blank')
    return
  }


  const coords = selectedShopCoords.value
  const name = shop.value?.name || ''
  const address = shop.value?.address || ''
  const fallback = 'Siem Reap, Cambodia'
  const destination = `${name ? `${name}, ` : ''}${address || ''}`.trim() || fallback
  if (mapMode.value === 'route' && coords && originCoords.value) {
    window.open(
      `https://www.google.com/maps/dir/?api=1&origin=${originCoords.value.lat},${originCoords.value.lng}&destination=${coords.lat},${coords.lng}&travelmode=driving`,
      '_blank'
    )
    return
  }
  const destWithCoords = coords ? `${destination} (${coords.lat},${coords.lng})` : destination
  window.open(`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destWithCoords)}`, '_blank')
}
</script>

<template>
  <MobileCustomerLayout :title="shopDisplayName || $t('availableVehicles')" :show-back="true" back-to="/view_shop">
  <div class="shop-vehicles-wrapper">
  <div class="shop-vehicles-page">
    <UserNavbar :show-fallback-message="false" />

    <main class="vehicles-content">
      <div class="booking-back-bar">
        <button class="btn-back-top" type="button" @click="goBack">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          <span>{{ $t('backToShops') }}</span>
        </button>
      </div>
      <header v-if="shop" class="shop-hero">
        <div class="shop-hero-photo">
          <img v-if="getShopImage() && !shopPhotoBroken" :src="shopPhotos[shopPhotoIndex] || getShopImage()" :alt="shop.name" @error="shopPhotoBroken = true" />
          <span v-else aria-hidden="true">{{ String(shop.name || '?').trim().charAt(0).toUpperCase() }}</span>
          <div v-if="shopPhotos.length > 1" class="shop-hero-thumbs">
            <button v-for="(url, index) in shopPhotos" :key="url" type="button" :aria-label="$t('shopSetup.photoNumber', { n: index + 1 })" :aria-pressed="index === shopPhotoIndex" @click="showShopPhoto(index)">
              <img :src="url" alt="" loading="lazy" />
            </button>
          </div>
        </div>
        <div class="shop-hero-info">
          <h1>{{ shop.name }}</h1>
          <p v-if="shop.address || shop.location"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> {{ shop.address || shop.location }}</p>
          <p v-if="shop.description" class="shop-hero-about">{{ shop.description }}</p>
          <template v-if="shop.phone">
            <p class="shop-hero-phone"><i class="fa-solid fa-phone" aria-hidden="true"></i> {{ shop.phone }}</p>
            <div class="shop-hero-actions">
              <a :href="`tel:${shop.phone}`" class="shop-call"><i class="fa-solid fa-phone" aria-hidden="true"></i> {{ $t('callShop') }}</a>
              <a :href="`https://wa.me/${whatsappNumber(shop.phone)}`" target="_blank" rel="noopener" class="shop-chat"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WhatsApp</a>
            </div>
          </template>
        </div>
      </header>

      <div class="page-header">
        <h2>{{ $t('availableVehicles') }}</h2>
      </div>

      <div v-if="shopError" class="status-box error shop-error-box">
        <span>{{ shopError }}</span>
        <button type="button" class="retry-btn" @click="fetchShop">{{ $t('retry') }}</button>
      </div>

      <div class="filters-row" v-if="vehicles.length">
        <div class="filter-chips">
          <button
            v-for="category in categoryButtons"
            :key="category.value"
            type="button"
            class="chip"
            :class="{ active: selectedCategory === category.value }"
            :aria-pressed="selectedCategory === category.value"
            @click="selectedCategory = category.value"
          >
            {{ $t(category.labelKey) }}
          </button>
        </div>
        <p class="results-text">
          {{ $t('vehiclesFoundIn', { count: filteredVehicles.length, shop: shop?.name || '' }, filteredVehicles.length) }}
        </p>
      </div>


      <div v-if="isLoading" class="status-box">{{ $t('loadingVehicles') }}</div>
      <div v-else-if="error" class="status-box error shop-error-box">
        <span>{{ error }}</span>
        <button type="button" class="retry-btn" @click="fetchVehicles()">{{ $t('retry') }}</button>
      </div>
      <div v-else-if="vehicles.length === 0" class="status-box">{{ $t('noVehiclesAvailableAtThisShopYet') }}</div>

      <div v-else-if="filteredVehicles.length === 0" class="status-box">{{ $t('noVehiclesMatchThisCategory') }}</div>

      <div v-else class="vehicles-grid">
        <article v-for="vehicle in filteredVehicles" :key="vehicle.id" class="vehicle-card">
          <div class="vehicle-card-image">
            <img 
              v-if="vehicle.imageUrl" 
              :src="vehicle.imageUrl" 
              :alt="vehicle.name" 
              @error="vehicle.imageUrl = ''" 
            />
            <div v-else class="no-image">
              <i class="fa-solid fa-motorcycle" aria-hidden="true"></i>
            </div>
            <span :class="'status-badge ' + cardStatus(vehicle).cls">
              {{ cardStatus(vehicle).label }}
            </span>
          </div>
          
          <div class="vehicle-card-content">
            <h3>{{ vehicle.name }}</h3>
            <p class="vehicle-type">{{ [term(vehicle.type), [vehicle.brand, vehicle.model].filter(Boolean).join(' ')].filter(Boolean).join(' · ') }}</p>
            
            <div class="vehicle-details">
              <div class="detail-item" v-if="vehicle.plate_number">
                <i class="fa-solid fa-tag"></i>
                <span>{{ vehicle.plate_number }}</span>
              </div>
              <div class="detail-item" v-if="vehicle.fuel_type">
                <i class="fa-solid fa-gas-pump"></i>
                <span>{{ term(vehicle.fuel_type) }}</span>
              </div>
              <div class="detail-item" v-if="vehicle.transmission">
                <i class="fa-solid fa-gear"></i>
                <span>{{ term(vehicle.transmission) }}</span>
              </div>
              <div class="detail-item available-stock" v-if="vehicle.total_vehicles">
                <i class="fa-solid fa-car"></i>
                <span>{{ getAvailableVehicles(vehicle) }} {{ $t('availableLower') }}</span>
              </div>
            </div>

            <div class="vehicle-rating" v-if="vehicle.rating">
              <i class="fa-solid fa-star" aria-hidden="true"></i>
              <span>{{ vehicle.rating.toFixed(1) }}</span>
              <small v-if="vehicle.ratingCount">({{ vehicle.ratingCount }})</small>
            </div>

            <div class="vehicle-price">
              <span class="price-amount">${{ vehicle.price_per_day }}</span>
              <span class="price-period">{{ $t('perDayShort') }}</span>
            </div>

            <button
              type="button"
              class="view-details-btn"
              @click="viewVehicleDetails(vehicle)"
            >
              {{ $t('viewDetails') }}
            </button>
          </div>
        </article>
      </div>


      <section class="map-section" v-if="shop">
        <div class="map">
          <div class="map-toolbar">
            <div class="map-modes">
              <button type="button" class="map-mode-btn" :class="{ active: mapMode === 'satellite' }" @click="mapMode = 'satellite'">{{ $t('satellite') }}</button>
              <button type="button" class="map-mode-btn" :class="{ active: mapMode === 'road' }" @click="mapMode = 'road'">{{ $t('roadmap') }}</button>
              <button type="button" class="map-mode-btn" :class="{ active: mapMode === 'route' }" @click="mapMode = 'route'">{{ $t('route') }}</button>
            </div>
            <button type="button" class="map-locate-btn" :disabled="isLocating" @click="useMyLocation">
              {{ isLocating ? $t('locating') : $t('useMyLocation') }}
            </button>
          </div>

          <p v-if="distanceKm !== null" class="distance-chip">{{ $t('distanceToShop') }}<strong>{{ distanceKm.toFixed(2) }} km</strong>
          </p>

          <iframe
            class="map-frame"
            :src="mapEmbedUrl"
:title="$t('shopLocation')"
            loading="lazy"
            referrerpolicy="no-referrer-when-downgrade"
          ></iframe>
          <div class="map-actions">
            <button type="button" class="btn-reset open-map-btn" @click="openMap">
              {{ mapMode === 'route' ? $t('getDirections') : $t('openInGoogleMaps') }}
            </button>
          </div>
        </div>
      </section>
    </main>
  </div>

  <!-- Common Footer -->
  <CommonFooter />
  </div>
  </MobileCustomerLayout>
</template>
<style scoped>
.topbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 1rem 4rem;
  background: white;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
  position: sticky;
  top: 0;
  z-index: 100;
}

.brand {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.back-btn {
  background: none;
  border: none;
  font-size: 1.25rem;
  cursor: pointer;
  color: #23262d;
  padding: 0.5rem;
  border-radius: 4px;
  transition: background-color 0.2s;
}

.back-btn:hover {
  background-color: #f1f2f4;
}

.brand-icon {
  width: 40px;
  height: 40px;
  background: #1639b8;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-size: 1.25rem;
}

.brand span {
  font-weight: 700;
  font-size: 1.25rem;
  color: #23262d;
}

.top-actions {
  display: flex;
  align-items: center;
  gap: 1rem;
  /* margin-right: 40px; */
}

.user-display-name {
  font-weight: 500;
  color: #23262d;
}

.avatar {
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
  border: none;
  cursor: pointer;
}

.avatar-image {
  width: 100%;
  height: 100%;
  object-fit: cover;
}


.vehicles-content {
  box-sizing: border-box;
  padding: 24px 20px 72px;
  max-width: 1280px;
  margin: 0 auto;
}

.page-header {
  margin-bottom: 2rem;
}

.page-header h1 {
  font-size: clamp(1.9rem, 3.4vw, 2.6rem);
  color: #23262d;
  margin-bottom: 0.5rem;
}

.page-header p {
  color: #636874;
}

.owner-shop-card {
  margin-bottom: 2rem;
  background: #fafbff;
  border-radius: 6px;
  padding: 28px 32px;
  border: 1px solid rgba(20, 22, 27, 0.08);
}

.owner-top-row {
  display: flex;
  align-items: center;
  gap: 28px;
  flex-wrap: wrap;
}

.owner-avatar {
  width: 130px;
  height: 130px;
  border-radius: 50%;
  padding: 6px;
  background: #fff;
  border: 4px solid rgba(22, 57, 184, 0.25);
}

.owner-avatar img {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  display: block;
  object-fit: cover;
}

.owner-avatar-placeholder {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2rem;
  color: #1639b8;
  font-weight: 700;
  background: #dde3f9;
}

.owner-actions {
  display: flex;
  gap: 14px;
  flex-wrap: wrap;
  flex: 1;
}


.owner-btn {
  flex: 1;
  padding: 0.85rem 1rem;
  border-radius: 6px;
  border: none;
  font-weight: 600;
  font-size: 0.95rem;
  cursor: pointer;
}

.primary-btn {
  background: #1639b8;
  color: #fff;
  box-shadow: none;
}

.secondary-btn {
  background: #d9dbe0;
  color: #23262d;
  border: 1px solid #d9dbe0;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.8);
}

.owner-status {
  margin-left: auto;
  padding: 0.5rem 1.25rem;
  border-radius: 4px;
  font-size: 0.85rem;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  background: #ecffef;
  color: #16a34a;
  border: 1px solid rgba(4, 120, 87, 0.3);
}

.owner-status.is-inactive {
  background: #ffe8e8;
  color: #991b1b;
  border-color: rgba(153, 27, 27, 0.3);
}

.owner-info-grid {
  margin-top: 24px;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 16px;
}

.owner-info-card {
  background: #fff;
  border-radius: 6px;
  padding: 12px 16px;
  border: 1px solid #d9dbe0;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.8);
}

.owner-info-card p {
  margin: 0;
  font-size: 0.75rem;
  letter-spacing: 0.08em;
  color: #636874;
}

.owner-info-card strong {
  display: block;
  margin-top: 6px;
  font-size: 1.05rem;
  color: #14161b;
  font-weight: 600;
}

.filters-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
}

.filter-chips {
  display: flex;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.chip {
  padding: 0.55rem 1rem;
  border-radius: 4px;
  border: 1px solid #d9dbe0;
  background: white;
  color: #3c4049;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s ease;
}

.chip:hover {
  border-color: #1639b8;
  color: #1639b8;
}

.chip.active {
  background: #1639b8;
  color: #ffffff;
  border-color: #1639b8;
  box-shadow: none;
}

.results-text {
  color: #4c505b;
  font-weight: 600;
}

.status-box {
  text-align: center;
  padding: 3rem;
  background: white;
  border-radius: 4px;
  color: #636874;
  font-size: 1.1rem;
}

.status-box.error {
  color: #dc2626;
  background: #fee2e2;
}

.vehicles-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
  gap: 1.5rem;
}

.map-section {
  margin-top: 2rem;
}

.map {
  position: relative;
  padding: 14px;
  border-radius: 6px;
  background: #fff;
  border: 1px solid #d9dbe0;
}

.map-frame {
  width: 100%;
  height: 340px;
  border: 0;
  border-radius: 4px;
}

.map-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 10px;
}

.map-modes {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.map-mode-btn,
.map-locate-btn,
.open-map-btn {
  padding: 8px 12px;
  border-radius: 4px;
  background: #ffffff;
  border: 1px solid #d9dbe0;
  color: #0f2a8f;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}

.map-mode-btn.active {
  background: #1639b8;
  color: #fff;
  border-color: transparent;
}

.map-locate-btn:disabled {
  cursor: not-allowed;
  opacity: 0.7;
}

.distance-chip {
  margin: 0 0 10px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 12px;
  border-radius: 4px;
  background: #eef1fc;
  color: #14161b;
  font-size: 0.85rem;
}

.map-actions {
  margin-top: 10px;
  display: flex;
  justify-content: flex-start;
}

.vehicle-card {
  background: white;
  border-radius: 4px;
  overflow: hidden;
  border: 1px solid #d9dbe0;
  transition: border-color 0.2s;
}

.vehicle-card:hover {
  border-color: #14161b;
}

.vehicle-card-image {
  position: relative;
  height: 200px;
  background: #f7f7f9;
}

.vehicle-card-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}


.vehicle-card-image .no-image {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 3rem;
  color: #ccc;
}

.status-badge {
  position: absolute;
  top: 12px;
  right: 12px;
  padding: 0.25rem 0.75rem;
  border-radius: 6px;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
}

.status-available {
  background: #dcfce7;
  color: #166534;
}

.status-rented {
  background: #fef3c7;
  color: #92400e;
}

.status-maintenance {
  background: #fee2e2;
  color: #991b1b;
}

.vehicle-card-content {
  padding: 1.25rem;
}

.vehicle-card-content h3 {
  font-size: 1.35rem;
  color: #23262d;
  margin-bottom: 0.25rem;
}

.vehicle-type {
  color: #636874;
  font-size: 0.875rem;
  margin-bottom: 1rem;
}

.vehicle-details {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  margin-bottom: 1rem;
}

.detail-item {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  font-size: 0.8rem;
  color: #636874;
  background: #f1f2f4;
  padding: 0.25rem 0.5rem;
  border-radius: 4px;
}

.detail-item.available-stock {
  background: #dcfce7;
  color: #16a34a;
  font-weight: 600;
}

.vehicle-rating {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-bottom: 0.75rem;
  color: #14161b;
  font-weight: 600;
}

.vehicle-rating i {
  color: #c98a00;
}

.vehicle-rating small {
  font-size: 0.75rem;
  color: #4c505b;
}

.detail-item i {
  font-size: 0.75rem;
}

.vehicle-price {
  margin-bottom: 1rem;
}

.vehicle-extra-fees {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 1rem;
  padding: 0.5rem;
  background: #f7f7f9;
  border-radius: 4px;
}

.fee-item {
  display: flex;
  align-items: center;
  gap: 0.25rem;
  font-size: 0.8rem;
  color: #636874;
}

.fee-item i {
  color: #0f2a8f;
}

.price-amount {
  font-size: 1.5rem;
  font-weight: 700;
  color: #14161b;
}

.price-period {
  font-size: 0.875rem;
  color: #636874;
}

.view-details-btn {
  width: 100%;
  padding: 0.75rem;
  font-size: 1rem;
  background: #1639b8;
  color: white;
  border: none;
  border-radius: 4px;
  font-weight: 600;
  cursor: pointer;
  transition: opacity 0.2s;
}

.view-details-btn:hover {
  opacity: 0.9;
}

.view-details-btn:disabled {
  background: #858a96;
  cursor: not-allowed;
  opacity: 0.7;
}

@media (max-width: 768px) {
  .topbar {
    padding: 1rem;
  }

  .vehicles-content {
    padding: 1rem;
  }

  .vehicles-grid {
    grid-template-columns: 1fr;
  }
}
.shop-error-box {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 1rem;
}

.retry-btn {
  border: 1px solid #1639b8;
  background: #ffffff;
  color: #1639b8;
  border-radius: 4px;
  padding: 6px 14px;
  font-weight: 600;
  cursor: pointer;
  font-family: inherit;
}

.retry-btn:hover {
  background: #eef1fc;
}
</style>
