<script setup>
// Several photos at once: choose, drop (from a folder or another web page) or paste.
// Each item is { url, path } for a saved photo or { url, file } for a new one; the first is the main photo.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { shrinkImage } from '@/utils/shrinkImage'

const MAX = 8
const photos = defineModel({ type: Array, default: () => [] })
const { t } = useI18n()

const input = ref(null)
const dragging = ref(false)
const busy = ref(false)
const error = ref('')
const isFull = computed(() => photos.value.length >= MAX)

const add = async (files) => {
  error.value = ''
  busy.value = true
  let bad = 0
  for (const file of files) {
    if (photos.value.length >= MAX) {
      error.value = t('shopSetup.photoMax', { max: MAX })
      break
    }
    try {
      const small = await shrinkImage(file)
      photos.value = [...photos.value, { url: URL.createObjectURL(small), file: small }]
    } catch {
      bad += 1
    }
  }
  if (bad) error.value = t('shopSetup.photoFailed')
  busy.value = false
}

// A picture dragged from a web page may arrive as a link instead of a file.
const addFromLink = async (data) => {
  const html = new DOMParser().parseFromString(data.html, 'text/html')
  const link = html.querySelector('img')?.src || data.link
  if (!link) return
  busy.value = true
  try {
    const blob = await (await fetch(link)).blob()
    await add([new File([blob], 'photo', { type: blob.type })])
  } catch {
    error.value = t('shopSetup.photoLinkFailed')
  } finally {
    busy.value = false
  }
}

const take = (transfer) => {
  const files = [...(transfer?.files || [])].filter((file) => file.type.startsWith('image/'))
  if (files.length) return add(files)
  if (transfer?.files?.length) {
    error.value = t('shopSetup.photoFailed')
    return
  }
  // Read now: the browser empties this as soon as the event ends.
  return addFromLink({ html: transfer?.getData('text/html') || '', link: (transfer?.getData('text/uri-list') || '').split('\n')[0] })
}

const onChoose = (event) => {
  const files = [...event.target.files]
  event.target.value = ''
  add(files)
}

// Listen on the whole window: a photo dropped beside the box must not make the
// browser leave the page and lose the form.
const onOver = (event) => {
  event.preventDefault()
  dragging.value = true
}
const onLeave = (event) => {
  if (!event.relatedTarget) dragging.value = false
}
const onDrop = (event) => {
  event.preventDefault()
  dragging.value = false
  take(event.dataTransfer)
}
const onPaste = (event) => {
  if (event.clipboardData?.files?.length) take(event.clipboardData)
}

const remove = (index) => {
  const [gone] = photos.value.slice(index, index + 1)
  if (gone.file) URL.revokeObjectURL(gone.url)
  photos.value = photos.value.filter((_, i) => i !== index)
  error.value = ''
}
const makeMain = (index) => {
  photos.value = [photos.value[index], ...photos.value.filter((_, i) => i !== index)]
}

const listeners = { dragover: onOver, dragleave: onLeave, drop: onDrop, paste: onPaste }
onMounted(() => Object.entries(listeners).forEach(([name, fn]) => window.addEventListener(name, fn)))
onBeforeUnmount(() => Object.entries(listeners).forEach(([name, fn]) => window.removeEventListener(name, fn)))
</script>

<template>
  <div class="picker" :class="{ dragging }">
    <input ref="input" type="file" accept="image/*" multiple hidden @change="onChoose" />
    <button v-if="!isFull" type="button" class="picker-drop" :class="{ small: photos.length }" :disabled="busy" @click="input.click()">
      <i class="fa-solid fa-images" aria-hidden="true"></i>
      <strong>{{ busy ? $t('loading') : dragging ? $t('shopSetup.photoDropNow') : $t('shopSetup.photoDrop') }}</strong>
      <span>{{ $t('shopSetup.photoChoose') }}</span>
    </button>
    <p v-if="error" class="setup-error" role="alert">{{ error }}</p>

    <ul v-if="photos.length" class="picker-list">
      <li v-for="(photo, index) in photos" :key="photo.url">
        <img :src="photo.url" :alt="`${$t('shopSetup.photoAlt')} ${index + 1}`" />
        <span v-if="index === 0" class="picker-main">{{ $t('shopSetup.photoMain') }}</span>
        <button v-else type="button" class="picker-main" @click="makeMain(index)">{{ $t('shopSetup.photoMakeMain') }}</button>
        <button type="button" class="picker-remove" :aria-label="`${$t('shopSetup.photoRemove')} ${index + 1}`" @click="remove(index)">
          <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
      </li>
    </ul>
  </div>
</template>
