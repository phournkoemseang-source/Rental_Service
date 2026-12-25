<template>
  <section class="setting-page">
    <div class="frame">
      <main class="panel">
        <section class="content-card">
          <div class="section-head">
            <div class="avatar-panel">
              <div class="avatar-row">
                <img
                  v-if="displayImageUrl"
                  :key="displayImageUrl"
                  :src="displayImageUrl"
                  :alt="t('profilePhoto')"
                  class="profile-avatar"
                  @error="onAvatarError"
                />
                <div v-else class="profile-avatar profile-avatar--initials" aria-hidden="true">{{ initials }}</div>
                <div class="avatar-actions">
                  <button type="button" class="btn btn-primary" :disabled="avatarUploadLoading || avatarRemoveLoading" @click="triggerAvatarPicker">
                    {{ avatarUploadLoading ? t('uploading') : t('uploadProfile') }}
                  </button>
                  <button
                    v-if="profileImageUrl || localPreviewUrl"
                    type="button"
                    class="btn btn-muted"
                    :disabled="avatarUploadLoading || avatarRemoveLoading"
                    @click="showRemoveConfirm = true"
                  >
                    {{ avatarRemoveLoading ? t('removing') : t('removeProfile') }}
                  </button>
                </div>
              </div>
            </div>
          </div>
          <input ref="avatarInputRef" type="file" accept="image/*" class="sr-only-file" @change="onAvatarChange" />

          <form @submit.prevent="saveSettings" class="form-grid">
            <p class="settings-group-title full">{{ t('accountDetails') }}</p>

            <label class="field">
              <span>{{ t('fullName') }}</span>
              <input v-model="form.name" type="text" required />
            </label>

            <label class="field">
              <span>{{ t('emailAddress') }}</span>
              <div class="verified-wrap">
                <input v-model="form.email" type="email" required />
                <small v-if="user.is_verified" class="verified">{{ t('verified') }}</small>
              </div>
            </label>

            <label class="field">
              <span>{{ t('phoneNumber') }}</span>
              <input v-model="form.phone" type="tel" placeholder="+855..." />
            </label>

            <template v-if="currentShopId">
              <p class="settings-group-title full">{{ t('shopDetails') }}</p>

              <label class="field">
                <span>{{ t('shopName') }}</span>
                <input v-model="form.shop_name" type="text" required />
              </label>

              <div class="field">
                <span>{{ $t('status') }}</span>
                <div class="shop-status-readonly">
                  <span :class="['shop-status-badge', shopStatus === 'active' ? 'is-active' : 'is-inactive']">
                    {{ shopStatus === 'active' ? $t('active') : $t('inactive') }}
                  </span>
                  <small>{{ t('shopStatusManagedByAdmin') }}</small>
                </div>
              </div>

              <label class="field full">
                <span>{{ $t('googleMapUrl') }}</span>
                <input
                  v-model="form.map_url"
                  type="url"
                  :placeholder="t('pasteGoogleMapsLink')"
                />
              </label>

              <label class="field full">
                <span>{{ t('shopAddress') }}</span>
                <textarea v-model="form.shop_address" rows="4"></textarea>
              </label>

              <div class="field full">
                <span>{{ $t('shopSetup.pin') }}</span>
                <button type="button" class="shop-pin-btn" :disabled="detectingLocation" @click="detectCurrentLocation">
                  <i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>
                  {{ detectingLocation ? $t('detectingLocation') : $t('shopSetup.atShop') }}
                </button>
                <small class="form-helper">{{ form.latitude && form.longitude ? $t('shopSetup.pinSet') : $t('shopSetup.pinMissing') }}</small>
              </div>
            </template>
            <p v-else-if="shopLoaded" class="settings-note full">{{ t('noShopYetSettingsHint') }}</p>

            <p class="settings-group-title full">{{ t('preferences') }}</p>

            <div class="field notification-field language-field">
              <span>{{ t('language') }}</span>
              <div class="notify-box language-box">
                <div>
                  <strong>{{ t('selectLanguage') }}</strong>
                  <p>{{ t('languageDescription') }}</p>
                </div>
                <div class="language-options">
                  <LanguageSwitcher variant="wide" />
                </div>
              </div>
            </div>

            <div class="field notification-field">
              <span>{{ t('notificationSound') }}</span>
              <div class="notify-box">
                <div>
                  <strong>{{ t('notificationSound') }}</strong>
                  <p>{{ t('notificationSoundDesc') }}</p>
                </div>
                <label class="switch">
                  <input v-model="form.notification_sound" type="checkbox" :aria-label="t('notificationSound')" />
                  <span class="slider"></span>
                </label>
              </div>
            </div>
            <div class="full action-row">
              <button type="submit" class="btn btn-primary" :disabled="loading">{{ loading ? t('saving') : t('saveSetting') }}</button>
            </div>
          </form>

          <!-- Payment QR code -->
          <section v-if="currentShopId" class="settings-card">
            <div class="settings-card__head">
              <div>
                <h3>{{ t('paymentQrCode') }}</h3>
                <p>{{ t('paymentQrCodeHint') }}</p>
              </div>
            </div>
            <div class="qr-body">
              <div class="qr-preview">
                <img v-if="qrPreviewUrl" :src="qrPreviewUrl" :alt="t('paymentQrCode')" />
                <div v-else class="qr-empty">
                  <i class="fa-solid fa-qrcode" aria-hidden="true"></i>
                  <span>{{ t('noQrUploaded') }}</span>
                </div>
              </div>
              <div class="qr-actions">
                <input ref="qrInputRef" type="file" accept="image/*" class="sr-only-file" @change="onQrChange" />
                <button type="button" class="btn btn-primary" :disabled="qrSaving" @click="triggerQrPicker">
                  {{ qrSaving ? t('saving') : qrPreviewUrl ? t('changeQr') : t('uploadQr') }}
                </button>
                <button
                  v-if="qrPreviewUrl"
                  type="button"
                  class="btn btn-muted"
                  :disabled="qrSaving"
                  @click="showRemoveQrConfirm = true"
                >{{ t('removeQr') }}</button>
                <small class="form-helper">{{ t('imageMax5mb') }}</small>
              </div>
            </div>
          </section>

          <!-- Change password -->
          <form class="settings-card" @submit.prevent="changePassword">
            <div class="settings-card__head">
              <div>
                <h3>{{ t('changePassword') }}</h3>
                <p>{{ t('passwordRulesHint') }}</p>
              </div>
            </div>
            <div class="password-grid">
              <label class="field">
                <span>{{ t('currentPassword') }}</span>
                <div class="password-wrap">
                  <input
                    v-model="passwordForm.current"
                    :type="showPassword ? 'text' : 'password'"
                    autocomplete="current-password"
                    required
                  />
                  <button
                    type="button"
                    class="eye-btn"
                    @click="showPassword = !showPassword"
                    :aria-label="showPassword ? t('hidePassword') : t('showPassword')"
                    :title="showPassword ? t('hidePassword') : t('showPassword')"
                  >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                      <circle cx="12" cy="12" r="2.8" fill="none" stroke="currentColor" stroke-width="1.8" />
                      <path v-if="!showPassword" d="M4 20L20 4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                  </button>
                </div>
              </label>
              <label class="field">
                <span>{{ t('newPassword') }}</span>
                <input
                  v-model="passwordForm.next"
                  :type="showPassword ? 'text' : 'password'"
                  minlength="8"
                  autocomplete="new-password"
                  required
                />
              </label>
              <label class="field">
                <span>{{ t('confirmNewPassword') }}</span>
                <input
                  v-model="passwordForm.confirm"
                  :type="showPassword ? 'text' : 'password'"
                  minlength="8"
                  autocomplete="new-password"
                  required
                />
              </label>
            </div>
            <p v-if="passwordError" class="feedback err" role="alert">{{ passwordError }}</p>
            <div class="action-row">
              <button type="submit" class="btn btn-primary" :disabled="passwordSaving">
                {{ passwordSaving ? t('saving') : t('updatePassword') }}
              </button>
            </div>
          </form>
        </section>
      </main>
    </div>

    <ConfirmModal
      v-model="showRemoveConfirm"
      :title="t('deleteProfile')"
      :message="t('confirmDelete')"
      :helper-text="t('removeProfilePhotoHint')"
      :cancel-text="t('cancel')"
      :confirm-text="t('confirm')"
      @confirm="removeAvatar"
    />

    <ConfirmModal
      v-model="showRemoveQrConfirm"
      :title="t('removeQr')"
      :message="t('removeQrConfirm')"
      :helper-text="t('removeQrHint')"
      :cancel-text="t('cancel')"
      :confirm-text="t('removeQr')"
      @confirm="removeQr"
    />
  </section>
</template>

<script setup>
import { shrinkImage } from '@/utils/shrinkImage';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { shopApi } from '../../services/api';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import ConfirmModal from '@/components/ConfirmModal.vue';
import { useToast } from '@/composables/useToast';
import { extractCoordinatesFromMapUrl } from '@/utils/shopLocation';
import "../../css/setting.css";
import '../../css/setting_dashboard.css'

const emit = defineEmits(['changed']);
const { t } = useI18n();
const toast = useToast();

const SOUND_KEY_PREFIX = 'settings_notification_sound_';

const loading = ref(false);
const avatarUploadLoading = ref(false);
const avatarRemoveLoading = ref(false);
const showPassword = ref(false);
const showRemoveConfirm = ref(false);
const showRemoveQrConfirm = ref(false);
const user = reactive({ id: null, name: '', email: '', role: '', avatar_url: null, img_url: null, is_verified: false });
const avatarLoadFailed = ref(false);
const localPreviewUrl = ref(null);
const currentShopId = ref(null);
const shopStatus = ref('');
const shopLoaded = ref(false);
const loadedMapUrl = ref('');
const coordsFromGps = ref(false);
const qrImageUrl = ref('');
const qrSaving = ref(false);
const qrInputRef = ref(null);
const passwordSaving = ref(false);
const passwordError = ref('');
const passwordForm = reactive({ current: '', next: '', confirm: '' });

const apiOrigin = computed(() => {
  try {
    return new URL(api.defaults.baseURL, window.location.origin).origin;
  } catch {
    return window.location.origin;
  }
});

// Local initials avatar — no third-party avatar service receives the owner's name
const initials = computed(() => {
  const name = String(user.name || user.email || '').trim();
  if (!name) return 'U';
  const parts = name.split(/\s+/).filter(Boolean);
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
});

const profileImageUrl = computed(() => {
  if (user.avatar_url) {
    return user.avatar_url;
  }
  if (user.img_url) {
    if (/^https?:\/\//.test(user.img_url)) return user.img_url;
    const normalized = user.img_url.replace(/^\/+/, '');
    if (normalized.startsWith('storage/')) {
      return `${apiOrigin.value}/${normalized}`;
    }
    if (normalized.includes('/')) {
      return `${apiOrigin.value}/storage/${normalized}`;
    }
    return `${apiOrigin.value}/storage/avatars/${normalized}`;
  }
  return null;
});
const displayImageUrl = computed(() => {
  if (localPreviewUrl.value) return localPreviewUrl.value;
  if (avatarLoadFailed.value || !profileImageUrl.value) return '';
  return profileImageUrl.value;
});
const qrPreviewUrl = computed(() => qrImageUrl.value || '');
const avatarInputRef = ref(null);
const form = reactive({
  name: '',
  email: '',
  shop_name: '',
  phone: '',
  shop_address: '',
  latitude: '',
  longitude: '',
  map_url: '',
  notification_sound: true,
});

const detectingLocation = ref(false);

const detectCurrentLocation = () => {
  if (detectingLocation.value) return;
  if (!navigator?.geolocation) {
    toast.error(t('geolocationNotSupported'));
    return;
  }

  detectingLocation.value = true;

  navigator.geolocation.getCurrentPosition(
    (position) => {
      form.latitude = String(position.coords.latitude);
      form.longitude = String(position.coords.longitude);
      coordsFromGps.value = true;
      detectingLocation.value = false;
    },
    () => {
      detectingLocation.value = false;
      toast.error(t('unableToGetLocation'));
    },
    { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
  );
};

const getStoredUser = () => {
  try {
    const raw = localStorage.getItem('user');
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' ? parsed : null;
  } catch {
    return null;
  }
};

const getCachedShop = (userId) => {
  if (!userId) return null;
  try {
    const raw = localStorage.getItem(`settings_shop_${userId}`);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' ? parsed : null;
  } catch {
    return null;
  }
};

const setCachedShop = (userId, shopData) => {
  if (!userId) return;
  try {
    if (!shopData) {
      localStorage.removeItem(`settings_shop_${userId}`);
      return;
    }
    localStorage.setItem(`settings_shop_${userId}`, JSON.stringify(shopData));
  } catch {
    // Ignore cache write failures.
  }
};

const notifyUserUpdated = () => {
  window.dispatchEvent(new Event('user-updated'));
};

const firstErrorMessage = (err, fallback) => {
  const errors = err?.response?.data?.errors;
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors)[0];
    if (Array.isArray(first) && first[0]) return first[0];
    if (typeof first === 'string') return first;
  }
  return err?.response?.data?.message || err?.message || fallback;
};

const applyShop = (shop) => {
  currentShopId.value = shop?.id || null;
  shopStatus.value = String(shop?.status || '').toLowerCase();
  form.shop_name = shop?.name || '';
  form.shop_address = shop?.address || '';
  form.latitude = shop?.latitude != null ? String(shop.latitude) : '';
  form.longitude = shop?.longitude != null ? String(shop.longitude) : '';
  form.map_url = shop?.map_url || '';
  loadedMapUrl.value = form.map_url;
  coordsFromGps.value = false;
  qrImageUrl.value = shop?.qr_img_url_full || '';
  if (shop?.phone) form.phone = shop.phone;
};

const loadData = async () => {
  const storedUser = getStoredUser();
  const storedUserId = storedUser?.id || null;
  const cachedShop = getCachedShop(storedUserId);

  // Show known data immediately without waiting for API calls.
  if (storedUser) {
    Object.assign(user, storedUser);
    form.name = storedUser.name || '';
    form.email = storedUser.email || '';
    form.phone = storedUser.phone || '';
  }
  if (cachedShop?.id) applyShop(cachedShop);

  const [userResult, shopResult] = await Promise.allSettled([
    storedUserId ? api.get(`/users/${storedUserId}`) : Promise.resolve({ data: storedUser }),
    shopApi.getMyShop(),
  ]);

  if (userResult.status === 'fulfilled' && userResult.value?.data?.id) {
    Object.assign(user, userResult.value.data);
    form.name = user.name || '';
    form.email = user.email || '';
    form.phone = user.phone || form.phone || '';
  } else if (!storedUser) {
    toast.error(t('failedLoadSettings'));
  }

  if (shopResult.status === 'fulfilled') {
    const response = shopResult.value;
    const shop = response?.status === 204 ? null : response?.data;
    if (shop?.id) {
      applyShop(shop);
      setCachedShop(user.id, shop);
    } else {
      applyShop(null);
      setCachedShop(user.id, null);
    }
  } else {
    // Keep cached shop data; just tell the owner the refresh failed.
    toast.error(t('failedLoadSettings'));
  }
  shopLoaded.value = true;

  const soundRaw = user.id ? localStorage.getItem(`${SOUND_KEY_PREFIX}${user.id}`) : null;
  form.notification_sound = soundRaw === null ? true : soundRaw === '1';
};

// Large phone photos are made smaller here so the server always accepts them.
const pickImage = async (file) => {
  if (!file) return null;
  try {
    return await shrinkImage(file);
  } catch {
    toast.error(t('selectValidImageFile'));
    return null;
  }
};

const onAvatarChange = async (event) => {
  const file = await pickImage(event.target.files?.[0]);
  if (!file) return;
  if (localPreviewUrl.value) {
    URL.revokeObjectURL(localPreviewUrl.value);
  }
  localPreviewUrl.value = URL.createObjectURL(file);
  avatarLoadFailed.value = false;
  try {
    await uploadAvatar(file);
  } catch {
    // uploadAvatar already shows the error
  }
};

const triggerAvatarPicker = () => {
  if (avatarInputRef.value) {
    avatarInputRef.value.value = '';
  }
  avatarInputRef.value?.click();
};

const onAvatarError = () => {
  avatarLoadFailed.value = true;
};

const clearLocalPreview = () => {
  if (localPreviewUrl.value) {
    URL.revokeObjectURL(localPreviewUrl.value);
    localPreviewUrl.value = null;
  }
  if (avatarInputRef.value) {
    avatarInputRef.value.value = '';
  }
};

const removeAvatar = async () => {
  if (!user.id) {
    toast.error(t('userNotFound'));
    return;
  }

  avatarRemoveLoading.value = true;
  try {
    const { data } = await api.delete(`/users/${user.id}/avatar`);
    const updatedUser = data?.user || {};

    user.img_url = updatedUser.img_url || null;
    user.avatar_url = updatedUser.avatar_url || null;
    avatarLoadFailed.value = false;
    clearLocalPreview();

    localStorage.setItem('user', JSON.stringify(user));
    notifyUserUpdated();
    toast.success(data?.message || t('avatarRemoved'));
  } catch (err) {
    toast.error(firstErrorMessage(err, t('failedRemoveAvatar')));
  } finally {
    avatarRemoveLoading.value = false;
  }
};

const uploadAvatar = async (file) => {
  if (!user.id) {
    toast.error(t('userNotFound'));
    throw new Error(t('userNotFound'));
  }

  avatarUploadLoading.value = true;
  const formData = new FormData();
  formData.append('avatar', file);

  try {
    const { data } = await api.post(`/users/${user.id}/avatar`, formData);

    const updatedUser = data?.user || {};
    user.img_url = updatedUser.img_url || null;
    user.avatar_url = updatedUser.avatar_url || null;
    avatarLoadFailed.value = false;
    clearLocalPreview();

    localStorage.setItem('user', JSON.stringify(user));
    notifyUserUpdated();
    toast.success(data?.message || t('avatarUploaded'));
    return data;
  } catch (err) {
    clearLocalPreview();
    toast.error(firstErrorMessage(err, t('failedUploadAvatar')));
    throw err;
  } finally {
    avatarUploadLoading.value = false;
  }
};

// ── Payment QR code ──────────────────────────────────────────
const triggerQrPicker = () => {
  if (qrInputRef.value) qrInputRef.value.value = '';
  qrInputRef.value?.click();
};

const saveQr = async (formData, successKey) => {
  if (!currentShopId.value) return;
  qrSaving.value = true;
  try {
    const { data } = await shopApi.update(currentShopId.value, formData);
    if (data?.id) {
      qrImageUrl.value = data.qr_img_url_full || '';
      setCachedShop(user.id, data);
    }
    toast.success(t(successKey));
    emit('changed');
  } catch (err) {
    toast.error(firstErrorMessage(err, t('qrSaveFailed')));
  } finally {
    qrSaving.value = false;
  }
};

const onQrChange = async (event) => {
  const file = await pickImage(event.target.files?.[0]);
  if (!file) return;
  const formData = new FormData();
  formData.append('qr_img_url', file);
  await saveQr(formData, 'qrUploaded');
};

const removeQr = async () => {
  const formData = new FormData();
  formData.append('remove_qr', '1');
  await saveQr(formData, 'qrRemoved');
};

// ── Account + shop details ──────────────────────────────────
const saveSettings = async () => {
  if (loading.value) return;
  loading.value = true;
  try {
    if (!user.id) throw new Error(t('userNotFound'));

    // Password is changed only through the dedicated "Change password" form.
    const { data: updatedUser } = await api.put(`/users/${user.id}`, {
      name: form.name,
      email: form.email,
      phone: form.phone || null,
    });

    Object.assign(user, updatedUser || {});
    localStorage.setItem('user', JSON.stringify(user));
    notifyUserUpdated();

    // Owners only ever update their existing shop here — never create one, never send status.
    if (currentShopId.value) {
      const shopPayload = {
        name: form.shop_name,
        address: form.shop_address || '',
        phone: form.phone || '',
        map_url: form.map_url || null,
      };

      const mapUrlChanged = (form.map_url || '') !== (loadedMapUrl.value || '');
      if (mapUrlChanged && !coordsFromGps.value) {
        // New map link: move the pin to it. If we can't read coordinates from the
        // link, leave lat/lng out so the backend recomputes them.
        const coords = extractCoordinatesFromMapUrl(form.map_url);
        if (coords) {
          shopPayload.latitude = coords.lat;
          shopPayload.longitude = coords.lng;
        }
      } else if (form.latitude && form.longitude) {
        shopPayload.latitude = form.latitude;
        shopPayload.longitude = form.longitude;
      }

      const { data: savedShop } = await api.put(`/shops/${currentShopId.value}`, shopPayload);
      if (savedShop?.id) {
        applyShop(savedShop);
        setCachedShop(user.id, savedShop);
      }
    }

    if (user.id) {
      localStorage.setItem(`${SOUND_KEY_PREFIX}${user.id}`, form.notification_sound ? '1' : '0');
    }
    toast.success(t('settingsSaved'));
    emit('changed');
  } catch (err) {
    toast.error(firstErrorMessage(err, t('failedSaveSettings')));
  } finally {
    loading.value = false;
  }
};

// ── Change password (POST /users/{id}/change-password) ──────
const changePassword = async () => {
  if (passwordSaving.value) return;
  passwordError.value = '';
  if (passwordForm.next !== passwordForm.confirm) {
    passwordError.value = t('passwordsDoNotMatch');
    return;
  }
  if (!user.id) {
    passwordError.value = t('userNotFound');
    return;
  }

  passwordSaving.value = true;
  try {
    const { data } = await api.post(`/users/${user.id}/change-password`, {
      current_password: passwordForm.current,
      new_password: passwordForm.next,
      new_password_confirmation: passwordForm.confirm,
    });
    passwordForm.current = '';
    passwordForm.next = '';
    passwordForm.confirm = '';
    showPassword.value = false;
    toast.success(data?.message || t('passwordUpdated'));
  } catch (err) {
    passwordError.value = firstErrorMessage(err, t('passwordUpdateFailed'));
  } finally {
    passwordSaving.value = false;
  }
};

onMounted(() => {
  loadData().catch(() => {});
});
onBeforeUnmount(() => {
  if (localPreviewUrl.value) URL.revokeObjectURL(localPreviewUrl.value);
});
</script>

<style scoped>
.profile-avatar--initials {
  display: flex;
  align-items: center;
  justify-content: center;
  background: #1639b8;
  color: #ffffff;
  font-size: 2.25rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.settings-group-title {
  margin: 8px 0 0;
  font-size: 0.9375rem;
  font-weight: 700;
  color: #636874;
}

.settings-note {
  margin: 0;
  padding: 12px 14px;
  border-radius: 4px;
  background: #eef1fc;
  border: 1px solid #dde3f9;
  color: #23262d;
  font-size: 1rem;
}

.form-helper {
  color: #636874;
  font-size: 0.9375rem;
}

.shop-status-readonly {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding-top: 4px;
}

.shop-status-readonly small {
  color: #636874;
  font-size: 0.9375rem;
}

.shop-status-badge {
  align-self: flex-start;
  padding: 6px 12px;
  border-radius: 4px;
  font-size: 0.9375rem;
  font-weight: 700;
}

.shop-status-badge.is-active {
  background: #dcfce7;
  color: #16a34a;
}

.shop-status-badge.is-inactive {
  background: #f1f2f4;
  color: #4c505b;
}

.settings-card {
  margin-top: 18px;
  padding: 18px;
  background: #ffffff;
  border: 1px solid #d9dbe0;
  border-radius: 6px;
}

.settings-card__head h3 {
  margin: 0;
  font-size: 1.0625rem;
  font-weight: 700;
  color: #14161b;
}

.settings-card__head p {
  margin: 4px 0 14px;
  font-size: 1rem;
  color: #636874;
}

.qr-body {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 20px;
}

.qr-preview {
  width: 180px;
  height: 180px;
  border-radius: 6px;
  border: 1px dashed #c3c6cd;
  background: #f7f7f9;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.qr-preview img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: #ffffff;
}

.qr-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  color: #858a96;
  font-size: 0.9375rem;
  text-align: center;
  padding: 12px;
}

.qr-empty i {
  font-size: 2rem;
}

.qr-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
}

.password-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}

.settings-card .action-row {
  margin-top: 14px;
}

@media (max-width: 760px) {
  .password-grid {
    grid-template-columns: 1fr;
  }
}

.shop-pin-btn { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; min-height: 50px; padding: 10px 16px; font: inherit; font-weight: 600; color: #1639b8; cursor: pointer; border: 1px solid #1639b8; border-radius: 4px; background: #eef1fc; }
:global(.page.dark-theme .shop-pin-btn) { color: #bcc8f2; border-color: #8ea4ec; background: #1d2a55; }

@media (max-width: 768px) {
  .notify-box.language-box { flex-direction: column; align-items: stretch; gap: 14px; }
}
</style>
