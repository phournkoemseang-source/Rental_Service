<script setup>
import { PROVINCE_KH_NAMES, provinceName } from '@/utils/provinces'
import { API_ORIGIN } from '@/services/apiBase'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { logoutUser } from '@/services/auth'
import api, { vehicleApi } from '@/services/api'
import { readSavedList, saveList } from '@/utils/savedLists'
import CommonFooter from '@/components/CommonFooter.vue'
import UserNavbar from '@/components/UserNavbar.vue'
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue'
import CambodiaMap from '@/components/CambodiaMap.vue'
import { readStoredLocation, saveLocationAccess } from '@/utils/locationAccess'
import '@/css/userDashboard.css'
import '@/css/customer-responsive.css'

const router = useRouter()
const route = useRoute()
const { t, locale } = useI18n()

const CAMBODIA_PROVINCES = [
  'Banteay Meanchey',
  'Battambang',
  'Kampong Cham',
  'Kampong Chhnang',
  'Kampong Speu',
  'Kampong Thom',
  'Kampot',
  'Kandal',
  'Kep',
  'Koh Kong',
  'Kratie',
  'Mondulkiri',
  'Oddar Meanchey',
  'Pailin',
  'Phnom Penh',
  'Preah Sihanouk',
  'Preah Vihear',
  'Prey Veng',
  'Pursat',
  'Ratanakiri',
  'Siem Reap',
  'Stung Treng',
  'Svay Rieng',
  'Takeo',
  'Tboung Khmum',
]

const isLoading = ref(false)
const isLoadingVehicles = ref(false)
const dataError = ref('')
const shops = ref([])
const vehicles = ref([])
const ALL_PROVINCES_KEY = '__all__'

const provinceQuery = ref('')
const showSuggestions = ref(false)
const activeSuggestion = ref(-1)
const selectedProvince = ref(ALL_PROVINCES_KEY)
const searchError = ref('')
const provinceSearchInput = ref(null)

const isAllMode = computed(() => selectedProvince.value === ALL_PROVINCES_KEY)
const userLocation = ref(getStoredLocation())
const locationStatus = ref(userLocation.value ? t('currentLocationDetected') : t('enableLocation'))
const locating = ref(false)

function getStoredLocation() {
  const stored = readStoredLocation()
  if (!stored) return null
  return { lat: stored.lat, lng: stored.lng }
}

const normalizeProvinceName = (value) => {
  const raw = String(value || '')
    .trim()
    .replace(/\s+/g, ' ')
    .toLowerCase()

  if (!raw) return ''

  const aliases = {
    'banteay meanchey': 'Banteay Meanchey',
    battambang: 'Battambang',
    'kampong cham': 'Kampong Cham',
    'kampong chhnang': 'Kampong Chhnang',
    'kampong speu': 'Kampong Speu',
    'kampong thom': 'Kampong Thom',
    kampot: 'Kampot',
    kandal: 'Kandal',
    kep: 'Kep',
    'koh kong': 'Koh Kong',
    kratie: 'Kratie',
    mondulkiri: 'Mondulkiri',
    'oddar meanchey': 'Oddar Meanchey',
    pailin: 'Pailin',
    'phnom penh': 'Phnom Penh',
    'preah sihanouk': 'Preah Sihanouk',
    sihanoukville: 'Preah Sihanouk',
    'preah vihear': 'Preah Vihear',
    'prey veng': 'Prey Veng',
    pursat: 'Pursat',
    ratanakiri: 'Ratanakiri',
    'siem reap': 'Siem Reap',
    'stung treng': 'Stung Treng',
    'svay rieng': 'Svay Rieng',
    takeo: 'Takeo',
    'tbong khmum': 'Tboung Khmum',
    'tboung khmum': 'Tboung Khmum',
  }

  return aliases[raw] || raw.replace(/\b\w/g, (char) => char.toUpperCase())
}

const extractProvinceFromText = (value) => {
  const normalized = String(value || '').toLowerCase()
  if (!normalized) return ''
  if (normalized.includes('phnom') && normalized.includes('penh')) return 'Phnom Penh'
  if (normalized.includes('preah') && normalized.includes('sihanouk')) return 'Preah Sihanouk'
  if (normalized.includes('sihanoukville')) return 'Preah Sihanouk'


  const flexibleMatches = [
    { province: 'Phnom Penh', patterns: [/phnom[\s\S]{0,160}penh/] },
    { province: 'Preah Sihanouk', patterns: [/preah[\s\S]{0,160}sihanouk/, /sihanoukville/] },
    { province: 'Banteay Meanchey', patterns: [/banteay[\s,/-]*meanchey/] },
    { province: 'Kampong Cham', patterns: [/kampong[\s,/-]*cham/] },
    { province: 'Kampong Chhnang', patterns: [/kampong[\s,/-]*chhnang/] },
    { province: 'Kampong Speu', patterns: [/kampong[\s,/-]*speu/] },
    { province: 'Kampong Thom', patterns: [/kampong[\s,/-]*thom/] },
    { province: 'Koh Kong', patterns: [/koh[\s,/-]*kong/] },
    { province: 'Oddar Meanchey', patterns: [/oddar[\s,/-]*meanchey/] },
    { province: 'Preah Vihear', patterns: [/preah[\s,/-]*vihear/] },
    { province: 'Prey Veng', patterns: [/prey[\s,/-]*veng/] },
    { province: 'Siem Reap', patterns: [/siem[\s,/-]*reap/] },
    { province: 'Stung Treng', patterns: [/stung[\s,/-]*treng/] },
    { province: 'Svay Rieng', patterns: [/svay[\s,/-]*rieng/] },
    { province: 'Tboung Khmum', patterns: [/tboung[\s,/-]*khmum/, /tbong[\s\s]*khmum/] },
  ]

  for (const entry of flexibleMatches) {
    if (entry.patterns.some((pattern) => pattern.test(normalized))) {
      return entry.province
    }
  }

  return CAMBODIA_PROVINCES.find((province) => normalized.includes(province.toLowerCase())) || ''
}

const PROVINCE_BOUNDS = {
  'Phnom Penh': { latMin: 11.48, latMax: 11.62, lngMin: 104.82, lngMax: 104.95 },
  'Kandal': { latMin: 11.20, latMax: 11.55, lngMin: 104.85, lngMax: 105.00 },
  'Siem Reap': { latMin: 13.30, latMax: 13.45, lngMin: 103.80, lngMax: 104.00 },
  'Preah Sihanouk': { latMin: 10.55, latMax: 10.70, lngMin: 103.90, lngMax: 104.05 },
  'Battambang': { latMin: 13.05, latMax: 13.20, lngMin: 103.15, lngMax: 103.35 },
  'Kampot': { latMin: 10.55, latMax: 10.70, lngMin: 104.15, lngMax: 104.30 },
  'Kampong Cham': { latMin: 11.90, latMax: 12.10, lngMin: 105.20, lngMax: 105.50 },
  'Takeo': { latMin: 10.80, latMax: 11.00, lngMin: 104.70, lngMax: 104.90 },
}

const inferProvinceFromCoordinates = (lat, lng) => {
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return ''
  for (const [province, bounds] of Object.entries(PROVINCE_BOUNDS)) {
    if (
      lat >= bounds.latMin &&
      lat <= bounds.latMax &&
      lng >= bounds.lngMin &&
      lng <= bounds.lngMax
    ) {
      return province
    }
  }
  return ''
}

const parseArrayPayload = (payload) => {
  if (Array.isArray(payload)) return payload
  if (Array.isArray(payload?.data)) return payload.data
  if (Array.isArray(payload?.data?.data)) return payload.data.data
  return []
}

const calculateDistanceKm = (lat1, lng1, lat2, lng2) => {
  const toRad = (deg) => (deg * Math.PI) / 180
  const earthRadiusKm = 6371

  const dLat = toRad(lat2 - lat1)
  const dLng = toRad(lng2 - lng1)

  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) * Math.sin(dLng / 2)

  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
  return earthRadiusKm * c
}

const formatDistance = (km) => {
  if (km === null || km === undefined || !Number.isFinite(km)) return ''
  if (km < 1) return `${Math.round(km * 1000)} m`
  if (km < 10) return `${km.toFixed(1)} km`
  return `${Math.round(km)} km`
}

const normalizeShop = (shop) => {
  const province = normalizeProvinceName(
    shop?.province ||
      shop?.city?.name ||
      extractProvinceFromText(shop?.location) ||
      extractProvinceFromText(shop?.address) ||
      extractProvinceFromText(shop?.map_url) ||
      inferProvinceFromCoordinates(Number(shop?.latitude), Number(shop?.longitude))
  )

  return {
    id: Number(shop.id),
    name: shop.name || `Shop #${shop.id}`,
    address: shop.address || t('address'),
    province,
    latitude: Number(shop.latitude ?? shop.lat),
    longitude: Number(shop.longitude ?? shop.lng),
    location: shop.location || shop.address || t('address'),
    map_url: shop.map_url || shop.location || shop.address || '',
    status: shop.status || 'active',
    phone: shop.phone || '',
    img_url: shop.img_url || '',
    img_url_full: shop.img_url_full || '',
    total_reviews: Number(shop.total_reviews || 0),
    rating: (() => {
      const r = Number(shop.average_rating ?? shop.rating ?? 0)
      return r > 0 ? r.toFixed(1) : null
    })(),
    vehicleCount: Number(shop.vehicle_count ?? shop.vehicleCount ?? 0),
    vehicleTypes: Array.isArray(shop.vehicle_types) ? shop.vehicle_types : [],
  }
}

const provinceOptions = computed(() => {
  const dynamic = shops.value.map((shop) => shop.province).filter(Boolean)
  return Array.from(new Set([...CAMBODIA_PROVINCES, ...dynamic])).sort((a, b) => a.localeCompare(b))
})

// Other common spellings people type for a province.
const PROVINCE_ALIASES = {
  'Phnom Penh': ['pp', 'pnhom penh'],
  'Preah Sihanouk': ['sihanoukville', 'kampong som', 'kompong som', 'snooky'],
  'Siem Reap': ['siemreap', 'angkor'],
  Ratanakiri: ['rattanakiri', 'ratanak kiri'],
  Mondulkiri: ['mondolkiri', 'mondul kiri'],
  'Tboung Khmum': ['tbong khmum'],
  Takeo: ['takev'],
  Kratie: ['kracheh'],
  Pursat: ['pouthisat'],
}

const provinceLabel = (province) => provinceName(province, locale.value)

// Loose key: case/diacritic/space-insensitive and forgiving of common
// romanisation differences (kompot/kampot, tbong/tboung, doubled letters).
const looseKey = (value) =>
  String(value || '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9\u1780-\u17ff]/g, '')
    .replace(/ou/g, 'o')
    .replace(/[aou]/g, 'a')
    .replace(/(.)\1+/g, '$1')

const provinceShopCounts = computed(() => {
  const counts = {}
  shops.value.forEach((shop) => {
    const key = normalizeProvinceName(shop.province)
    if (key) counts[key] = (counts[key] || 0) + 1
  })
  return counts
})

const shopCountFor = (province) => provinceShopCounts.value[normalizeProvinceName(province)] || 0

const matchRank = (province, query) => {
  const q = looseKey(query)
  if (!q) return -1
  const name = looseKey(province)
  if (name.startsWith(q)) return 0
  const kh = PROVINCE_KH_NAMES[province]
  if (kh && looseKey(kh).startsWith(q)) return 0
  const words = String(province).split(/\s+/).map(looseKey)
  if (words.some((w) => w.startsWith(q))) return 1
  if ((PROVINCE_ALIASES[province] || []).some((a) => looseKey(a).startsWith(q))) return 1
  if (q.length >= 3 && (name.includes(q) || (kh && looseKey(kh).includes(q)))) return 2
  return -1
}

const suggestions = computed(() => {
  const query = provinceQuery.value.trim()
  if (!query) {
    // Empty box: offer the provinces that actually have shops.
    return provinceOptions.value
      .filter((p) => shopCountFor(p) > 0)
      .sort((a, b) => shopCountFor(b) - shopCountFor(a) || a.localeCompare(b))
      .slice(0, 8)
  }
  return provinceOptions.value
    .map((province) => ({ province, rank: matchRank(province, query) }))
    .filter((item) => item.rank >= 0)
    .sort(
      (a, b) =>
        a.rank - b.rank ||
        shopCountFor(b.province) - shopCountFor(a.province) ||
        a.province.localeCompare(b.province)
    )
    .map((item) => item.province)
    .slice(0, 8)
})

const suggestionsOpen = computed(() => showSuggestions.value && suggestions.value.length > 0)

const onSearchInput = () => {
  searchError.value = ''
  showSuggestions.value = true
  activeSuggestion.value = -1
}

const onSearchFocus = () => {
  showSuggestions.value = true
}

const hideSuggestions = () => {
  showSuggestions.value = false
  activeSuggestion.value = -1
}

const moveSuggestion = (step) => {
  if (!showSuggestions.value) {
    showSuggestions.value = true
    return
  }
  const total = suggestions.value.length
  if (!total) return
  activeSuggestion.value = (activeSuggestion.value + step + total) % total
}

const selectSuggestion = (province) => {
  selectProvince(province)
  hideSuggestions()
}

const clearSearch = () => {
  selectProvince(ALL_PROVINCES_KEY)
  hideSuggestions()
  provinceSearchInput.value?.focus()
}

const resultLine = computed(() => {
  const count = selectedProvinceShops.value.length
  if (isAllMode.value) return t('shopFinderResultsAll', { count }, count)
  return t('shopFinderResultsIn', { count, province: provinceLabel(selectedProvince.value) }, count)
})

// Step 1 → Step 2: choosing a shop opens its dedicated vehicle list page
const openShopVehicles = (shop) => {
  router.push({
    name: 'shop-vehicles',
    params: { id: String(shop.id) },
    query: buildShopVehiclesQuery(shop)
  })
}

const buildShopVehiclesQuery = (shop) => {
  const query = {}
  if (shop?.province) query.province = shop.province
  return query
}

const selectedProvinceShops = computed(() => {
  let inProvince

  if (isAllMode.value) {
    inProvince = [...shops.value]
  } else {
    const normalized = normalizeProvinceName(selectedProvince.value)
    inProvince = shops.value.filter((shop) => normalizeProvinceName(shop.province) === normalized)
  }

  const withDistance = inProvince.map((shop) => {
    let distanceKm = null
    if (userLocation.value && Number.isFinite(shop.latitude) && Number.isFinite(shop.longitude)) {
      distanceKm = calculateDistanceKm(userLocation.value.lat, userLocation.value.lng, shop.latitude, shop.longitude)
    }
    return { ...shop, distanceKm }
  })

  // Nearest first when we know the location; otherwise shops that have vehicles,
  // then the best rated, so the useful shops are the ones shown before "Show more".
  withDistance.sort((a, b) => {
    if (a.distanceKm !== null && b.distanceKm !== null) return a.distanceKm - b.distanceKm
    const stocked = (Number(b.vehicleCount) > 0) - (Number(a.vehicleCount) > 0)
    if (stocked) return stocked
    const rated = Number(b.rating || 0) - Number(a.rating || 0)
    if (rated) return rated
    return a.name.localeCompare(b.name)
  })

  return withDistance.map((shop, idx) => ({
    ...shop,
    isNearest: shop.distanceKm !== null && idx === 0,
  }))
})

// Show a handful of shops first; more on request.
const SHOP_PAGE_SIZE = 8
const visibleShopCount = ref(SHOP_PAGE_SIZE)
const visibleShops = computed(() => selectedProvinceShops.value.slice(0, visibleShopCount.value))
const remainingShops = computed(() => Math.max(0, selectedProvinceShops.value.length - visibleShopCount.value))
const showMoreShops = () => {
  visibleShopCount.value += SHOP_PAGE_SIZE
}
const showFewerShops = () => {
  visibleShopCount.value = SHOP_PAGE_SIZE
  document.querySelector('.shop-result-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}
// A new search starts from the first page again.
watch(selectedProvince, () => {
  visibleShopCount.value = SHOP_PAGE_SIZE
})

const findProvinceByInput = (input) => {
  const normalizedInput = normalizeProvinceName(input)
  const exact = provinceOptions.value.find(
    (province) => normalizeProvinceName(province) === normalizedInput
  )
  if (exact) return exact
  const khExact = Object.keys(PROVINCE_KH_NAMES).find((p) => PROVINCE_KH_NAMES[p] === String(input).trim())
  if (khExact) return khExact
  return suggestions.value[0] || ''
}

const searchProvince = () => {
  if (activeSuggestion.value >= 0 && suggestions.value[activeSuggestion.value]) {
    selectSuggestion(suggestions.value[activeSuggestion.value])
    return
  }

  const query = provinceQuery.value.trim()
  if (!query) {
    clearSearch()
    return
  }

  const matched = findProvinceByInput(query)
  if (!matched) {
    searchError.value = t('shopFinderNoMatch', { query })
    hideSuggestions()
    return
  }
  selectSuggestion(matched)
}

const selectProvince = (province) => {
  searchError.value = ''
  if (!province || province === ALL_PROVINCES_KEY) {
    selectedProvince.value = ALL_PROVINCES_KEY
    provinceQuery.value = ''
    return
  }
  selectedProvince.value = province
  provinceQuery.value = provinceLabel(province)
}

const normalizeType = (raw) => {
  const t = String(raw || '').trim().toLowerCase()
  if (!t) return ''
  if (t.includes('car') || t.includes('suv')) return 'car'
  if (t.includes('bicy')) return 'bicycle'
  if (['motorbike', 'motorbikes', 'motor', 'moto', 'motorcycle', 'motorcycles', 'scooter', 'scooters', 'bike'].some(k => t.includes(k))) {
    return 'motorbike'
  }
  return t
}

const normalizeVehicle = (vehicle) => {
  const parsedPhotos = (() => {
    try {
      if (Array.isArray(vehicle.photos)) return vehicle.photos
      if (typeof vehicle.photos === 'string') return JSON.parse(vehicle.photos)
      return []
    } catch { return [] }
  })()

  let imageUrl = ''
  if (vehicle.image_url_full) imageUrl = vehicle.image_url_full
  else if (vehicle.photo_urls?.length) imageUrl = vehicle.photo_urls[0]
  else if (vehicle.image_url) imageUrl = vehicle.image_url
  else if (parsedPhotos.length) imageUrl = parsedPhotos[0]

  return {
    id: vehicle.id,
    name: vehicle.name || 'Unnamed',
    brand: vehicle.brand || '',
    model: vehicle.model || '',
    type: normalizeType(vehicle.type || vehicle.category || ''),
    price_per_day: Number(vehicle.price_per_day || vehicle.price || 0),
    fuel_type: vehicle.fuel_type || '',
    transmission: vehicle.transmission || '',
    status: vehicle.status || 'Available',
    imageUrl: resolveImageUrl(imageUrl),
    shop_id: Number(vehicle.shop_id),
    rating: Number(vehicle.rating ?? vehicle.average_rating ?? 0)
  }
}

const getApiOrigin = () => API_ORIGIN

const resolveImageUrl = (value) => {
  if (!value || typeof value !== 'string') return ''
  if (/^(https?:\/\/|data:|blob:)/i.test(value)) return value
  const clean = value.replace(/^\/+/, '')
  const origin = getApiOrigin()
  if (clean.startsWith('storage/')) return `${origin}/${clean}`
  return `${origin}/storage/${clean}`
}

// Map shop_id → shop for quick lookup
const shopMap = computed(() => {
  const map = {}
  shops.value.forEach(s => { map[s.id] = s })
  return map
})

// Vehicles grouped by shop within the selected province
const provinceVehicles = computed(() => {
  let provinceShopIdSet

  if (isAllMode.value) {
    // All shops
    provinceShopIdSet = new Set(shops.value.map(s => s.id))
  } else {
    const normalized = normalizeProvinceName(selectedProvince.value)
    // Get all shop IDs in this province
    const provinceShopIds = shops.value
      .filter(s => normalizeProvinceName(s.province) === normalized)
      .map(s => s.id)
    provinceShopIdSet = new Set(provinceShopIds)
  }

  // Filter vehicles belonging to those shops
  return vehicles.value
    .filter(v => provinceShopIdSet.has(v.shop_id))
    .map(v => ({ ...v, shop: shopMap.value[v.shop_id] || null }))
})

const availableVehiclesCount = computed(() => provinceVehicles.value.filter(v => String(v.status || '').toLowerCase() === 'available').length)

const showShops = (list) => {
  shops.value = list.map((shop) => normalizeShop(shop)).filter((shop) => shop.status === 'active')
}

const loadShops = async () => {
  const saved = readSavedList('shops')
  if (saved) showShops(saved)
  isLoading.value = !saved
  dataError.value = ''

  try {
    const response = await api.get('/shops', { params: { active_only: true, per_page: 500 } })
    const list = parseArrayPayload(response.data)
    showShops(list)
    saveList('shops', list)

    if (!isAllMode.value && !shops.value.some((shop) => normalizeProvinceName(shop.province) === normalizeProvinceName(selectedProvince.value))) {
      selectedProvince.value = shops.value[0]?.province || ALL_PROVINCES_KEY
      provinceQuery.value = isAllMode.value ? '' : selectedProvince.value
    }
  } catch {
    if (!saved) dataError.value = t('loadShopsFailed')
  } finally {
    isLoading.value = false
  }
}

const loadVehicles = async () => {
  const saved = readSavedList('vehicles')
  if (saved) vehicles.value = saved.map(normalizeVehicle)
  isLoadingVehicles.value = !saved
  try {
    const response = await vehicleApi.getAll({ per_page: 500 })
    const data = parseArrayPayload(response.data)
    vehicles.value = data.map(normalizeVehicle)
    saveList('vehicles', data)
  } catch {
    if (!saved) vehicles.value = []
  } finally {
    isLoadingVehicles.value = false
  }
}

const enableLocation = () => {
  if (locating.value) return
  if (!navigator?.geolocation) {
    locationStatus.value = t('locationNotSupported')
    return
  }

  locating.value = true
  locationStatus.value = t('locationDetecting')


  navigator.geolocation.getCurrentPosition(
    (position) => {
      const nextLocation = {
        lat: Number(position.coords.latitude),
        lng: Number(position.coords.longitude),
      }
      const saved = saveLocationAccess(nextLocation)
      if (!saved) {
        locating.value = false
        locationStatus.value = t('locationCouldNotSave')
        return
      }
      userLocation.value = { lat: saved.lat, lng: saved.lng }
      locationStatus.value = t('locationDetected')
      locating.value = false
    },
    () => {
      locating.value = false
      locationStatus.value = t('locationCouldNotDetect')
    },
    { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
  )
}

const onLogout = async () => {
  await logoutUser()
  router.push('/login')
}

// Province banner images
const provinceBanners = {
  'Phnom Penh': 'https://images.pexels.com/photos/33871002/pexels-photo-33871002.jpeg',
  'Siem Reap': 'https://images.pexels.com/photos/11844578/pexels-photo-11844578.jpeg',
  'Preah Sihanouk': 'https://images.pexels.com/photos/1379944/pexels-photo-1379944.jpeg',
  'Kampot': 'https://images.pexels.com/photos/19525920/pexels-photo-19525920.jpeg',
  'Kep': 'https://images.pexels.com/photos/14774679/pexels-photo-14774679.png',
  'Battambang': 'https://images.pexels.com/photos/33529396/pexels-photo-33529396.jpeg',
  'Mondulkiri': 'https://images.pexels.com/photos/32257927/pexels-photo-32257927.jpeg',
  'Ratanakiri': 'https://images.pexels.com/photos/36416532/pexels-photo-36416532.jpeg',
  'Koh Kong': 'https://images.pexels.com/photos/12001663/pexels-photo-12001663.jpeg',
  'Kratie': 'https://images.pexels.com/photos/19063405/pexels-photo-19063405.jpeg',
  'Kandal': 'https://images.pexels.com/photos/36235065/pexels-photo-36235065.jpeg',
  'Kampong Cham': 'https://images.pexels.com/photos/34809450/pexels-photo-34809450.jpeg',
  'Stung Treng': 'https://images.pexels.com/photos/19063383/pexels-photo-19063383.jpeg',
  'Pursat': 'https://images.pexels.com/photos/34814739/pexels-photo-34814739.png',
  'Prey Veng': 'https://images.pexels.com/photos/34814741/pexels-photo-34814741.png',
  'default': 'https://images.pexels.com/photos/19063354/pexels-photo-19063354.jpeg'
}

const currentBanner = computed(() => isAllMode.value ? provinceBanners['default'] : (provinceBanners[selectedProvince.value] || provinceBanners['default']))

onMounted(async () => {
  await Promise.all([loadShops(), loadVehicles()])
  // The public home page links here with ?province=… from its search bar.
  const fromQuery = String(route.query.province || '').trim()
  const preset = fromQuery ? findProvinceByInput(fromQuery) : ''
  selectProvince(preset || (isAllMode.value ? ALL_PROVINCES_KEY : selectedProvince.value))
})
</script>

<template>
  <MobileCustomerLayout :show-back="false" :show-fab="false">
    <div class="customer-page">
      <UserNavbar
      :show-back-button="false"
      :show-fallback-message="false"
      @logout-request="onLogout"
    />

    <main class="customer-main finder">
      <!-- Same racing-blue field and swept photo as the home page -->
      <section class="finder-hero">
        <div class="finder-hero-copy">
          <h1>{{ isAllMode ? $t('allCambodia') : provinceLabel(selectedProvince) }}</h1>
          <p>{{ isAllMode ? $t('browseAllBranches') : $t('userDashboardDesc') }}</p>
          <ul v-if="!isLoading && !isLoadingVehicles && selectedProvinceShops.length" class="finder-stats">
            <li><strong>{{ selectedProvinceShops.length }}</strong> {{ $t('branches') }}</li>
            <li><strong>{{ provinceVehicles.length }}</strong> {{ $t('vehicles') }}</li>
            <li><strong>{{ availableVehiclesCount }}</strong> {{ $t('available') }}</li>
          </ul>
        </div>
        <img class="finder-hero-photo" :src="currentBanner" alt="" />
      </section>

      <section class="finder-dock">
        <form class="finder-form" role="search" aria-labelledby="shop-finder-title" @submit.prevent="searchProvince">
          <div class="finder-field">
            <label id="shop-finder-title" class="finder-label" for="province-search">{{ $t('shopFinderHelp') }}</label>
            <div class="finder-control">
              <input
                id="province-search"
                ref="provinceSearchInput"
                v-model="provinceQuery"
                type="text"
                autocomplete="off"
                spellcheck="false"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="province-suggestions"
                :aria-expanded="suggestionsOpen ? 'true' : 'false'"
                :aria-activedescendant="activeSuggestion >= 0 ? `province-option-${activeSuggestion}` : undefined"
                :placeholder="$t('shopFinderPlaceholder')"
                @input="onSearchInput"
                @focus="onSearchFocus"
                @blur="hideSuggestions"
                @keydown.down.prevent="moveSuggestion(1)"
                @keydown.up.prevent="moveSuggestion(-1)"
                @keydown.esc="hideSuggestions"
              />
              <button
                v-if="provinceQuery || !isAllMode"
                type="button"
                class="finder-clear"
                :aria-label="$t('shopFinderClear')"
                :title="$t('shopFinderClear')"
                @mousedown.prevent
                @click="clearSearch"
              >
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
              </button>
              <transition name="fade">
                <ul
                  v-if="suggestionsOpen"
                  id="province-suggestions"
                  class="finder-suggestions"
                  role="listbox"
                  :aria-label="$t('shopFinderSuggestions')"
                >
                  <li
                    v-for="(province, idx) in suggestions"
                    :id="`province-option-${idx}`"
                    :key="province"
                    :class="{ active: idx === activeSuggestion, selected: province === selectedProvince }"
                    role="option"
                    :aria-selected="idx === activeSuggestion ? 'true' : 'false'"
                    @mousedown.prevent="selectSuggestion(province)"
                    @mouseenter="activeSuggestion = idx"
                  >
                    <span>{{ provinceLabel(province) }}</span>
                    <small>{{ $t('shopCountLabel', shopCountFor(province)) }}</small>
                  </li>
                </ul>
              </transition>
            </div>
          </div>
          <button type="submit" class="finder-submit">
            {{ $t('shopFinderSearchBtn') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
          </button>
        </form>
        <div class="finder-status">
          <div aria-live="polite">
            <p v-if="searchError" class="finder-error">{{ searchError }}</p>
            <p v-else-if="!isLoading">{{ resultLine }}</p>
            <p v-if="userLocation || locating || locationStatus !== $t('enableLocation')">{{ locationStatus }}</p>
            <p v-if="dataError" class="finder-error">{{ dataError }}</p>
          </div>
          <button type="button" class="finder-locate" :disabled="locating" @click="enableLocation">
            <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
            {{ locating ? $t('detecting') : $t('useMyLocation') }}
          </button>
        </div>
      </section>

      <!-- Shops beside the map: clicking a province filters the list -->
      <section class="finder-results">
        <div class="finder-shops">
          <h2>{{ isAllMode ? $t('allBranches') : $t('ourBranchesIn', { province: provinceLabel(selectedProvince) }) }}</h2>

          <p v-if="isLoading || isLoadingVehicles" class="finder-empty">{{ $t('findingBranches') }}</p>
          <div v-else-if="selectedProvinceShops.length === 0" class="finder-empty">
            <p>{{ isAllMode ? $t('noBranchesAtAll') : $t('noBranchesYet', { province: provinceLabel(selectedProvince) }) }}</p>
            <button v-if="!isAllMode" type="button" class="finder-more-btn" @click="clearSearch">
              {{ $t('homeSeeAllShops') }}
            </button>
          </div>

          <template v-else>
            <ul class="branch-list">
              <li v-for="shop in visibleShops" :key="shop.id">
                <button type="button" class="branch-row" @click="openShopVehicles(shop)">
                  <span class="branch-avatar" aria-hidden="true">
                    <span>{{ String(shop.name || '?').trim().charAt(0).toUpperCase() }}</span>
                    <img
                      v-if="resolveImageUrl(shop.img_url_full || shop.img_url)"
                      :src="resolveImageUrl(shop.img_url_full || shop.img_url)"
                      alt=""
                      loading="lazy"
                      @error="(e) => e.target.style.display='none'"
                    />
                  </span>
                  <span class="branch-body">
                    <span class="branch-name">{{ shop.name }}</span>
                    <span v-if="shop.address || shop.location" class="branch-place">{{ shop.address || shop.location }}</span>
                    <span class="branch-meta">
                      <span v-if="shop.rating">
                        <i class="fa-solid fa-star" aria-hidden="true"></i> {{ shop.rating }}
                        <template v-if="shop.total_reviews">({{ shop.total_reviews }})</template>
                      </span>
                      <span v-if="shop.phone"><i class="fa-solid fa-phone" aria-hidden="true"></i> {{ shop.phone }}</span>
                      <span v-if="shop.vehicleCount > 0">{{ $t('vehicleCount', shop.vehicleCount) }}</span>
                      <span v-if="shop.distanceKm !== null && Number.isFinite(shop.distanceKm)">
                        <i class="fa-solid fa-location-arrow" aria-hidden="true"></i> {{ formatDistance(shop.distanceKm) }}
                      </span>
                    </span>
                  </span>
                  <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                </button>
              </li>
            </ul>

            <div v-if="selectedProvinceShops.length > SHOP_PAGE_SIZE" class="finder-more">
              <p>{{ $t('showingShopsOf', { shown: visibleShops.length, total: selectedProvinceShops.length }) }}</p>
              <button v-if="remainingShops > 0" type="button" class="finder-more-btn" @click="showMoreShops">
                {{ $t('showMoreShops', { count: Math.min(remainingShops, SHOP_PAGE_SIZE) }) }}
              </button>
              <button v-else type="button" class="finder-more-btn" @click="showFewerShops">
                {{ $t('showFewerShops') }}
              </button>
            </div>
          </template>
        </div>

        <div class="finder-map">
          <CambodiaMap :shops="shops" :selectedProvince="selectedProvince" @select-province="selectProvince" />
        </div>
      </section>
    </main>

    <CommonFooter />
  </div>
  </MobileCustomerLayout>
</template>

<style scoped>
.finder {
  --gutter: max(20px, calc((100% - 1240px) / 2));
  container-type: inline-size;
}

/* ---------- Hero ---------- */
.finder-hero {
  display: grid;
  overflow: hidden;
  color: #fff;
  background: var(--color-primary);
}

.finder-hero-copy {
  padding: 36px 20px 28px;
}

.finder-hero h1 {
  font-size: clamp(2.3rem, 5vw, 4rem);
  line-height: 1.06;
  letter-spacing: -0.02em;
}

.finder-hero p {
  max-width: 32em;
  margin-top: 14px;
  font-size: 1.1rem;
  color: #dde3f9;
}

.finder-stats {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 28px;
  margin-top: 22px;
  font-weight: 600;
}

.finder-stats strong {
  margin-right: 4px;
  font-family: var(--font-serif);
  font-size: 1.7rem;
  font-weight: 400;
  color: var(--color-yellow);
}

.finder-hero-photo {
  width: calc(100% - 28px);
  height: 210px;
  margin-left: 28px;
  object-fit: cover;
  border-top-left-radius: 42% 100%;
  box-shadow: -10px 0 0 var(--color-primary), -18px 0 0 var(--color-yellow), -23px 0 0 var(--color-primary), -26px 0 0 var(--color-yellow);
}

/* ---------- Search ---------- */
.finder-dock {
  position: relative;
  z-index: 5;
  margin: -40px var(--gutter) 0;
  border-radius: 6px;
  background: #fff;
  box-shadow: 0 18px 50px rgba(20, 22, 27, 0.2);
}

.finder-form {
  display: grid;
  gap: 14px;
  padding: 18px;
}

.finder-label {
  display: block;
  margin-bottom: 4px;
  font-size: 0.92rem;
  font-weight: 600;
  color: #636874;
}

.finder-control {
  position: relative;
}

.finder-control input {
  width: 100%;
  min-height: 44px;
  padding: 4px 48px 4px 0;
  color: #14161b;
  font-family: var(--font-serif);
  font-size: 1.4rem;
  border: 0;
  border-bottom: 2px solid #14161b;
  border-radius: 0;
  outline: 0;
  background: transparent;
}

.finder-control input:focus {
  border-bottom-color: var(--color-primary);
  box-shadow: 0 3px 0 var(--color-primary);
}

.finder-control input::placeholder {
  color: #858a96;
}

.finder-clear {
  position: absolute;
  top: 0;
  right: 0;
  width: 44px;
  height: 44px;
  font-size: 1.1rem;
  color: #14161b;
}

.finder-suggestions {
  position: absolute;
  top: calc(100% + 6px);
  right: 0;
  left: 0;
  z-index: 50;
  max-height: 320px;
  overflow-y: auto;
  border-radius: 4px;
  background: #fff;
  box-shadow: 0 18px 50px rgba(20, 22, 27, 0.28);
}

.finder-suggestions li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  min-height: 46px;
  padding: 8px 16px;
  font-weight: 600;
  cursor: pointer;
  border-bottom: 1px solid #eceef1;
}

.finder-suggestions li.active {
  background: #eef1fc;
}

.finder-suggestions li.selected {
  color: var(--color-primary);
}

.finder-suggestions small {
  font-size: 0.88rem;
  font-weight: 500;
  color: #636874;
}

.finder-submit {
  font-size: 1rem;
  min-height: 52px;
  padding: 0 28px;
  font-weight: 700;
  color: #14161b;
  border-radius: 4px;
  background: var(--color-yellow);
}

.finder-submit:hover {
  background: #ffde6b;
}

.finder-submit i {
  margin-left: 8px;
}

.finder-status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 20px;
  padding: 8px 18px;
  color: #4c505b;
  border-top: 1px solid #d9dbe0;
}

.finder-error {
  color: #b91c1c;
}

.finder-locate {
  font-size: 0.95rem;
  min-height: 40px;
  font-weight: 600;
  color: var(--color-primary);
}

.finder-locate:hover:not(:disabled) {
  text-decoration: underline;
  text-underline-offset: 5px;
}

/* ---------- Results ---------- */
.finder-results {
  display: grid;
  gap: 48px;
  padding: clamp(48px, 6vw, 84px) var(--gutter);
}

.finder-shops {
  min-width: 0;
}

.finder-shops h2 {
  margin-bottom: 24px;
  font-size: clamp(1.8rem, 3.6vw, 2.7rem);
  line-height: 1.12;
  letter-spacing: -0.015em;
  color: #14161b;
}

.finder-empty {
  padding: 28px;
  font-size: 1.05rem;
  border-radius: 4px;
  background: #f1f2f4;
}

.finder-empty .finder-more-btn {
  margin-top: 18px;
}

.branch-list {
  border-top: 2px solid #14161b;
}

.branch-row {
  font-size: 1rem;
  display: flex;
  align-items: center;
  gap: 18px;
  width: 100%;
  padding: 20px 0;
  color: #14161b;
  text-align: left;
  border-bottom: 1px solid #d9dbe0;
}

.branch-avatar {
  position: relative;
  display: grid;
  flex: none;
  place-items: center;
  width: 128px;
  height: 96px;
  overflow: hidden;
  font-family: var(--font-serif);
  font-size: 1.9rem;
  color: #fff;
  border-radius: 4px;
  background: var(--color-primary);
}

.branch-avatar img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.branch-body {
  display: grid;
  flex: 1;
  min-width: 0;
}

.branch-name {
  overflow: hidden;
  font-family: var(--font-serif);
  font-size: 1.4rem;
  line-height: 1.35;
  white-space: nowrap;
  text-overflow: ellipsis;
  transition: color 0.2s ease;
}

.branch-row:hover .branch-name {
  color: var(--color-primary);
}

.branch-place {
  overflow: hidden;
  color: #636874;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.branch-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 18px;
  font-weight: 600;
}

.branch-meta .fa-star {
  color: #c98a00;
}

.branch-row > i {
  margin-right: 6px;
  transition: transform 0.3s ease;
}

.branch-row:hover > i {
  transform: translateX(6px);
}

.finder-more {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  margin-top: 24px;
  color: #636874;
}

.finder-more-btn {
  min-height: 46px;
  padding: 0 22px;
  font-weight: 700;
  color: #14161b;
  border: 2px solid #14161b;
  border-radius: 4px;
}

.finder-more-btn:hover {
  color: #fff;
  background: #14161b;
}

.finder-map {
  min-width: 0;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.15s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

@media (min-width: 640px) {
  .finder-form {
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: end;
    padding: 22px 26px;
  }

  .finder-status {
    padding-inline: 26px;
  }
}

@media (min-width: 900px) {
  .finder-hero {
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr);
    min-height: 400px;
  }

  .finder-hero-copy {
    align-self: center;
    padding: 48px 40px 88px max(20px, calc((100cqw - 1240px) / 2));
  }

  .finder-hero-photo {
    height: 100%;
    contain: size;
  }

  .finder-results {
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
    gap: 64px;
  }

  .finder-map {
    position: sticky;
    top: 92px;
    align-self: start;
  }
}
</style>
