<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { shopApi } from '@/services/api'
import { useToast } from '@/composables/useToast'
import { shrinkImage } from '@/utils/shrinkImage'
import ShopSetup from '@/components/shop/ShopSetup.vue'
import '@/css/ShopSetup.css'

const emit = defineEmits(['changed', 'navigate'])
const { t } = useI18n()
const toast = useToast()

const shop = ref(null)
const loading = ref(true)
const failed = ref(false)
const setupStep = ref(0)
const savingPhoto = ref(false)
const photoBroken = ref(false)
const photoInput = ref(null)

const photo = computed(() => (photoBroken.value ? '' : shop.value?.img_url_full || ''))
const place = computed(() => shop.value?.city?.name || shop.value?.location || '')
const fullAddress = computed(() => {
  const address = shop.value?.address || ''
  return !place.value || address.includes(place.value) ? address : [address, place.value].filter(Boolean).join(', ')
})
const hasPin = computed(() => Boolean(shop.value?.latitude && shop.value?.longitude))
const isLive = computed(() => String(shop.value?.status || '').toLowerCase() === 'active')
const mapSrc = computed(() => {
  const lat = Number(shop.value?.latitude)
  const lng = Number(shop.value?.longitude)
  return `https://www.openstreetmap.org/export/embed.html?bbox=${lng - 0.01},${lat - 0.006},${lng + 0.01},${lat + 0.006}&layer=mapnik&marker=${lat},${lng}`
})

const items = computed(() => [
  { key: 'photo', icon: 'fa-camera', done: Boolean(photo.value), value: '', run: () => photoInput.value?.click() },
  { key: 'phone', icon: 'fa-phone', done: Boolean(shop.value?.phone), value: shop.value?.phone, run: () => { setupStep.value = 1 } },
  { key: 'place', icon: 'fa-location-dot', done: hasPin.value, value: fullAddress.value, run: () => { setupStep.value = 2 } },
  { key: 'qr', icon: 'fa-qrcode', done: Boolean(shop.value?.qr_img_url_full), value: '', run: () => emit('navigate', 'payment-qr') }
])
const missing = computed(() => items.value.filter((item) => !item.done).length)

const load = async () => {
  failed.value = false
  try {
    const { data } = await shopApi.getMyShop()
    shop.value = data?.id ? data : null
    photoBroken.value = false
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}

const onPhoto = async (event) => {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file || !shop.value?.id) return
  savingPhoto.value = true
  try {
    const payload = new FormData()
    payload.append('img_url', await shrinkImage(file))
    // Without these the server looks the pin up again from the address.
    if (hasPin.value) {
      payload.append('latitude', shop.value.latitude)
      payload.append('longitude', shop.value.longitude)
    }
    await shopApi.update(shop.value.id, payload)
    await load()
    toast.success(t('shopSetup.photoSaved'))
    emit('changed')
  } catch (error) {
    toast.error(error?.response?.data?.message || t('shopSetup.photoFailed'))
  } finally {
    savingPhoto.value = false
  }
}

const onSaved = async () => {
  const created = !shop.value
  setupStep.value = 0
  await load()
  toast.success(created ? t('shopCreatedSuccess') : t('shopUpdatedSuccess'))
  emit('changed')
}

onMounted(load)
</script>

<template>
  <div class="mine">
    <p v-if="loading" class="mine-note">{{ $t('loading') }}</p>

    <div v-else-if="failed" class="mine-note">
      <p>{{ $t('loadShopFailed') }}</p>
      <button type="button" class="setup-btn setup-btn--main" @click="load">{{ $t('retry') }}</button>
    </div>

    <div v-else-if="!shop" class="mine-start">
      <i class="fa-solid fa-store" aria-hidden="true"></i>
      <h2>{{ $t('shopSetup.startTitle') }}</h2>
      <p>{{ $t('shopSetup.startText') }}</p>
      <button type="button" class="setup-btn setup-btn--main" @click="setupStep = 1">{{ $t('shopSetup.createTitle') }}</button>
    </div>

    <template v-else>
      <input ref="photoInput" type="file" accept="image/*" hidden @change="onPhoto" />

      <section class="mine-card">
        <div class="mine-photo" :class="{ empty: !photo }">
          <img v-if="photo" :src="photo" :alt="shop.name" @error="photoBroken = true" />
          <button type="button" :disabled="savingPhoto" @click="photoInput.click()">
            <i class="fa-solid fa-camera" aria-hidden="true"></i>
            {{ savingPhoto ? $t('saving') : photo ? $t('shopSetup.changePhoto') : $t('shopSetup.addPhoto') }}
          </button>
        </div>
        <div class="mine-info">
          <span class="mine-status" :class="{ live: isLive }">
            {{ isLive ? $t('shopSetup.live') : $t('shopSetup.waiting') }}
          </span>
          <h2>{{ shop.name }}</h2>
          <p v-if="shop.phone" class="mine-phone"><i class="fa-solid fa-phone" aria-hidden="true"></i> {{ shop.phone }}</p>
          <p v-if="fullAddress"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> {{ fullAddress }}</p>
          <p v-if="shop.description" class="mine-about">{{ shop.description }}</p>
          <div class="mine-actions">
            <button type="button" class="setup-btn setup-btn--main" @click="setupStep = 1">
              <i class="fa-solid fa-pen" aria-hidden="true"></i> {{ $t('editShopDetails') }}
            </button>
            <router-link class="setup-btn" :to="`/shop/${shop.id}/vehicles`">
              <i class="fa-solid fa-eye" aria-hidden="true"></i> {{ $t('shopSetup.seeAsCustomer') }}
            </router-link>
          </div>
        </div>
      </section>

      <section class="mine-list">
        <h3>{{ missing ? $t('shopSetup.missingTitle', { count: missing }) : $t('shopSetup.completeTitle') }}</h3>
        <ul>
          <li v-for="item in items" :key="item.key" :class="{ done: item.done }">
            <i class="fa-solid" :class="item.icon" aria-hidden="true"></i>
            <div>
              <strong>{{ $t(`shopSetup.items.${item.key}.title`) }}</strong>
              <span>{{ item.done ? item.value || $t('shopSetup.ready') : $t(`shopSetup.items.${item.key}.why`) }}</span>
            </div>
            <button type="button" class="setup-btn" :class="{ 'setup-btn--main': !item.done }" @click="item.run">
              {{ item.done ? $t('shopSetup.change') : $t('shopSetup.add') }}
            </button>
          </li>
        </ul>
      </section>

      <iframe v-if="hasPin" class="mine-map" :src="mapSrc" :title="$t('shopLocation2')" loading="lazy"></iframe>
    </template>

    <ShopSetup v-if="setupStep" :shop="shop" :start-step="setupStep" @close="setupStep = 0" @saved="onSaved" />
  </div>
</template>
