<script setup>
import { term } from '@/utils/localize'
import { API_ORIGIN } from '@/services/apiBase'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAdminStore, isRevenueBooking } from '../../stores/adminStore.js'
import { useToast } from '../../composables/useToast.js'
import ConfirmModal from '../../components/ConfirmModal.vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const admin = useAdminStore()
const route = useRoute()
const router = useRouter()
const toast = useToast()

// ?tab=active|inactive preselects a tab (used by the dashboard's "Needs your attention" links).
const SHOP_TABS = ['all', 'active', 'inactive']
const tabFromQuery = (value) => (SHOP_TABS.includes(String(value || '')) ? String(value) : null)
const activeTab = ref(tabFromQuery(route.query.tab) || 'all')
const sortKey = ref('newest')
const page = ref(1)
const perPage = 6

const showCreate = ref(false)
const createForm = ref({ name: '', address: '', location: '', phone: '', description: '', img_url: '' })
const createImageFile = ref(null)
const createImagePreview = ref('')

const showEdit = ref(false)
const editForm = ref({ id: null, name: '', address: '', location: '', phone: '', description: '', img_url: '' })
const editImageFile = ref(null)
const editImagePreview = ref('')

const showDeleteConfirm = ref(false)
const deleteTarget = ref(null)
const isCreating = ref(false)
const isUpdating = ref(false)
const deletingShopId = ref(null)
const statusChangingShopId = ref(null)

const normalizedQuery = computed(() => String(route.query.q || '').trim().toLowerCase())
const focusShopId = computed(() => Number(route.query.focusShop || 0))

const deleteShopMessage = computed(() => {
  const name = String(deleteTarget.value?.name || '').trim()
  if (name) return `Are you sure you want to delete "${name}"?`
  return 'Are you sure you want to delete this shop?'
})

// Quote-escape a CSV cell (wrap in quotes, double any embedded quotes).
const safeCSV = (value) => `"${String(value ?? '').replace(/"/g, '""')}"`

const statusLabel = (status) => {
  const raw = String(status || '').trim()
  const upper = raw.toUpperCase()
  if (upper === 'VERIFIED' || upper === 'ACTIVE') return 'ACTIVE'
  if (upper === 'INACTIVE') return 'PENDING'
  if (upper === 'PENDING') return 'PENDING'
  if (upper === 'SUSPENDED') return 'SUSPENDED'
  if (upper === 'BLOCKED') return 'SUSPENDED'
  if (raw.toLowerCase() === 'active') return 'ACTIVE'
  if (raw.toLowerCase() === 'inactive') return 'PENDING'
  return upper || '—'
}

const matchesTab = (shop) => {
  const label = statusLabel(shop.status)
  if (activeTab.value === 'all') return true
  if (activeTab.value === 'active') return label === 'ACTIVE'
  if (activeTab.value === 'inactive') return label !== 'ACTIVE'
  return true
}

const ownerName = (shop) => shop?.owner?.name || shop?.owner_name || shop?.owner || '—'
const shopLocation = (shop) => shop?.location || shop?.address || shop?.city?.name || shop?.city || '—'
const shopProvince = (shop) => shop?.city?.name || shop?.location || shop?.address || '—'

const matchesQuery = (shop) => {
  const q = normalizedQuery.value
  if (!q) return true
  const hay = `${shop.name || ''} ${ownerName(shop)} ${shopLocation(shop)} ${shop.id || ''}`.toLowerCase()
  return hay.includes(q)
}

const sortedShops = computed(() => {
  const items = admin.state.shops.filter((s) => matchesTab(s) && matchesQuery(s))
  if (sortKey.value === 'newest') {
    return [...items].sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0))
  }
  if (sortKey.value === 'oldest') {
    return [...items].sort((a, b) => new Date(a.created_at || 0) - new Date(b.created_at || 0))
  }
  if (sortKey.value === 'name_asc') {
    return [...items].sort((a, b) => (a.name || '').localeCompare(b.name || ''))
  }
  if (sortKey.value === 'name_desc') {
    return [...items].sort((a, b) => (b.name || '').localeCompare(a.name || ''))
  }
  return items
})

// Download functionality
const downloadShops = () => {
  const shops = sortedShops.value
  if (!shops.length) {
    toast.error(t('msgNoShopsToDownload'))
    return
  }
  // Create CSV content
  const headers = ['ID', 'Name', 'Owner', 'Province/City', 'Address', 'Phone', 'Status', 'Created At']
  const rows = shops.map(s => [
    s.id,
    s.name,
    ownerName(s),
    shopProvince(s),
    s.address || '',
    s.phone || '',
    s.status || '',
    s.created_at || ''
  ])
  const csvContent = [headers, ...rows].map(row => row.map(safeCSV).join(',')).join('\n')
  // BOM so Excel opens UTF-8 (Khmer) text correctly.
  const blob = new Blob(['\ufeff' + csvContent], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `shops_export_${new Date().toISOString().split('T')[0]}.csv`
  link.click()
  URL.revokeObjectURL(url)
  toast.success(`Exported ${shops.length} shops`)
}


const totalPages = computed(() => Math.max(1, Math.ceil(sortedShops.value.length / perPage)))

watch(totalPages, (next) => {
  if (page.value > next) page.value = next
})

const pagedShops = computed(() => {
  const start = (page.value - 1) * perPage
  return sortedShops.value.slice(start, start + perPage)
})

const bookingCountByShop = computed(() => {
  const map = new Map()
  admin.state.bookings.forEach((b) => {
    const key = String(b.shop_id || '')
    map.set(key, (map.get(key) || 0) + 1)
  })
  return map
})

const fleetCountByShop = computed(() => {
  const map = new Map()
  admin.state.vehicles.forEach((v) => {
    const key = String(v.shop_id || v.shop?.id || '')
    if (!key) return
    map.set(key, (map.get(key) || 0) + 1)
  })
  return map
})

// Same rule as the rest of the admin panel (shared helper in adminStore).
const revenueByShop = computed(() => {
  const map = new Map()
  admin.state.bookings.forEach((booking) => {
    if (!isRevenueBooking(booking)) return
    const amount = admin.toAmount(booking)
    const key = String(booking.shop_id ?? booking.shop?.id ?? '')
    if (!key) return
    map.set(key, (map.get(key) || 0) + amount)
  })
  return map
})

const statusBadgeClass = (status) => {
  const label = statusLabel(status)
  if (label === 'ACTIVE') return 'badge badge-green'
  if (label === 'PENDING') return 'badge badge-yellow'
  if (label === 'SUSPENDED') return 'badge badge-red'
  return 'badge'
}

const currencyFormatter = new Intl.NumberFormat('en-US', {
  style: 'currency',
  currency: 'USD'
})

const formatCurrency = (value) => currencyFormatter.format(Number(value) || 0)

const resolveShopImageUrl = (value) => {
  const image = value ? String(value).trim() : ''
  if (!image) return ''
  if (/^(https?:\/\/|data:|blob:)/i.test(image)) return image
  const normalized = image.replace(/\\/g, '/').replace(/^\/+/, '')
  if (normalized.startsWith('storage/')) return `/${normalized}`
  return `${API_ORIGIN}/storage/${normalized.replace(/^storage\//, '')}`
}

const shopImage = (shop) => {
  const value = shop?.img_url_full || shop?.img_url || shop?.image_url || shop?.image || shop?.photo
  return resolveShopImageUrl(value)
}

const onCreateImageChange = (event) => {
  const file = event.target.files?.[0]
  if (!file) return
  if (!file.type?.startsWith('image/')) {
    toast.error(t('msgPleaseSelectAValidImageFile'))
    return
  }
  createImageFile.value = file
  const reader = new FileReader()
  reader.onload = (e) => {
    createImagePreview.value = String(e.target?.result || '')
    createForm.value.img_url = createImagePreview.value
  }
  reader.readAsDataURL(file)
}

const onEditImageChange = (event) => {
  const file = event.target.files?.[0]
  if (!file) return
  if (!file.type?.startsWith('image/')) {
    toast.error(t('msgPleaseSelectAValidImageFile'))
    return
  }
  editImageFile.value = file
  const reader = new FileReader()
  reader.onload = (e) => {
    editImagePreview.value = String(e.target?.result || '')
    editForm.value.img_url = editImagePreview.value
  }
  reader.readAsDataURL(file)
}

const openCreate = () => {
  showCreate.value = true
}

const closeCreate = () => {
  showCreate.value = false
  createForm.value = { name: '', address: '', location: '', phone: '', description: '', img_url: '' }
  createImageFile.value = null
  createImagePreview.value = ''
  if (route.query.create) {
    const nextQuery = { ...route.query }
    delete nextQuery.create
    router.replace({ query: nextQuery })
  }
}

const submitCreate = async () => {
  if (isCreating.value) return
  const name = String(createForm.value.name || '').trim()
  const address = String(createForm.value.address || '').trim()
  if (!name || !address) {
    toast.error(t('msgPleaseFillRequiredFieldsShopNameAndAddress'))
    return
  }

  try {
    isCreating.value = true
    let payload = {
      name,
      address,
      location: createForm.value.location || null,
      phone: createForm.value.phone || null,
      description: createForm.value.description || null,
      img_url: createForm.value.img_url || null,
      status: 'inactive',
    }


    if (createImageFile.value) {
      const formData = new FormData()
      formData.append('name', name)
      formData.append('address', address)
      if (createForm.value.location) formData.append('location', createForm.value.location)
      if (createForm.value.phone) formData.append('phone', createForm.value.phone)
      if (createForm.value.description) formData.append('description', createForm.value.description)
      formData.append('status', 'inactive')
      formData.append('img_url', createImageFile.value)
      payload = formData
    }

    await admin.createShop(payload)
    toast.success(t('msgShopCreatedSuccessfully'))
    closeCreate()
    activeTab.value = 'all'
    page.value = 1
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToCreateShop'))
  } finally {
    isCreating.value = false
  }
}

const openEdit = (shop) => {
  const id = shop?.id
  editForm.value = {
    id,
    name: shop?.name || '',
    address: shop?.address || '',
    location: shop?.location || '',
    phone: shop?.phone || '',
    description: shop?.description || '',
    img_url: shop?.img_url || '',
  }
  editImageFile.value = null
  editImagePreview.value = ''
  showEdit.value = true
}

const closeEdit = () => {
  showEdit.value = false
  editForm.value = { id: null, name: '', address: '', location: '', phone: '', description: '', img_url: '' }
  editImageFile.value = null
  editImagePreview.value = ''
}

const submitEdit = async () => {
  if (isUpdating.value) return
  const id = editForm.value.id
  if (!id) return
  const name = String(editForm.value.name || '').trim()
  const address = String(editForm.value.address || '').trim()
  if (!name || !address) {
    toast.error(t('msgPleaseFillRequiredFieldsShopNameAndAddress'))
    return
  }

  try {
    isUpdating.value = true
    let payload = {
      name,
      address,
      location: editForm.value.location || null,
      phone: editForm.value.phone || null,
      description: editForm.value.description || null,
      img_url: editForm.value.img_url || null,
    }

    if (editImageFile.value) {
      const formData = new FormData()
      formData.append('name', name)
      formData.append('address', address)
      if (editForm.value.location) formData.append('location', editForm.value.location)
      if (editForm.value.phone) formData.append('phone', editForm.value.phone)
      if (editForm.value.description) formData.append('description', editForm.value.description)
      formData.append('img_url', editImageFile.value)
      payload = formData
    }

    await admin.updateShop(id, payload)
    toast.success(t('msgShopUpdatedSuccessfully'))
    closeEdit()
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToUpdateShop'))
  } finally {
    isUpdating.value = false
  }
}

const requestDelete = (shop) => {
  deleteTarget.value = shop
  showDeleteConfirm.value = true
}

const confirmDelete = async () => {
  const shop = deleteTarget.value
  if (!shop?.id) return
  if (deletingShopId.value) return
  try {
    deletingShopId.value = shop.id
    await admin.deleteShop(shop.id)
    toast.success(t('msgShopDeleted'))
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToDeleteShop'))
  } finally {
    deletingShopId.value = null
    showDeleteConfirm.value = false
    deleteTarget.value = null
  }
}

const approve = async (shop) => {
  if (!shop?.id || statusChangingShopId.value) return
  try {
    statusChangingShopId.value = shop.id
    await admin.setShopStatus(shop.id, 'active')
    toast.success(t('msgShopApproved'))
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToApproveShop'))
  } finally {
    statusChangingShopId.value = null
  }
}

const disable = async (shop) => {
  if (!shop?.id || statusChangingShopId.value) return
  try {
    statusChangingShopId.value = shop.id
    await admin.setShopStatus(shop.id, 'inactive')
    toast.info(t('msgShopDisabled'))
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToDisableShop'))
  } finally {
    statusChangingShopId.value = null
  }
}

watch(
  () => route.query.tab,
  (value) => {
    const tab = tabFromQuery(value)
    if (tab) activeTab.value = tab
  }
)

watch(
  () => route.query.create,
  (value) => {
    showCreate.value = Boolean(value)
  },
  { immediate: true }
)

watch(
  [() => focusShopId.value, () => (admin.state.shops || []).length],
  ([focus]) => {
    if (!focus) return
    const shop = (admin.state.shops || []).find((item) => Number(item.id) === focus)
    if (!shop) return
    openEdit(shop)
    const nextQuery = { ...route.query }
    delete nextQuery.focusShop
    router.replace({ query: nextQuery })
  }
)

const retryLoad = () => admin.load({ force: true }).catch(() => {})

onMounted(() => {
  // Use cached data first, then force-refresh if empty so Admin page always tries to recover.
  admin.load()
    .then(() => {
      if ((admin.state.shops || []).length === 0) {
        return admin.load({ force: true })
      }
      return null
    })
    .catch(() => {})
})
</script>


<template>
  <section class="admin-page">
    <header class="page-head">
      <div class="head-actions">
        <button type="button" class="btn btn-primary" @click="openCreate">
          <i class="fa-solid fa-plus" aria-hidden="true"></i>
          <span>{{ $t('adminPanel.shops.createShop') }}</span>
        </button>
      </div>
    </header>

    <div v-if="admin.loadError" class="admin-state-banner" role="alert">
      <span>{{ $t('adminPanel.common.loadFailed', { error: admin.loadError }) }}</span>
      <button type="button" class="btn btn-ghost" :disabled="admin.isLoading" @click="retryLoad">{{ $t('adminPanel.common.retry') }}</button>
    </div>

    <section class="card">
      <div class="card-toolbar">
        <div class="tabs">
          <button type="button" class="tab" :class="{ active: activeTab === 'all' }" @click="activeTab = 'all'">{{ $t('allShops') }}</button>
          <button type="button" class="tab" :class="{ active: activeTab === 'active' }" @click="activeTab = 'active'">{{ $t('active') }}</button>
          <button type="button" class="tab" :class="{ active: activeTab === 'inactive' }" @click="activeTab = 'inactive'">{{ $t('inactive') }}</button>
        </div>

    <div class="toolbar-right">
      <button type="button" class="icon-btn" :title="$t('exportCsv')" :aria-label="$t('exportCsv')" @click="downloadShops">
        <i class="fa-solid fa-download" aria-hidden="true"></i>
      </button>
    </div>
      </div>


      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>{{ $t('shopName2') }}</th>
              <th>{{ $t('owner2') }}</th>
              <th>{{ $t('provinceCity') }}</th>
              <th class="num">{{ $t('fleetCount') }}</th>
              <th class="num">{{ $t('totalBookings2') }}</th>
              <th class="num">{{ $t('revenue') }}</th>
              <th>{{ $t('status2') }}</th>
              <th class="actions">{{ $t('actions2') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="shop in pagedShops" :key="shop.id">
              <td :data-label="$t('shopName2')" class="shop-cell">
                <span class="shop-icon square" aria-hidden="true">
                  <img v-if="shopImage(shop)" class="shop-photo" @error="$event.target.style.visibility = 'hidden'" :src="shopImage(shop)" :alt="shop.name" />
                  <i v-else class="fa-solid fa-shop"></i>
                </span>
                <div class="shop-meta">
                  <div class="shop-name">{{ shop.name }}</div>
                  <div class="shop-id">ID: {{ shop.id }}</div>
                </div>
              </td>
              <td :data-label="$t('owner2')">{{ ownerName(shop) }}</td>
              <td :data-label="$t('provinceCity')" class="province-cell">
                <i class="fa-solid fa-location-dot province-icon"></i>
                {{ shopProvince(shop) }}
              </td>
              <td :data-label="$t('fleetCount')" class="num">
                <strong>{{ fleetCountByShop.get(String(shop.id)) || 0 }}</strong> <span class="muted">{{ $t('vehicles2') }}</span>
              </td>
              <td :data-label="$t('totalBookings2')" class="num">
                {{ admin.formatted.fmtNumber(bookingCountByShop.get(String(shop.id)) || 0) }}
              </td>
              <td :data-label="$t('revenue')" class="num revenue-cell">
                <strong>{{ formatCurrency(revenueByShop.get(String(shop.id))) }}</strong>
              </td>
              <td :data-label="$t('status2')"><span :class="statusBadgeClass(shop.status)">{{ term(statusLabel(shop.status)) }}</span></td>
              <td :data-label="$t('actions2')" class="actions">
                <button type="button" class="icon-action" :title="$t('edit')" :aria-label="$t('edit')" :disabled="isUpdating || isCreating || deletingShopId === shop.id || statusChangingShopId === shop.id" @click="openEdit(shop)"><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i></button>
                <button type="button" class="icon-action" :title="$t('delete')" :aria-label="$t('delete')" :disabled="deletingShopId === shop.id || isUpdating || isCreating" @click="requestDelete(shop)"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                <button v-if="statusLabel(shop.status) === 'ACTIVE'" type="button" class="icon-action" :title="$t('adminPanel.shops.disable')" :aria-label="$t('adminPanel.shops.disable')" :disabled="statusChangingShopId === shop.id || isUpdating || isCreating" @click="disable(shop)"><i class="fa-regular fa-circle-xmark" aria-hidden="true"></i></button>
                <button v-if="statusLabel(shop.status) === 'PENDING'" type="button" class="btn btn-soft" :disabled="statusChangingShopId === shop.id || isUpdating || isCreating" @click="approve(shop)">{{ $t('approve') }}</button>
              </td>
            </tr>
            <tr v-if="!pagedShops.length && admin.isLoading">
              <td colspan="8" class="admin-state-loading">{{ $t('adminPanel.common.loading') }}</td>
            </tr>
            <tr v-else-if="!pagedShops.length">
              <td colspan="8" class="table-empty">
                {{ normalizedQuery ? `No shops matched "${route.query.q}". Try clearing search.` : 'No shops found.' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="table-footer">
        <div class="muted">
          {{ $t('showingRange', { from: sortedShops.length ? (page - 1) * perPage + 1 : 0, to: Math.min(page * perPage, sortedShops.length), total: sortedShops.length }) }}
        </div>
        <div class="pager">
          <button type="button" class="pager-btn" :aria-label="$t('adminPanel.common.prevPage')" :disabled="page === 1" @click="page -= 1">‹</button>
          <button type="button" class="pager-btn is-active">{{ page }}</button>
          <button type="button" class="pager-btn" :aria-label="$t('adminPanel.common.nextPage')" :disabled="page === totalPages" @click="page += 1">›</button>
        </div>
      </div>
    </section>

    <div v-if="showCreate" class="modal-backdrop" role="dialog" aria-modal="true">
      <div class="modal create-shop-modal">
        <div class="modal-head">
          <div>
            <div class="modal-title">{{ $t('createNewShop') }}</div>
            <div class="modal-sub">{{ $t('addANewRentalShopPendingApprovalByDefault') }}</div>
          </div>
          <button type="button" class="icon-action" :title="$t('adminPanel.common.close')" :aria-label="$t('adminPanel.common.close')" @click="closeCreate"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>


        <div class="modal-body create-shop-layout">
          <div class="create-shop-preview">
            <div class="create-shop-preview__image">
              <img
                v-if="createImagePreview"
                :src="createImagePreview"
                :alt="$t('uiShopPreview')"
              />
              <div v-else class="create-shop-preview__placeholder">
                <i class="fa-solid fa-shop"></i>
              </div>
            </div>
            <div class="create-shop-preview__info">
              <p class="create-shop-preview__title">
                {{ createForm.name || $t('uiUntitledShop') }}
              </p>
              <p class="create-shop-preview__subtitle">
                {{ createForm.address || $t('uiAddALocationAndContactDetails') }}
              </p>
              <p class="create-shop-preview__location">
                {{ createForm.location || $t('uiCityCountry') }}
              </p>
            </div>
            <div class="create-shop-preview__meta">
              <span class="muted">{{ $t('status') }}</span>
              <strong>{{ $t('pending') }}</strong>
            </div>
          </div>

          <div class="create-shop-form">
            <label class="upload-drop">
              <input type="file" accept="image/*" @change="onCreateImageChange" />
              <div class="upload-drop__content">
                <i class="fa-solid fa-cloud-arrow-up"></i>
                <strong>{{ $t('uploadShopCover') }}</strong>
                <span>{{ $t('dropAnImageOrClickToBrowseFiles') }}</span>
              </div>
            </label>
            <div class="field-grid two-column">
              <label class="field">
                <span class="field-label">{{ $t('shopName3') }}</span>
                <input
                  v-model="createForm.name"
                  type="text"
                  :placeholder="$t('adminPanel.shops.namePlaceholder')"
                />
              </label>
              <label class="field">
                <span class="field-label">{{ $t('address') }}</span>
                <input v-model="createForm.address" type="text" :placeholder="$t('uiStreetCityCountry')" />
              </label>
            </div>
            <div class="field-grid two-column">
              <label class="field">
                <span class="field-label">{{ $t('shopLocation') }}</span>
                <input v-model="createForm.location" type="text" :placeholder="$t('uiCityCountry')" />
              </label>
              <label class="field">
                <span class="field-label">{{ $t('shopPhone') }}</span>
                <input v-model="createForm.phone" type="text" placeholder="+855..." />
              </label>
            </div>
            <label class="field">
              <span class="field-label">{{ $t('shopDescription') }}</span>
              <textarea
                v-model="createForm.description"
                rows="4"
                :placeholder="$t('uiDescribeTheShopServicesOrFleet')"
              ></textarea>
            </label>
          </div>
        </div>

        <div class="modal-actions">
          <button type="button" class="btn btn-ghost" :disabled="isCreating" @click="closeCreate">{{ $t('cancel') }}</button>
          <button type="button" class="btn btn-primary" :disabled="isCreating" @click="submitCreate">
            {{ isCreating ? $t('uiCreating') : $t('createShop2') }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="showEdit" class="modal-backdrop" role="dialog" aria-modal="true">
      <div class="modal">
        <div class="modal-head">
          <div>
            <div class="modal-title">{{ $t('editShop') }}</div>
            <div class="modal-sub">{{ $t('updateShopInformationAndImage') }}</div>
          </div>
          <button type="button" class="icon-action" :title="$t('adminPanel.common.close')" :aria-label="$t('adminPanel.common.close')" @click="closeEdit"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>

        <div class="modal-body form-grid">
          <label class="field">
            <span class="field-label">{{ $t('shopName3') }}</span>
            <input v-model="editForm.name" type="text" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('address') }}</span>
            <input v-model="editForm.address" type="text" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('shopLocation') }}</span>
            <input v-model="editForm.location" type="text" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('shopPhone') }}</span>
            <input v-model="editForm.phone" type="text" />
          </label>
          <label class="field span-2">
            <span class="field-label">{{ $t('shopDescription') }}</span>
            <textarea v-model="editForm.description" rows="3"></textarea>
          </label>
          <label class="field span-2">
            <span class="field-label">{{ $t('shopImage') }}</span>
            <input type="file" accept="image/*" @change="onEditImageChange" />
            <div v-if="editImagePreview || editForm.img_url" class="image-preview">
              <img :src="editImagePreview || resolveShopImageUrl(editForm.img_url)" :alt="$t('uiShopPreview')" />
            </div>
          </label>
        </div>

        <div class="modal-actions">
          <button type="button" class="btn btn-ghost" :disabled="isUpdating" @click="closeEdit">{{ $t('cancel') }}</button>
          <button type="button" class="btn btn-primary" :disabled="isUpdating" @click="submitEdit">
            {{ isUpdating ? $t('saving') : $t('saveChanges') }}
          </button>
        </div>
      </div>
    </div>

    <ConfirmModal
      v-model="showDeleteConfirm"
      :title="$t('uiDeleteShop')"
      :message="deleteShopMessage"
      :helper-text="$t('adminPanel.shops.deleteWarning')"
      cancel-text="Cancel"
      confirm-text="Yes"
      variant="danger"
      @confirm="confirmDelete"
    />
  </section>
</template>

<style>
  .create-shop-layout {
    display: grid;
    grid-template-columns: minmax(240px, 320px) 1fr;
    gap: 24px;
    align-items: start;
  }

  .create-shop-preview {
    background: #f7f7f9;
    border-radius: 6px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 16px;
    border: 1px solid #d9dbe0;
    text-align: center;
  }

  .create-shop-preview__image {
    width: 100%;
    padding-top: 56%;
    position: relative;
    border-radius: 4px;
    overflow: hidden;
    background: #fff;
    border: 1px solid #d9dbe0;
  }

  .create-shop-preview__image img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .create-shop-preview__placeholder {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #858a96;
    font-size: 32px;
  }

  .create-shop-preview__info {
    text-align: left;
  }

  .create-shop-preview__title {
    margin: 0;
    font-weight: 700;
    font-size: 1.0625rem;
    color: #14161b;
  }

  .create-shop-preview__subtitle,
  .create-shop-preview__location {
    margin: 4px 0 0;
    color: #4c505b;
    font-size: 1rem;
  }

  .create-shop-preview__meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 16px;
    border-radius: 4px;
    background: #fff;
    border: 1px solid #d9dbe0;
    color: #4c505b;
    font-size: 0.9375rem;
  }

  .create-shop-form {
    display: flex;
    flex-direction: column;
    gap: 14px;
    background: #ffffff;
    padding: 22px;
    border-radius: 6px;
    border: 1px solid #d9dbe0;
  }

  .create-shop-modal {
    width: min(100%, 960px);
    border-radius: 6px;
    border: 1px solid #d9dbe0;
    padding: 24px;
    background: #ffffff;
    box-shadow: 0 20px 40px rgba(20, 22, 27, 0.12);
  }

  .create-shop-modal .modal-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 14px;
    border-bottom: 1px solid #f1f2f4;
  }

  .create-shop-modal .modal-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #14161b;
  }

  .create-shop-modal .modal-sub {
    margin-top: 4px;
    font-size: 1rem;
    color: #4c505b;
  }

  .modal-head .icon-action {
    width: 32px;
    height: 32px;
    border-radius: 4px;
    border: 1px solid #d9dbe0;
    background: #ffffff;
    color: #4c505b;
    display: grid;
    place-items: center;
  }

  .modal-head .icon-action:hover {
    background: #f7f7f9;
    color: #14161b;
  }

  .upload-drop {
    border: 1px dashed #c3c6cd;
    border-radius: 4px;
    padding: 24px;
    text-align: center;
    background: #f7f7f9;
    cursor: pointer;
    transition: border-color 0.15s ease;
  }

  .upload-drop:hover {
    border-color: #1639b8;
    background: #ffffff;
  }

  .upload-drop input {
    display: none;
  }

  .upload-drop__content {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    color: #4c505b;
  }

  .upload-drop__content i {
    font-size: 28px;
    color: #1639b8;
  }

  .field-grid {
    display: grid;
    gap: 14px;
  }

  .field-grid.two-column {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .field {
    display: flex;
    flex-direction: column;
    gap: 6px;
  }

  .field label {
    font-size: 0.9375rem;
    font-weight: 500;
    color: #3c4049;
  }

  .field input,
  .field textarea {
    border: 1px solid #c3c6cd;
    border-radius: 4px;
    padding: 11px 14px;
    font-size: 1rem;
    font-family: inherit;
    background: #ffffff;
    transition: all 0.15s ease;
  }

  .field input:focus,
  .field textarea:focus {
    outline: none;
    border-color: #1639b8;
    box-shadow: 0 0 0 3px rgba(22, 57, 184, 0.08);
    background: #ffffff;
  }

  .field input::placeholder,
  .field textarea::placeholder {
    color: #858a96;
  }

  .field textarea {
    min-height: 100px;
    resize: vertical;
  }

  .modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 6px;
    padding-top: 14px;
    border-top: 1px solid #f1f2f4;
  }
  .province-cell {
    color: #4c505b;
    font-size: 1rem;
    white-space: nowrap;
  }

  .province-cell .province-icon {
    color: #1639b8;
    margin-right: 5px;
    font-size: 0.9375rem;
    opacity: 0.7;
  }
</style>
