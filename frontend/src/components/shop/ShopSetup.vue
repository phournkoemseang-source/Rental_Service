<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { cityApi, shopApi } from '@/services/api'
import { extractCoordinatesFromMapUrl } from '@/utils/shopLocation'
import { isValidPhone } from '@/utils/phone'
import { provinceName } from '@/utils/provinces'
import { shrinkImage } from '@/utils/shrinkImage'
import '@/css/ShopSetup.css'

const props = defineProps({
  shop: { type: Object, default: null },
  startStep: { type: Number, default: 1 }
})
const emit = defineEmits(['close', 'saved'])
const { t, locale } = useI18n()

const isEdit = computed(() => Boolean(props.shop?.id))
const step = ref(isEdit.value ? props.startStep : 1)
const steps = computed(() => [
  { id: 1, label: t('shopSetup.step1') },
  { id: 2, label: t('shopSetup.step2') },
  { id: 3, label: t('shopSetup.step3') }
])

const storedPhone = () => {
  try {
    return JSON.parse(localStorage.getItem('user') || '{}')?.phone || ''
  } catch {
    return ''
  }
}

const form = reactive({
  name: props.shop?.name || '',
  phone: props.shop?.phone || storedPhone(),
  description: props.shop?.description || '',
  city_id: props.shop?.city_id || '',
  address: props.shop?.address || '',
  latitude: props.shop?.latitude || '',
  longitude: props.shop?.longitude || '',
  map_url: props.shop?.map_url || ''
})

const errors = reactive({ name: '', phone: '', city: '', location: '', photo: '', save: '' })
const cities = ref([])
const locating = ref(false)
const saving = ref(false)
const photoFile = ref(null)
const photoPreview = ref(props.shop?.img_url_full || '')
const photoInput = ref(null)

const cityName = computed(
  () => cities.value.find((city) => String(city.id) === String(form.city_id))?.name || ''
)
const hasPin = computed(() => Boolean(form.latitude && form.longitude))
const mapSrc = computed(() => {
  const lat = Number(form.latitude)
  const lng = Number(form.longitude)
  return `https://www.openstreetmap.org/export/embed.html?bbox=${lng - 0.006},${lat - 0.004},${lng + 0.006},${lat + 0.004}&layer=mapnik&marker=${lat},${lng}`
})

// A pasted link moves the pin. Short links can't be read here, so the pin is
// cleared and the server works it out when saving.
const onMapLink = () => {
  const coords = extractCoordinatesFromMapUrl(form.map_url)
  form.latitude = coords ? String(coords.lat) : ''
  form.longitude = coords ? String(coords.lng) : ''
}

const useMyLocation = () => {
  errors.location = ''
  if (!navigator.geolocation) {
    errors.location = t('shopSetup.locationFailed')
    return
  }
  locating.value = true
  navigator.geolocation.getCurrentPosition(
    ({ coords }) => {
      form.latitude = coords.latitude.toFixed(7)
      form.longitude = coords.longitude.toFixed(7)
      form.map_url = `https://www.google.com/maps?q=${form.latitude},${form.longitude}`
      locating.value = false
    },
    () => {
      errors.location = t('shopSetup.locationFailed')
      locating.value = false
    },
    { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
  )
}

const setPreview = (url) => {
  if (photoPreview.value.startsWith('blob:')) URL.revokeObjectURL(photoPreview.value)
  photoPreview.value = url
}

const onPhoto = async (event) => {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  errors.photo = ''
  try {
    photoFile.value = await shrinkImage(file)
    setPreview(URL.createObjectURL(photoFile.value))
  } catch {
    errors.photo = t('shopSetup.photoFailed')
  }
}

const checkStep = (id) => {
  if (id === 1) {
    errors.name = form.name.trim() ? '' : t('shopSetup.nameNeeded')
    errors.phone = isValidPhone(form.phone) ? '' : t('shopSetup.phoneNeeded')
    return !errors.name && !errors.phone
  }
  if (id === 2) {
    // Older shops may have an address but no province; don't block them.
    errors.city = form.city_id || form.address.trim() ? '' : t('shopSetup.cityNeeded')
    return !errors.city
  }
  return true
}

watch(() => form.name, () => { errors.name = '' })
watch(() => form.phone, () => { errors.phone = '' })
watch(() => [form.city_id, form.address], () => { errors.city = '' })

const next = () => {
  if (checkStep(step.value)) step.value += 1
}

const goTo = (id) => {
  if (id < step.value) {
    step.value = id
    return
  }
  while (step.value < id && checkStep(step.value)) step.value += 1
}

const save = async () => {
  if (saving.value) return
  const badStep = [1, 2].find((id) => !checkStep(id))
  if (badStep) {
    step.value = badStep
    return
  }

  saving.value = true
  errors.save = ''
  const fields = {
    name: form.name.trim(),
    phone: form.phone.trim(),
    description: form.description.trim(),
    city_id: form.city_id,
    location: cityName.value || props.shop?.location || '',
    address: form.address.trim() || cityName.value,
    latitude: form.latitude,
    longitude: form.longitude,
    map_url: form.map_url.trim()
  }
  const payload = new FormData()
  Object.entries(fields).forEach(([key, value]) => payload.append(key, value ?? ''))
  if (photoFile.value) payload.append('img_url', photoFile.value)

  try {
    const { data } = isEdit.value
      ? await shopApi.update(props.shop.id, payload)
      : await shopApi.create(payload)
    emit('saved', data?.data || data)
  } catch (error) {
    const first = Object.values(error?.response?.data?.errors || {})[0]
    errors.save = (Array.isArray(first) ? first[0] : first) || error?.response?.data?.message || t('shopSaveFailed')
  } finally {
    saving.value = false
  }
}

const onKey = (event) => {
  if (event.key === 'Escape' && !saving.value) emit('close')
}

onMounted(async () => {
  window.addEventListener('keydown', onKey)
  try {
    const { data } = await cityApi.getAll()
    const list = data?.data || data
    cities.value = Array.isArray(list) ? list : []
    if (!form.city_id && props.shop?.location) {
      form.city_id = cities.value.find((city) => city.name === props.shop.location)?.id || ''
    }
  } catch {
    errors.save = t('errorNetwork')
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
  setPreview('')
})
</script>

<template>
  <div class="setup-overlay">
    <form class="setup" role="dialog" aria-modal="true" aria-labelledby="setup-title" novalidate @submit.prevent="step < 3 && !isEdit ? next() : save()">
      <header class="setup-head">
        <h2 id="setup-title">{{ isEdit ? $t('editShop') : $t('shopSetup.createTitle') }}</h2>
        <button type="button" class="setup-close" :aria-label="$t('close')" @click="emit('close')">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
      </header>

      <ol class="setup-steps">
        <li v-for="item in steps" :key="item.id" :class="{ on: step === item.id, done: step > item.id }">
          <button type="button" :aria-current="step === item.id ? 'step' : undefined" @click="goTo(item.id)">
            <span class="setup-num">
              <i v-if="step > item.id" class="fa-solid fa-check" aria-hidden="true"></i>
              <template v-else>{{ item.id }}</template>
            </span>
            {{ item.label }}
          </button>
        </li>
      </ol>

      <div class="setup-body">
        <template v-if="step === 1">
          <label class="setup-field">
            <span>{{ $t('shopName') }}</span>
            <input v-model="form.name" type="text" maxlength="255" autocomplete="organization" :placeholder="$t('shopNamePlaceholder')" />
            <small v-if="errors.name" class="setup-error" role="alert">{{ errors.name }}</small>
          </label>
          <label class="setup-field">
            <span>{{ $t('phoneNumber') }}</span>
            <input v-model="form.phone" type="tel" inputmode="tel" maxlength="20" autocomplete="tel" placeholder="012 345 678" />
            <small v-if="errors.phone" class="setup-error" role="alert">{{ errors.phone }}</small>
            <small v-else>{{ $t('shopSetup.phoneHelp') }}</small>
          </label>
          <label class="setup-field">
            <span>{{ $t('shopSetup.about') }} <em>{{ $t('shopSetup.optional') }}</em></span>
            <textarea v-model="form.description" rows="3" :placeholder="$t('shopSetup.aboutPlaceholder')"></textarea>
          </label>
        </template>

        <template v-else-if="step === 2">
          <label class="setup-field">
            <span>{{ $t('provinceCity2') }}</span>
            <select v-model="form.city_id">
              <option value="" disabled>{{ $t('selectAProvince') }}</option>
              <option v-for="city in cities" :key="city.id" :value="city.id">{{ provinceName(city.name, locale) }}</option>
            </select>
            <small v-if="errors.city" class="setup-error" role="alert">{{ errors.city }}</small>
          </label>
          <label class="setup-field">
            <span>{{ $t('address') }} <em>{{ $t('shopSetup.optional') }}</em></span>
            <input v-model="form.address" type="text" maxlength="255" :placeholder="$t('shopSetup.addressPlaceholder')" />
          </label>

          <div class="setup-field">
            <span>{{ $t('shopSetup.pin') }} <em>{{ $t('shopSetup.optional') }}</em></span>
            <button type="button" class="setup-locate" :disabled="locating" @click="useMyLocation">
              <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
              {{ locating ? $t('detectingLocation') : $t('shopSetup.atShop') }}
            </button>
            <small v-if="errors.location" class="setup-error" role="alert">{{ errors.location }}</small>
            <iframe v-if="hasPin" class="setup-map" :src="mapSrc" :title="$t('shopLocation2')" loading="lazy"></iframe>
            <details class="setup-more">
              <summary>{{ $t('shopSetup.haveLink') }}</summary>
              <input v-model="form.map_url" type="url" :aria-label="$t('googleMapUrl')" :placeholder="$t('pasteGoogleMapsLink')" @input="onMapLink" />
            </details>
          </div>
        </template>

        <template v-else>
          <input ref="photoInput" type="file" accept="image/*" hidden @change="onPhoto" />
          <button type="button" class="setup-photo" :class="{ filled: photoPreview }" @click="photoInput.click()">
            <img v-if="photoPreview" :src="photoPreview" :alt="$t('shopSetup.photoAlt')" />
            <span>
              <i class="fa-solid fa-camera" aria-hidden="true"></i>
              {{ photoPreview ? $t('shopSetup.changePhoto') : $t('shopSetup.addPhoto') }}
            </span>
          </button>
          <p v-if="errors.photo" class="setup-error" role="alert">{{ errors.photo }}</p>
          <p class="setup-tip">{{ $t('shopSetup.photoTip') }}</p>
        </template>

        <p v-if="errors.save" class="setup-error" role="alert">{{ errors.save }}</p>
      </div>

      <footer class="setup-foot">
        <button v-if="step > 1 && !isEdit" type="button" class="setup-btn" @click="step -= 1">{{ $t('back') }}</button>
        <button v-else type="button" class="setup-btn" @click="emit('close')">{{ $t('cancel') }}</button>
        <button type="submit" class="setup-btn setup-btn--main" :disabled="saving">
          <template v-if="saving">{{ $t('saving') }}</template>
          <template v-else-if="isEdit">{{ $t('saveChanges') }}</template>
          <template v-else-if="step < 3">{{ $t('shopSetup.next') }}</template>
          <template v-else>{{ photoPreview ? $t('shopSetup.create') : $t('shopSetup.createNoPhoto') }}</template>
        </button>
      </footer>
    </form>
  </div>
</template>
