<template>
  <main class="home-page">
    <header class="top-nav">
      <RouterLink to="/" class="brand-container" :aria-label="$t('appName')">
        <BrandLogo />
      </RouterLink>

      <nav class="nav-auth" :aria-label="$t('homeMainNav')">
        <RouterLink class="nav-link nav-link--browse" to="/view_shop">{{ $t('homeFindVehicles') }}</RouterLink>
        <LanguageSwitcher />
        <RouterLink class="nav-link" to="/login">{{ $t('signIn') }}</RouterLink>
        <RouterLink class="btn-signup" to="/chooserole">{{ $t('signUp') }}</RouterLink>
      </nav>
    </header>

    <!-- Hero: racing-blue field beside a photo of Angkor Wat -->
    <section class="hero" aria-labelledby="home-hero-title">
      <div class="hero-copy">
        <h1 id="home-hero-title">{{ $t('homeHeroTitleShort') }}</h1>
        <p class="hero-subtitle">{{ $t('homeHeroSubShort') }}</p>
        <p class="hero-note">
          <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
          {{ $t('homeBrowseFree') }}
        </p>
      </div>
      <img class="hero-photo" :src="IMAGES.hero" alt="" fetchpriority="high" />
    </section>

    <div class="search-dock">
      <form class="hero-search" role="search" @submit.prevent="findVehicles">
        <div>
          <label class="hero-search-label" for="home-province">{{ $t('homeSearchLabel') }}</label>
          <span class="hero-search-control">
            <select id="home-province" v-model="searchProvince">
              <option value="">{{ $t('allProvincesOption') }}</option>
              <option v-for="name in provinceOptions" :key="name" :value="name">{{ placeLabel(name) }}</option>
            </select>
            <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
          </span>
        </div>
        <button type="submit" class="btn-solid">
          {{ $t('homeFindVehicles') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
        </button>
      </form>
      <div class="hero-quick">
        <span>{{ $t('homePopularPlaces') }}</span>
        <button v-for="place in quickPlaces" :key="place" type="button" @click="goToProvince(place)">{{ placeLabel(place) }}</button>
      </div>
    </div>

    <!-- Trust + live numbers -->
    <section class="facts" :aria-label="$t('homeStatsLabel')">
      <ul class="trust-list">
        <li><i class="fa-solid fa-shield-halved" aria-hidden="true"></i>{{ $t('homeTrustVerified') }}</li>
        <li><i class="fa-solid fa-qrcode" aria-hidden="true"></i>{{ $t('homeTrustPay') }}</li>
        <li><i class="fa-solid fa-tag" aria-hidden="true"></i>{{ $t('homeTrustPrices') }}</li>
      </ul>
      <ul v-if="heroStats.length" class="stat-list">
        <li v-for="stat in heroStats" :key="stat.key">
          <strong>{{ stat.count }}</strong>
          <span>{{ stat.word }}</span>
        </li>
      </ul>
    </section>

    <!-- Vehicle types: the panel you point at opens up -->
    <section class="section" aria-labelledby="home-categories-title">
      <div class="section-head">
        <h2 id="home-categories-title">{{ $t('homeCategoriesTitle') }}</h2>
        <p>{{ $t('homeCategoriesSub') }}</p>
      </div>

      <div class="garage">
        <RouterLink
          v-for="item in categories"
          :key="item.key"
          to="/view_shop"
          class="garage-panel"
          :class="{ 'is-open': openCategory === item.key }"
          @mouseenter="openCategory = item.key"
          @focus="openCategory = item.key"
        >
          <span class="garage-photo"><img :src="item.image" alt="" loading="lazy" /></span>
          <span class="garage-caption">
            <span>
              <span class="garage-name">{{ item.title }}</span>
              <span v-if="item.count > 0" class="garage-count">{{ $t('vehicleCount', item.count) }}</span>
            </span>
            <span class="garage-go">
              <span>{{ $t('homeCategoryCta') }}</span>
              <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </span>
          </span>
        </RouterLink>
      </div>
    </section>

    <!-- How it works: one tab for renters, one for shop owners -->
    <section class="road" aria-labelledby="home-steps-title">
      <div class="road-head">
        <div class="section-head">
          <h2 id="home-steps-title">{{ $t('homeStepsTitle') }}</h2>
          <p>{{ stepsTab === 'rent' ? $t('homeStepsSub') : $t('homeOwnerStepsSub') }}</p>
        </div>

        <div class="steps-tabs" role="group" aria-labelledby="home-steps-title">
          <button
            type="button"
            :aria-pressed="stepsTab === 'rent'"
            :class="{ active: stepsTab === 'rent' }"
            @click="stepsTab = 'rent'"
          >{{ $t('homeStepsTabRent') }}</button>
          <button
            type="button"
            :aria-pressed="stepsTab === 'own'"
            :class="{ active: stepsTab === 'own' }"
            @click="stepsTab = 'own'"
          >{{ $t('homeStepsTabOwn') }}</button>
        </div>
      </div>

      <ol class="steps">
        <li v-for="(step, idx) in activeSteps" :key="step.title" class="step">
          <span class="step-num" aria-hidden="true">{{ idx + 1 }}</span>
          <div>
            <span class="visually-hidden">{{ $t('homeStepLabel', { n: idx + 1 }) }}</span>
            <h3>{{ step.title }}</h3>
            <p>{{ step.description }}</p>
          </div>
        </li>
      </ol>

      <div class="steps-action">
        <RouterLink :to="stepsTab === 'rent' ? '/view_shop' : ownerRegisterPath" class="btn-solid">
          {{ stepsTab === 'rent' ? $t('homeStartBrowsing') : $t('homeOwnerBtn') }}
          <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
        </RouterLink>
      </div>
    </section>

    <!-- Destinations: the photo follows the name you point at -->
    <section class="section" aria-labelledby="home-destinations-title">
      <div class="section-head">
        <h2 id="home-destinations-title">{{ $t('homeDestinationsTitle') }}</h2>
        <p>{{ $t('homeDestinationsSub') }}</p>
      </div>

      <div class="places">
        <div class="places-stage" aria-hidden="true">
          <img
            v-for="place in destinations"
            :key="place.name"
            :src="place.image"
            :class="{ 'is-open': openPlace === place.name }"
            alt=""
            loading="lazy"
          />
        </div>
        <ul class="places-list">
          <li v-for="place in destinations" :key="place.name">
            <button
              type="button"
              class="place"
              :class="{ 'is-open': openPlace === place.name }"
              @mouseenter="openPlace = place.name"
              @focus="openPlace = place.name"
              @click="goToProvince(place.name)"
            >
              <img class="place-thumb" :src="place.image" alt="" loading="lazy" />
              <span class="place-text">
                <span class="place-name">{{ placeLabel(place.name) }}</span>
                <span class="place-meta">{{ place.shops > 0 ? $t('shopCountLabel', place.shops) : $t('homeExploreProvince') }}</span>
              </span>
              <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </button>
          </li>
        </ul>
      </div>
    </section>

    <!-- Shops -->
    <section class="section" aria-labelledby="home-shops-title">
      <div class="section-head">
        <h2 id="home-shops-title">{{ $t('homeShopsTitle') }}</h2>
        <p>{{ $t('homeShopsSub') }}</p>
      </div>

      <div v-if="isLoading" class="shop-list" aria-live="polite" :aria-label="$t('findingBranches')">
        <div v-for="n in 4" :key="n" class="shop-row shop-row--skeleton" aria-hidden="true">
          <span class="shop-avatar"></span>
          <span class="shop-row-lines"><span></span><span></span></span>
        </div>
      </div>
      <div v-else-if="error" class="state-box" role="alert">
        <p>{{ error }}</p>
        <button type="button" class="btn-line" @click="fetchData">{{ $t('retry') }}</button>
      </div>
      <div v-else-if="featuredShops.length === 0" class="state-box">
        <h3>{{ $t('homeNoShopsTitle') }}</h3>
        <p>{{ $t('homeNoShopsDesc') }}</p>
        <RouterLink :to="ownerRegisterPath" class="btn-line">{{ $t('homeListShopBtn') }}</RouterLink>
      </div>

      <template v-else>
        <div class="shop-list">
          <RouterLink
            v-for="shop in featuredShops"
            :key="shop.id"
            :to="`/shop/${shop.id}/vehicles`"
            class="shop-row"
          >
            <span class="shop-avatar" aria-hidden="true">
              <span>{{ shopInitial(shop) }}</span>
              <img
                v-if="getShopImage(shop)"
                :src="getShopImage(shop)"
                alt=""
                loading="lazy"
                @error="$event.target.style.display='none'"
              />
            </span>
            <span class="shop-row-body">
              <span class="shop-row-name">{{ shop.name }}</span>
              <span class="shop-row-meta">
                <span v-if="shop.city?.name || shop.address">{{ placeLabel(shop.city?.name) || shop.address }}</span>
                <span v-if="shopRating(shop)">
                  <i class="fa-solid fa-star" aria-hidden="true"></i> {{ shopRating(shop) }}
                  <template v-if="shop.total_reviews">({{ shop.total_reviews }})</template>
                </span>
                <span v-if="shop.vehicle_count">{{ $t('vehicleCount', shop.vehicle_count) }}</span>
              </span>
            </span>
            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
          </RouterLink>
        </div>

        <div v-if="shopTotal > featuredShops.length" class="shop-more">
          <RouterLink to="/view_shop" class="btn-line">
            {{ $t('homeSeeAllShopsCount', { count: shopTotal }) }}
            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
          </RouterLink>
        </div>
      </template>
    </section>

    <!-- Popular vehicles (only when there are some with photos) -->
    <section v-if="!isLoading && !error && trendingRides.length" class="section" aria-labelledby="home-rides-title">
      <div class="section-head">
        <h2 id="home-rides-title">{{ $t('homePopularTitle') }}</h2>
        <p>{{ $t('homePopularSub') }}</p>
      </div>

      <div class="ride-grid">
        <RouterLink
          v-for="vehicle in trendingRides"
          :key="vehicle.id"
          :to="`/vehicles/${vehicle.id}`"
          class="ride-card"
        >
          <div class="ride-image">
            <img :src="getVehicleImage(vehicle) || PLACEHOLDER_IMAGE" :alt="vehicleName(vehicle)" loading="lazy" @error="onImageError" />
          </div>
          <h3>{{ vehicleName(vehicle) }}</h3>
          <p>{{ [vehicle.shop?.name || vehicle.type, vehicle.brand].filter(Boolean).join(' · ') }}</p>
          <div class="ride-foot">
            <strong>${{ vehicle.price_per_day }}<small>{{ $t('perDayShort') }}</small></strong>
            <span v-if="Number(vehicle.rating) > 0">
              <i class="fa-solid fa-star" aria-hidden="true"></i> {{ Number(vehicle.rating).toFixed(1) }}
            </span>
          </div>
        </RouterLink>
      </div>
    </section>

    <!-- Shop owners -->
    <section class="owner-cta" aria-labelledby="home-owner-title">
      <img class="owner-cta-photo" :src="IMAGES.owner" alt="" loading="lazy" />
      <div class="owner-cta-text">
        <h2 id="home-owner-title">{{ $t('homeOwnerTitle') }}</h2>
        <p>{{ $t('homeOwnerDesc') }}</p>
        <ul class="owner-points">
          <li><i class="fa-solid fa-check" aria-hidden="true"></i>{{ $t('homeOwnerPoint1') }}</li>
          <li><i class="fa-solid fa-check" aria-hidden="true"></i>{{ $t('homeOwnerPoint2') }}</li>
          <li><i class="fa-solid fa-check" aria-hidden="true"></i>{{ $t('homeOwnerPoint3') }}</li>
        </ul>
        <RouterLink :to="ownerRegisterPath" class="btn-solid btn-solid--ink">
          {{ $t('homeOwnerBtn') }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
        </RouterLink>
      </div>
    </section>

    <footer class="footer">
      <div class="footer-main">
        <div class="footer-brand">
          <span class="footer-name">Chong Choul</span>
          <p class="footer-desc">{{ $t('appDescription') }}</p>
        </div>

        <div class="footer-col">
          <h2 class="footer-heading">{{ $t('homeFooterExplore') }}</h2>
          <RouterLink class="footer-link" to="/">{{ $t('home') }}</RouterLink>
          <RouterLink class="footer-link" to="/view_shop">{{ $t('homeFindVehicles') }}</RouterLink>
          <RouterLink class="footer-link" to="/login">{{ $t('signIn') }}</RouterLink>
          <RouterLink class="footer-link" to="/chooserole">{{ $t('signUp') }}</RouterLink>
        </div>

        <div class="footer-col">
          <h2 class="footer-heading">{{ $t('homeFooterOwners') }}</h2>
          <RouterLink class="footer-link" :to="ownerRegisterPath">{{ $t('homeListShopBtn') }}</RouterLink>
        </div>

        <div class="footer-col">
          <h2 class="footer-heading">{{ $t('language') }}</h2>
          <LanguageSwitcher variant="list" />
        </div>
      </div>

      <div class="footer-bottom">
        <span>{{ $t('footerCopyright') }}</span>
        <span>Photos: Pexels &amp; Unsplash</span>
      </div>
    </footer>
  </main>
</template>

<script setup>
import { API_ORIGIN } from '@/services/apiBase'
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { readSavedList, saveList } from '@/utils/savedLists'
import api, { vehicleApi, cityApi } from '@/services/api'
import '@/css/HomeView.css'
import { provinceName } from '@/utils/provinces'
import BrandLogo from '@/components/BrandLogo.vue'
import LanguageSwitcher from '@/components/LanguageSwitcher.vue'

const { t, locale } = useI18n()
const placeLabel = (name) => provinceName(name, locale.value)
const router = useRouter()

// Shop owners sign up through the role-aware register page.
const ownerRegisterPath = '/register?role=shop_owner'

const CAMBODIA_PROVINCES = [
  'Banteay Meanchey', 'Battambang', 'Kampong Cham', 'Kampong Chhnang', 'Kampong Speu',
  'Kampong Thom', 'Kampot', 'Kandal', 'Kep', 'Koh Kong', 'Kratie', 'Mondulkiri',
  'Oddar Meanchey', 'Pailin', 'Phnom Penh', 'Preah Sihanouk', 'Preah Vihear', 'Prey Veng',
  'Pursat', 'Ratanakiri', 'Siem Reap', 'Stung Treng', 'Svay Rieng', 'Takeo', 'Tboung Khmum'
]
const searchProvince = ref('')

// Real photographs (Pexels / Unsplash free licences), served from their CDNs
// like the province banners on the customer page.
const pexels = (id, w = 1600) => `https://images.pexels.com/photos/${id}/pexels-photo-${id}.jpeg?auto=compress&cs=tinysrgb&w=${w}`
const unsplash = (id, w = 900) => `https://images.unsplash.com/${id}?auto=format&fit=crop&w=${w}&q=75`
const IMAGES = {
  hero: pexels(11844578, 2000), // Angkor Wat, Siem Reap
  owner: unsplash('photo-1720655258726-b9c639999298', 1800), // street full of motorbikes
  motorbike: unsplash('photo-1795309468691-b1a50d962405', 1400),
  car: unsplash('photo-1552519507-da3b142c6e3d', 1400),
  bicycle: unsplash('photo-1523740856324-f2ce89135981', 1400),
}
const DESTINATIONS = [
  { name: 'Siem Reap', image: pexels(11844578, 1200) },
  { name: 'Phnom Penh', image: pexels(33871002, 900) },
  { name: 'Preah Sihanouk', image: pexels(1379944, 900) },
  { name: 'Kampot', image: pexels(19525920, 900) },
  { name: 'Battambang', image: pexels(33529396, 900) },
]
const quickPlaces = ['Phnom Penh', 'Siem Reap', 'Kampot', 'Preah Sihanouk']
const stepsTab = ref('rent')

// Which vehicle panel is open and which destination photo is showing.
const openCategory = ref('motorbike')
const openPlace = ref(DESTINATIONS[0].name)

const PLACEHOLDER_IMAGE =
  'data:image/svg+xml;utf8,' +
  encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="400" height="300" fill="#f1f5f9"/><g fill="none" stroke="#94a3b8" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"><circle cx="130" cy="190" r="38"/><circle cx="270" cy="190" r="38"/><path d="M130 190l45-70h50l45 70M175 120h-25M225 120l20-25h25"/></g></svg>'
  )
const onImageError = (event) => {
  if (event?.target && event.target.src !== PLACEHOLDER_IMAGE) event.target.src = PLACEHOLDER_IMAGE
}
const vehicleName = (v) => v?.name || [v?.brand, v?.model].filter(Boolean).join(' ') || t('vehicle2')
const shopRating = (shop) => {
  const r = Number(shop?.average_rating ?? shop?.rating ?? 0)
  return r > 0 ? r.toFixed(1) : ''
}
const totalFromResponse = (res, list) => {
  const total = Number(res?.data?.meta?.total ?? res?.data?.total)
  return Number.isFinite(total) && total > 0 ? total : list.length
}
const shopTotal = ref(0)
const vehicleTotal = ref(0)

const shops = ref([])
const vehicles = ref([])
const cities = ref([])
const isLoading = ref(true)
const error = ref('')

// Resolve image URLs
const getPublicOrigin = () => {
  try {
    const origin = window.location.origin
    if (!origin.includes('127.0.0.1') && !origin.includes('localhost')) {
      return origin
    }
  } catch {
    // ignore
  }
  return null
}

// Images live on the backend, not on the frontend's host.
const getApiOrigin = () => API_ORIGIN

const resolveImageUrl = (url) => {
  if (!url) return null
  if (/^(https?:\/\/|data:|blob:)/i.test(url)) {
    const publicOrigin = getPublicOrigin()
    if (publicOrigin && /^https?:\/\/127\.0\.0\.1(:[0-9]+)?\//i.test(url)) {
      return url.replace(/^https?:\/\/[^\/]+/, API_ORIGIN || publicOrigin)
    }
    return url
  }
  const clean = String(url).replace(/^\/+/, '')
  return `${getApiOrigin()}/storage/${clean}`
}

const getShopImage = (shop) => {
  if (!shop) return ''
  return resolveImageUrl(shop.img_url_full || shop.img_url || shop.image || '')
}

const getVehicleImage = (v) => {
  if (!v) return ''
  const fromPhotos = Array.isArray(v.photo_urls) && v.photo_urls.length > 0 ? v.photo_urls[0] : null
  return resolveImageUrl(v.image_url_full || fromPhotos || v.image_url || '')
}

const listFrom = (response) => {
  const data = response.data?.data || response.data || []
  return Array.isArray(data) ? data : []
}

const showLists = (shopList, vehicleList, cityList) => {
  shops.value = shopList.filter(s => s.status === 'active' || !s.status)
  shopTotal.value = shops.value.length
  vehicles.value = vehicleList
  vehicleTotal.value = vehicleList.length
  cities.value = cityList
}

// Fetch real data
const fetchData = async () => {
  error.value = ''
  const saved = ['shops', 'vehicles', 'cities'].map(readSavedList)
  const hasSaved = saved.every(Boolean)
  if (hasSaved) showLists(...saved)
  isLoading.value = !hasSaved
  try {
    const [shopsRes, vehiclesRes, citiesRes] = await Promise.all([
      api.get('/shops', { params: { per_page: 500 } }),
      vehicleApi.getAll({ per_page: 500 }),
      cityApi.getAll()
    ])
    const lists = [shopsRes, vehiclesRes, citiesRes].map(listFrom)
    showLists(...lists)
    vehicleTotal.value = totalFromResponse(vehiclesRes, lists[1])
    ;['shops', 'vehicles', 'cities'].forEach((name, i) => saveList(name, lists[i]))
  } catch (err) {
    if (!hasSaved) error.value = err?.response ? t('homeLoadFailed') : t('errorNetwork')
  } finally {
    isLoading.value = false
  }
}

onMounted(fetchData)

// "12 vehicles" / "យានយន្ត 12" -> just the word, so the number can be styled on its own.
const wordOnly = (text) => String(text).replace(/\s*\d+\s*/g, ' ').trim()

// Hero stats — only real, non-zero numbers are shown.
const heroStats = computed(() => {
  if (isLoading.value || error.value) return []
  return [
    { key: 'vehicles', count: vehicleTotal.value, word: wordOnly(t('vehicleCount', vehicleTotal.value)) },
    { key: 'shops', count: shopTotal.value, word: wordOnly(t('shopCountLabel', shopTotal.value)) },
    { key: 'provinces', count: cities.value.length, word: wordOnly(t('provinceCountLabel', cities.value.length)) }
  ].filter((stat) => stat.count > 0)
})

// Province choices for the hero search: the cities the API knows about,
// falling back to Cambodia's provinces before (or if) they load.
const provinceOptions = computed(() => {
  const fromApi = cities.value.map((c) => String(c?.name || '').trim()).filter(Boolean)
  const list = fromApi.length ? fromApi : CAMBODIA_PROVINCES
  return Array.from(new Set(list)).sort((a, b) => a.localeCompare(b))
})

const goToProvince = (province) => {
  router.push(province ? { path: '/view_shop', query: { province } } : '/view_shop')
}
const findVehicles = () => goToProvince(searchProvince.value)

// Shops per destination, matched on the shop's province or address.
const destinations = computed(() =>
  DESTINATIONS.map((place) => {
    const key = place.name.toLowerCase()
    const shopsHere = shops.value.filter((shop) =>
      String(shop.city?.name || '').toLowerCase() === key ||
      String(shop.address || '').toLowerCase().includes(key)
    ).length
    return { ...place, shops: shopsHere }
  })
)

const shopInitial = (shop) => String(shop?.name || '?').trim().charAt(0).toUpperCase()

// Vehicle counts by type for category cards
const carCount = computed(() =>
  vehicles.value.filter(v => {
    const t = (v.type || v.category || '').toLowerCase()
    return ['car', 'suv', 'sedan', 'truck', 'van'].some(k => t.includes(k))
  }).length
)
const motorbikeCount = computed(() =>
  vehicles.value.filter(v => {
    const t = (v.type || v.category || '').toLowerCase()
    return ['motorbike', 'motorcycle', 'moto', 'scooter', 'bike'].some(k => t.includes(k))
  }).length
)
const bicycleCount = computed(() =>
  vehicles.value.filter(v => {
    const t = (v.type || v.category || '').toLowerCase()
    return ['bicycle', 'bicy', 'cycle'].some(k => t.includes(k))
  }).length
)

const categories = computed(() => [
  { key: 'motorbike', title: t('motorbikes'), count: motorbikeCount.value, image: IMAGES.motorbike },
  { key: 'car', title: t('cars'), count: carCount.value, image: IMAGES.car },
  { key: 'bicycle', title: t('bicycles'), count: bicycleCount.value, image: IMAGES.bicycle }
])

const steps = computed(() => [
  { title: t('homeStep1Title'), description: t('homeStep1Desc') },
  { title: t('homeStep2Title'), description: t('homeStep2Desc') },
  { title: t('homeStep3Title'), description: t('homeStep3Desc') }
])

const ownerSteps = computed(() => [
  { title: t('homeOwnerStep1Title'), description: t('homeOwnerStep1Desc') },
  { title: t('homeOwnerStep2Title'), description: t('homeOwnerStep2Desc') },
  { title: t('homeOwnerStep3Title'), description: t('homeOwnerStep3Desc') }
])
const activeSteps = computed(() => (stepsTab.value === 'rent' ? steps.value : ownerSteps.value))

// The home page shows only a few of the best shops; the full list lives on /view_shop.
// Shops with vehicles come first, then by rating, reviews and fleet size.
const FEATURED_SHOP_LIMIT = 4
const featuredShops = computed(() => {
  const score = (shop) => [
    Number(shop.vehicle_count || 0) > 0 ? 1 : 0,
    Number(shop.average_rating ?? shop.rating ?? 0),
    Number(shop.total_reviews || 0),
    Number(shop.vehicle_count || 0)
  ]
  return [...shops.value]
    .sort((a, b) => {
      const sa = score(a), sb = score(b)
      for (let k = 0; k < sa.length; k++) if (sb[k] !== sa[k]) return sb[k] - sa[k]
      return 0
    })
    .slice(0, FEATURED_SHOP_LIMIT)
})

// Trending rides (limit to 8, available vehicles with images)
const trendingRides = computed(() =>
  vehicles.value
    .filter(v => String(v.status || '').toLowerCase() === 'available' && (v.image_url_full || v.image_url))
    .slice(0, 8)
)
</script>
