<script setup>
import { term } from '@/utils/localize'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import api, { couponApi, shopApi } from '../../services/api.js'
import { useToast } from '../../composables/useToast.js'
import ConfirmModal from '../../components/ConfirmModal.vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const toast = useToast()
const route = useRoute()

// Format date to YYYY-MM-DD
const formatDate = (dateStr) => {
  if (!dateStr) return '—'
  const d = new Date(dateStr)
  if (isNaN(d.getTime())) return dateStr
  return d.toISOString().split('T')[0]
}

const getStatus = (coupon) => {
  if (!coupon.is_active) return 'Inactive';
  const today = new Date().toISOString().split('T')[0];
  if (coupon.valid_from && today < coupon.valid_from) return 'Not Started';
  if (coupon.valid_until && today > coupon.valid_until) return 'Expired';
  return 'Active';
};

const getBadgeClass = (status) => {
  switch (status) {
    case 'Active': return 'badge badge-green';
    case 'Not Started': return 'badge badge-blue';
    case 'Expired': return 'badge badge-red';
    case 'Inactive': return 'badge badge-gray';
    default: return 'badge';
  }
};

const loading = ref(false)
const items = ref([])

const page = ref(1)
const perPage = 8

const showCreate = ref(false)
const showEdit = ref(false)
const showView = ref(false)
const showDeleteConfirm = ref(false)

const deleteTarget = ref(null)
const selectedCoupon = ref(null)
const shops = ref([])
const shopsLoading = ref(false)
const shopsError = ref('')

const form = ref({
  id: null,
  code: '',
  discount_percent: null,
  discount_amount: null,
  minimum_amount: null,
  valid_from: '',
  valid_until: '',
  usage_limit: null,
  is_active: true,
  shop_id: ''
})

const query = computed(() => String(route.query.q || '').trim().toLowerCase())

const asArray = (payload) => {
  if (Array.isArray(payload)) return payload
  if (Array.isArray(payload?.data)) return payload.data
  return []
}

const shopLabel = (shop, fallbackId) => {
  if (shop) {
    if (shop.name) return shop.name
    if (shop.address) return shop.address
    if (shop.location) return shop.location
  }
  if (fallbackId) return `Shop #${fallbackId}`
  return 'General (all shops)'
}

const load = async () => {
  loading.value = true
  try {
    // Admin-only endpoint: every coupon across all shops.
    const { data } = await api.get('/admin/coupons')
    const payload = data?.data?.data || data?.data || data
    items.value = asArray(payload)
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToLoadCoupons'))
    items.value = []
  } finally {
    loading.value = false
  }
}

const loadShops = async () => {
  shopsLoading.value = true
  shopsError.value = ''
  try {
    const { data } = await shopApi.getAll()
    const payload = data?.data?.data || data?.data || data
    shops.value = asArray(payload)
  } catch (err) {
    console.error('Failed to load shops:', err)
    shopsError.value = t('msgFailedToLoadShops')
    shops.value = []
  } finally {
    shopsLoading.value = false
  }
}

const currencyFormatter = new Intl.NumberFormat('en-US', {
  style: 'currency',
  currency: 'USD'
})

const formatCurrency = (value) => {
  if (value === undefined || value === null || value === '') return '—'
  return currencyFormatter.format(Number(value))
}

const parseOptionalNumber = (value) => {
  if (value === undefined || value === null || value === '') return null
  const num = Number(value)
  return Number.isFinite(num) ? num : null
}

const toDateOnly = (value) => {
  if (!value) return ''
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return ''
  return parsed.toISOString().split('T')[0]
}

const couponStatusKey = (coupon) => {
  if (!coupon) return 'inactive'
  const today = new Date(new Date().toDateString())
  const from = coupon.valid_from ? new Date(coupon.valid_from) : null
  const until = coupon.valid_until ? new Date(coupon.valid_until) : null
  if (!coupon.is_active) {
    return 'inactive'
  }
  if (from && today < from) {
    return 'not-started'
  }
  if (until && today > until) {
    return 'expired'
  }
  return 'active'
}

const selectedDiscountText = computed(() => {
  const coupon = selectedCoupon.value
  if (!coupon) return '—'
  if (coupon.discount_percent) return `${coupon.discount_percent}% off`
  if (coupon.discount_amount) return `${formatCurrency(coupon.discount_amount)} off`
  return '—'
})

const selectedMinimumText = computed(() => {
  const coupon = selectedCoupon.value
  if (!coupon) return '—'
  if (coupon.minimum_amount === null || coupon.minimum_amount === undefined || coupon.minimum_amount === '') return 'No minimum'
  return formatCurrency(coupon.minimum_amount)
})

const selectedUsageText = computed(() => {
  const coupon = selectedCoupon.value
  if (!coupon) return '—'
  if (coupon.usage_limit === null || coupon.usage_limit === undefined || coupon.usage_limit === '') return 'Unlimited'
  return String(coupon.usage_limit)
})

const selectedValidFrom = computed(() => formatDate(selectedCoupon.value?.valid_from))
const selectedValidUntil = computed(() => formatDate(selectedCoupon.value?.valid_until))

const normalizeDateInput = (value) => {
  if (!value) return ''
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return String(value).split('T')[0]
  return parsed.toISOString().split('T')[0]
}

const buildPayload = () => {
  const code = String(form.value.code || '').trim().toUpperCase()
  const validFrom = normalizeDateInput(form.value.valid_from)
  const validUntil = normalizeDateInput(form.value.valid_until)
  return {
    code,
    discount_percent: parseOptionalNumber(form.value.discount_percent),
    discount_amount: parseOptionalNumber(form.value.discount_amount),
    minimum_amount: parseOptionalNumber(form.value.minimum_amount),
    usage_limit: parseOptionalNumber(form.value.usage_limit),
    valid_from: validFrom,
    valid_until: validUntil,
    is_active: form.value.is_active ? 1 : 0,
    shop_id: form.value.shop_id ? Number(form.value.shop_id) : null
  }
}

const validatePayloadDates = (payload) => {
  if (!payload.valid_from || !payload.valid_until) return true
  if (payload.valid_until < payload.valid_from) {
    toast.error(t('msgValidUntilMustBeTheSameDayOrAfterValidFrom'))
    return false
  }
  return true
}

const isSubmitting = ref(false)

const filtered = computed(() => {
  const q = query.value
  if (!q) return items.value
  return items.value.filter((c) => `${c.code || ''} ${c.id || ''}`.toLowerCase().includes(q))
})

const totalPages = computed(() => Math.max(1, Math.ceil(filtered.value.length / perPage)))
watch(totalPages, (next) => { if (page.value > next) page.value = next })

const paged = computed(() => {
  const start = (page.value - 1) * perPage
  return filtered.value.slice(start, start + perPage)
})

const openCreate = () => {
  showCreate.value = true
  showEdit.value = false
  form.value = {
    id: null,
    code: '',
    discount_percent: null,
    discount_amount: null,
    minimum_amount: null,
    valid_from: '',
    valid_until: '',
    usage_limit: null,
    is_active: true,
    shop_id: ''
  }
}

const openView = (c) => {
  selectedCoupon.value = c
  showView.value = true
}

const openEdit = (c) => {
  showEdit.value = true
  showCreate.value = false
  form.value = {
    id: c.id,
    code: c.code || '',
    discount_percent: c.discount_percent ?? null,
    discount_amount: c.discount_amount ?? null,
    minimum_amount: c.minimum_amount ?? null,
    valid_from: toDateOnly(c.valid_from),
    valid_until: toDateOnly(c.valid_until),
    usage_limit: c.usage_limit ?? null,
    is_active: Boolean(c.is_active),
    shop_id: c.shop_id ? String(c.shop_id) : c.shop?.id ? String(c.shop.id) : ''
  }
}

const closeModals = () => {
  showCreate.value = false
  showEdit.value = false
  showView.value = false
  selectedCoupon.value = null
}

const submitCreate = async () => {
  const code = String(form.value.code || '').trim()
  if (!code) { toast.error(t('msgCouponCodeIsRequired')); return }
  if (!form.value.valid_from || !form.value.valid_until) { toast.error(t('msgValidFromUntilIsRequired')); return }
  try {
    const payload = buildPayload()
    if (!validatePayloadDates(payload)) return
    isSubmitting.value = true
    await couponApi.create(payload)
    toast.success(t('msgCouponCreatedSuccessfully'))
    closeModals()
    await load()
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToCreateCoupon'))
  } finally {
    isSubmitting.value = false
  }
}

const submitEdit = async () => {
  const id = form.value.id
  if (!id) return
  const code = String(form.value.code || '').trim()
  if (!code) { toast.error(t('msgCouponCodeIsRequired')); return }
  if (!form.value.valid_from || !form.value.valid_until) { toast.error(t('msgValidFromUntilIsRequired')); return }
  try {
    const payload = buildPayload()
    if (!validatePayloadDates(payload)) return
    isSubmitting.value = true
    await couponApi.update(id, payload)
    toast.success(t('msgCouponUpdatedSuccessfully'))
    closeModals()
    await load()
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToUpdateCoupon'))
  } finally {
    isSubmitting.value = false
  }
}

const requestDelete = (c) => { deleteTarget.value = c; showDeleteConfirm.value = true }


const deleteMessage = computed(() => {
  const code = String(deleteTarget.value?.code || '').trim()
  return code ? `Are you sure you want to delete coupon "${code}"?` : 'Are you sure you want to delete this coupon?'
})

const confirmDelete = async () => {
  const c = deleteTarget.value
  if (!c?.id) return
  try {
    await couponApi.delete(c.id)
    toast.success(t('couponDeletedSuccess'))
    await load()
  } catch (err) {
    toast.error(err?.response?.data?.message || err?.message || t('msgFailedToDeleteCoupon'))
  } finally {
    showDeleteConfirm.value = false
    deleteTarget.value = null
  }
}

onMounted(async () => {
  await loadShops()
  await load()
})
</script>

<template>
  <section class="admin-page">
    <header class="page-head">
      <button type="button" class="btn btn-primary btn-block" @click="openCreate">
        <i class="fa-solid fa-plus" aria-hidden="true"></i>
        <span>{{ $t('addCoupon') }}</span>
      </button>
    </header>

    <section class="card">
      <div class="card-head">
        <div>
          <h2 class="card-title">{{ $t('coupons') }}</h2>
          <p class="card-subtitle">{{ $t('totalCount', { count: filtered.length }) }}</p>
        </div>
      </div>

      <div v-if="loading" class="muted">{{ $t('loading') }}</div>
      <div v-else class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>{{ $t('code2') }}</th>
              <th class="num">{{ $t('percent') }}</th>
              <th class="num">{{ $t('amount2') }}</th>
              <th>{{ $t('valid') }}</th>
              <th>{{ $t('active3') }}</th>
              <th class="actions">{{ $t('actions2') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in paged" :key="c.id">
              <td :data-label="$t('code2')" class="shop-cell">
                <span class="shop-icon square" aria-hidden="true"><i class="fa-solid fa-ticket"></i></span>
                <div class="shop-meta">
                  <div class="shop-name">{{ c.code }}</div>
                  <div class="shop-id">ID: {{ c.id }}</div>
                </div>
              </td>
              <td :data-label="$t('percent')" class="num">{{ c.discount_percent !== null ? c.discount_percent + '%' : '—' }}</td>
<td :data-label="$t('amount2')" class="num">{{ c.discount_amount !== null ? '$' + c.discount_amount : '—' }}</td>
<td :data-label="$t('valid')" class="muted">{{ formatDate(c.valid_from) }} → {{ formatDate(c.valid_until) }}</td>
<td :data-label="$t('active3')"><span :class="getBadgeClass(getStatus(c))">{{ term(getStatus(c)) }}</span></td>
              <td :data-label="$t('actions2')" class="actions">
                <button type="button" class="icon-action" :title="$t('view')" :aria-label="$t('view')" @click="openView(c)"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
                <button type="button" class="icon-action" :title="$t('edit')" :aria-label="$t('edit')" @click="openEdit(c)"><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i></button>
                <button type="button" class="icon-action" :title="$t('delete')" :aria-label="$t('delete')" @click="requestDelete(c)"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="table-footer">
        <div class="muted">
          {{ $t('showingRange', { from: filtered.length ? (page - 1) * perPage + 1 : 0, to: Math.min(page * perPage, filtered.length), total: filtered.length }) }}
        </div>
        <div class="pager">
          <button type="button" class="pager-btn" :disabled="page === 1" :aria-label="$t('adminPanel.common.prevPage')" @click="page -= 1">‹</button>
          <button type="button" class="pager-btn is-active" aria-current="page">{{ page }}</button>
          <button type="button" class="pager-btn" :disabled="page === totalPages" :aria-label="$t('adminPanel.common.nextPage')" @click="page += 1">›</button>
        </div>
      </div>
    </section>

    <div v-if="showCreate || showEdit" class="modal-backdrop" role="dialog" aria-modal="true">
      <div class="modal">
        <div class="modal-head">
          <div>
            <div class="modal-title">{{ showEdit ? $t('editCoupon') : $t('uiCreateCoupon') }}</div>
            <div class="modal-sub">{{ $t('assignTheCouponToAShopAndControlItsValidity') }}</div>
          </div>
          <button type="button" class="icon-action" :title="$t('adminPanel.common.close')" :aria-label="$t('adminPanel.common.close')" @click="closeModals"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>

        <div class="modal-body form-grid">
          <label class="field">
            <span class="field-label">{{ $t('code') }}</span>
            <input v-model="form.code" type="text" placeholder="SUMMER21" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('shop') }}</span>
            <select v-model="form.shop_id">
              <option value="">{{ $t('generalAllShops') }}</option>
              <option v-for="shop in shops" :key="shop.id" :value="String(shop.id)">
                {{ shopLabel(shop, shop.id) }}
              </option>
            </select>
            <small class="muted muted-block">{{ $t('leaveBlankToApplyTheCouponAcrossAllShops') }}</small>
          </label>
          <label class="field">
            <span class="field-label">{{ $t('discountPercent2') }}</span>
            <input v-model.number="form.discount_percent" type="number" min="0" max="100" step="0.01" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('discountAmount2') }}</span>
            <input v-model.number="form.discount_amount" type="number" min="0" step="0.01" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('minimumAmount') }}</span>
            <input v-model.number="form.minimum_amount" type="number" min="0" step="0.01" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('usageLimit') }}</span>
            <input v-model.number="form.usage_limit" type="number" min="0" :placeholder="$t('uiUnlimited')" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('validFrom') }}</span>
            <input v-model="form.valid_from" type="date" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('validUntil') }}</span>
            <input v-model="form.valid_until" type="date" />
          </label>
          <label class="field">
            <span class="field-label">{{ $t('active') }}</span>
            <select v-model="form.is_active">
              <option :value="true">{{ $t('yes') }}</option>
              <option :value="false">{{ $t('no') }}</option>
            </select>
          </label>
        </div>

        <div class="modal-actions">
          <button type="button" class="btn btn-ghost" @click="closeModals">{{ $t('cancel') }}</button>
          <button type="button" class="btn btn-primary" :disabled="isSubmitting" @click="showEdit ? submitEdit() : submitCreate()">
            {{ showEdit ? $t('uiUpdate') : $t('uiCreate') }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="showView && selectedCoupon" class="modal-backdrop" role="dialog" aria-modal="true" @click.self="closeModals">
      <div class="modal coupon-view-modal">
        <div class="modal-head">
          <div>
            <div class="modal-title">{{ $t('couponDetails') }}</div>
            <div class="modal-sub">{{ shopLabel(selectedCoupon.shop, selectedCoupon.shop_id) }}</div>
          </div>
          <button type="button" class="icon-action" :title="$t('adminPanel.common.close')" :aria-label="$t('adminPanel.common.close')" @click="closeModals"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="modal-body coupon-details-grid">
          <div class="detail-card">
            <span class="detail-label">{{ $t('code') }}</span>
            <strong>{{ selectedCoupon.code }}</strong>
          </div>
          <div class="detail-card">
            <span class="detail-label">{{ $t('status') }}</span>
            <span class="badge" :class="getBadgeClass(getStatus(selectedCoupon))">{{ term(getStatus(selectedCoupon)) }}</span>
          </div>
          <div class="detail-card">
            <span class="detail-label">{{ $t('discount') }}</span>
            <strong>{{ selectedDiscountText }}</strong>
          </div>
          <div class="detail-card">
            <span class="detail-label">{{ $t('minimumSpend') }}</span>
            <strong>{{ selectedMinimumText }}</strong>
          </div>
          <div class="detail-card">
            <span class="detail-label">{{ $t('usageLimit') }}</span>
            <strong>{{ selectedUsageText }}</strong>
          </div>
          <div class="detail-card">
            <span class="detail-label">{{ $t('validFrom') }}</span>
            <strong>{{ selectedValidFrom }}</strong>
          </div>
          <div class="detail-card">
            <span class="detail-label">{{ $t('validUntil') }}</span>
            <strong>{{ selectedValidUntil }}</strong>
          </div>
        </div>
      </div>
    </div>

    <ConfirmModal
      v-model="showDeleteConfirm"
      :title="$t('deleteCoupon')"
      :message="deleteMessage"
      cancel-text="Cancel"
      confirm-text="Yes"
      variant="danger"
      @confirm="confirmDelete"
    />
  </section>
</template>

<style scoped>
.code-block {
  margin: 0;
  padding: 12px;
  border-radius: 4px;
  border: 1px solid var(--mp-border);
  background: rgba(133, 138, 150, 0.08);
  overflow: auto;
  max-height: 52vh;
  font-size: 0.875rem;
}

.modal-body .field select {
  width: 100%;
  padding: 8px 10px;
  border-radius: 4px;
  border: 1px solid var(--mp-border);
  background: #fff;
}

.coupon-details-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 12px;
}

.detail-card {
  padding: 12px 14px;
  border-radius: 4px;
  background: #f7f7f9;
  border: 1px solid var(--mp-border);
}

.coupon-view-modal {
  width: min(90vw, 640px);
}

.detail-label {
  display: block;
  font-size: 0.875rem;
  color: #636874;
  margin-bottom: 4px;
}

.badge {
  display: inline-flex;
  padding: 4px 10px;
  border-radius: 4px;
  font-size: 0.875rem;
  font-weight: 600;
}
</style>
