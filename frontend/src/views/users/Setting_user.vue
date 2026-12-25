<script setup>
import { shrinkImage } from '@/utils/shrinkImage'
import { localDate } from '@/utils/localize'
import { ref, computed, onMounted } from 'vue'
import { useCssModule } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import userService from '@/services/userService.js'
import { useToast } from '@/composables/useToast'
import CommonFooter from '../../components/CommonFooter.vue'
import UserNavbar from '@/components/UserNavbar.vue'
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue'
import '@/css/customer-responsive.css'

const styles = useCssModule()
const router = useRouter()
const { t, locale } = useI18n()
const globalToast = useToast()

const mapUserToProfile = (user = {}) => {
    const createdAt = user.created_at || user.create_at || ''
    return {
        name: user.name || '',
        email: user.email || '',
        phone: user.phone || '',
        profile_picture: user.avatar_url || user.profile_picture || user.img_url || null,
        role: user.role || '',
        location: user.location || user.country || '',
        country: user.country || '',
        joined_at: user.joined_at || createdAt,
        created_at: createdAt,
    }
}

const storedUser = userService.getCurrentUser() || {}

const persistCurrentUser = (nextFields = {}) => {
    try {
        const rawUser = localStorage.getItem('user')
        const localUser = rawUser ? JSON.parse(rawUser) : {}
        const nextUser = { ...localUser, ...nextFields }
        localStorage.setItem('user', JSON.stringify(nextUser))
        window.dispatchEvent(new Event('user-updated'))
        return nextUser
    } catch {
        return null
    }
}

// Get current logged-in user's ID
const getUserId = () => userService.getCurrentUserId()

// ─── State ───────────────────────────────────────────────────────────────
const profile = ref(mapUserToProfile(storedUser))
const originalProfile = ref({
    name: profile.value.name,
    email: profile.value.email,
    phone: profile.value.phone,
    profile_picture: profile.value.profile_picture,
}) // Store original values
const avatarPreview = ref(null)
const profileFile = ref(null)
const fileInput = ref(null)

const passwordForm = ref({
    current_password: '',
    new_password: '',
    new_password_confirmation: '',
})

const showPwd = ref({ current: false, newPwd: false, confirm: false })
const loading = ref({ profile: false, password: false })
const touched = ref({ newPassword: false })

const profileErrors = ref({ name: '', email: '', phone: '' })
const passwordErrors = ref({ current_password: '', new_password: '', new_password_confirmation: '' })

// ─── Computed ────────────────────────────────────────────────────────────
const initials = computed(() => {
    if (!profile.value.name) return '?'
    return profile.value.name
        .split(' ')
        .map(w => w[0])
        .join('')
        .toUpperCase()
        .slice(0, 2)
})

const avatarSrc = computed(() => {
    if (avatarPreview.value) return avatarPreview.value
    if (profile.value.profile_picture) return userService.getAvatarUrl(profile.value.profile_picture)
    return null
})


const pwdStrength = computed(() => {
    const p = passwordForm.value.new_password
    if (!p) return null
    const score = [
        p.length >= 8,
        /[A-Z]/.test(p),
        /[a-z]/.test(p),
        /[0-9]/.test(p),
        /[^A-Za-z0-9]/.test(p),
    ].filter(Boolean).length
    if (score <= 2) return { label: t('strengthWeak'), level: 'weak' }
    if (score <= 4) return { label: t('strengthMedium'), level: 'medium' }
    return { label: t('strengthStrong'), level: 'strong' }
})


const heroRoleLabel = computed(() => {
    const role = String(profile.value.role || '').toLowerCase()
    if (role === 'shop_owner') return t('shopOwner')
    if (role === 'admin') return t('admin')
    if (role) return t('customer')
    return ''
})
const heroLocationLabel = computed(() => profile.value.location || profile.value.country || '')
const heroJoinedLabel = computed(() => {
    const raw = profile.value.joined_at || profile.value.created_at
    if (!raw) return ''
    const parsed = new Date(raw)
    if (Number.isNaN(parsed.getTime())) return ''
    return t('joinedOn', {
        date: localDate(parsed, { month: 'long', year: 'numeric' }),
    })
})

// Only real data; empty values show as "Not set".
const contactItems = computed(() => [
    { key: 'phone', label: t('phoneNumber3'), value: profile.value.phone || '' },
    { key: 'email', label: t('email'), value: profile.value.email || '' },
])

// ─── Toast ───────────────────────────────────────────────────────────────
function showToast(message, type = 'success') {
    if (type === 'success') globalToast.success(message)
    else if (type === 'info') globalToast.info(message)
    else globalToast.error(message)
}

// ─── Profile picture ─────────────────────────────────────────────────────
function triggerFileInput() {
    fileInput.value.click()
}


async function handleFileChange(event) {
    const picked = event.target.files[0]
    event.target.value = ''
    if (!picked) return
    let file
    try {
        file = await shrinkImage(picked)
    } catch {
        showToast(t('selectValidImageFile'), 'danger')
        return
    }
    const reader = new FileReader()
    reader.onload = e => { avatarPreview.value = e.target.result }
    reader.readAsDataURL(file)
    profileFile.value = file
}

// ─── Fetch profile ────────────────────────────────────────────────────────
async function fetchProfile() {
    const userId = getUserId()
    if (!userId) {
        showToast(t('pleaseSignInFirst'), 'danger')
        return
    }
    try {
        // Use getAuthUser to get the current authenticated user's profile
        const data = await userService.getAuthUser()
        const mappedProfile = mapUserToProfile(data)
        Object.assign(profile.value, mappedProfile)
        persistCurrentUser({
            ...data,
            profile_picture: data.avatar_url || data.profile_picture || data.img_url || null,
            avatar_url: data.avatar_url || userService.getAvatarUrl(data.profile_picture || data.img_url),
        })

        // Store original values for comparison
        originalProfile.value = {
            name: mappedProfile.name,
            email: mappedProfile.email,
            phone: mappedProfile.phone,
            profile_picture: mappedProfile.profile_picture,
        }
    } catch {
        showToast(t('loadProfileFailed'), 'danger')
    }
}

// ─── Save profile ─────────────────────────────────────────────────────────
function validateProfile() {
    profileErrors.value = { name: '', email: '', phone: '' }
    let hasError = false
    
    // Only validate fields that have been changed from original values
    // This allows users to update only specific fields without requiring all fields
    const hasNameChange = profile.value.name.trim() !== originalProfile.value.name
    const hasEmailChange = profile.value.email.trim() !== originalProfile.value.email
    const hasPhoneChange = (profile.value.phone || '').trim() !== (originalProfile.value.phone || '')
    const hasFileChange = profileFile.value !== null

    // If nothing changed, no validation needed
    if (!hasNameChange && !hasEmailChange && !hasPhoneChange && !hasFileChange) {
        return t('noChangesDetected')
    }
    
    // Validate name only if it was changed
    if (hasNameChange && !profile.value.name.trim()) {
        profileErrors.value.name = t('fullNameRequired')
        hasError = true
    }
    
    // Validate email only if it was changed
    if (hasEmailChange) {
        if (!profile.value.email.trim()) {
            profileErrors.value.email = t('emailRequired')
            hasError = true
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(profile.value.email)) {
            profileErrors.value.email = t('emailInvalid')
            hasError = true
        }
    }
    
    if (hasPhoneChange && (profile.value.phone || '').trim() &&
        !/^\+?[\d\-()]{7,15}$/.test(String(profile.value.phone).replace(/\s/g, ''))) {
        profileErrors.value.phone = t('phoneInvalid')
        hasError = true
    }

    return hasError ? t('pleaseFixErrorsBelowToContinue') : null
}

async function saveProfile() {
    const err = validateProfile()
    if (err) { showToast(err, err === t('noChangesDetected') ? 'info' : 'danger'); return }

    const userId = getUserId()
    if (!userId) {
        showToast(t('pleaseSignInFirst'), 'danger')
        return
    }

    loading.value.profile = true
    try {
        const fd = new FormData()
        
        // Only append fields that have been changed
        const hasNameChange = profile.value.name.trim() !== originalProfile.value.name
        const hasEmailChange = profile.value.email.trim() !== originalProfile.value.email
        const hasPhoneChange = (profile.value.phone || '').trim() !== (originalProfile.value.phone || '')
        const hasFileChange = profileFile.value !== null


        if (hasNameChange) {
            fd.append('name', profile.value.name.trim())
        }
        if (hasEmailChange) {
            fd.append('email', profile.value.email.trim())
        }
        if (hasPhoneChange) {
            fd.append('phone', profile.value.phone?.trim() || '')
        }
        if (hasFileChange && profileFile.value) {
            fd.append('profile_picture', profileFile.value)
        }

        const res = await userService.updateProfile(userId, fd)
        
        // Update original profile with new values after successful save
        if (res.user) {
            const mappedProfile = mapUserToProfile(res.user)
            originalProfile.value = {
                name: mappedProfile.name,
                email: mappedProfile.email,
                phone: mappedProfile.phone,
                profile_picture: mappedProfile.profile_picture,
            }
            const avatar = mappedProfile.profile_picture || profile.value.profile_picture
            Object.assign(profile.value, mappedProfile, { profile_picture: avatar })

            // Keep local user snapshot in sync so header/profile components refresh immediately.
            persistCurrentUser({
                ...res.user,
                profile_picture: res.user.avatar_url || res.user.profile_picture || res.user.img_url || null,
                avatar_url: res.user.avatar_url || userService.getAvatarUrl(res.user.profile_picture || res.user.img_url),
            })
        }
        
        profileFile.value = null
        avatarPreview.value = null
        showToast(t('profileUpdated'), 'success')
    } catch (e) {
        showToast(e.response?.data?.message || t('profileUpdateFailed'), 'danger')
    } finally {
        loading.value.profile = false
    }
}

// ─── Change password ──────────────────────────────────────────────────────
function validatePassword() {
    const p = passwordForm.value
    passwordErrors.value = { current_password: '', new_password: '', new_password_confirmation: '' }
    let hasError = false

    if (!p.current_password) {
        passwordErrors.value.current_password = t('currentPasswordRequired')
        hasError = true
    }
    // Same rule as the server: 8+ chars, upper & lower case, number, symbol.
    if (!p.new_password) {
        passwordErrors.value.new_password = t('passwordRequired')
        hasError = true
    } else if (
        p.new_password.length < 8 ||
        !/[A-Z]/.test(p.new_password) ||
        !/[a-z]/.test(p.new_password) ||
        !/[0-9]/.test(p.new_password) ||
        !/[^A-Za-z0-9]/.test(p.new_password)
    ) {
        passwordErrors.value.new_password = t('passwordRuleError')
        hasError = true
    }
    if (p.new_password !== p.new_password_confirmation) {
        passwordErrors.value.new_password_confirmation = t('passwordsDoNotMatch')
        hasError = true
    }
    return hasError ? t('pleaseFixErrorsBelowToContinue') : null
}

async function changePassword() {
    const err = validatePassword()
    if (err) { showToast(err, 'danger'); return }

    const userId = getUserId()
    if (!userId) {
        showToast(t('pleaseSignInFirst'), 'danger')
        return
    }

    loading.value.password = true
    try {
        await userService.changePassword(userId, {
            current_password: passwordForm.value.current_password,
            new_password: passwordForm.value.new_password,
            new_password_confirmation: passwordForm.value.new_password_confirmation,
        })
        showToast(t('passwordChanged'), 'success')
        passwordForm.value = { current_password: '', new_password: '', new_password_confirmation: '' }
    } catch (e) {
        showToast(e.response?.data?.message || t('passwordChangeFailed'), 'danger')
    } finally {
        loading.value.password = false
    }
}

const handleLogout = async () => {
    try {
        await userService.logout()
    } finally {
        router.push('/login')
    }
}

const handleBack = () => {
  if (window.history.length > 1) {
    router.back()
  } else {
    router.push('/view_shop')
  }
}

onMounted(fetchProfile)
</script>
<template>
    <MobileCustomerLayout :title="$t('navProfile')" :show-back="false">
    <div class="settings-page-root">
        <UserNavbar :show-fallback-message="false" @logout-request="handleLogout" />
        <!-- Back Button -->
        <div class="settings-back-bar">
            <button class="btn-back-top" type="button" @click="handleBack">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                <span>{{ $t('back') }}</span>
            </button>
        </div>
        <div :class="styles['page']">
        <section :class="styles['hero']">
            <div :class="styles['hero-stripes']">
                <span v-for="stripe in 5" :key="stripe" :class="styles['hero-stripe']"></span>
            </div>
            <div :class="styles['hero-content']">
            <div
                :class="[styles['hero-avatar'], loading.profile && styles['hero-avatar--loading']]"
                role="button"
                tabindex="0"
                @click="triggerFileInput"
                @keydown.enter="triggerFileInput"
                @keydown.space.prevent="triggerFileInput"
                :aria-busy="loading.profile"
                :aria-label="$t('changeProfilePhoto')"
            >
                <img v-if="avatarSrc" :src="avatarSrc" :class="styles['hero-avatar__img']" :alt="$t('profilePhoto')" />
                <span v-else :class="styles['hero-avatar__initials']">{{ initials }}</span>
                <div :class="styles['hero-avatar__overlay']">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="17 8 12 3 7 8" />
                        <line x1="12" y1="3" x2="12" y2="15" />
                    </svg>
                </div>
                <div v-if="loading.profile" :class="styles['hero-avatar__loader']">
                    <span :class="styles['hero-avatar__loader-dot']"></span>
                </div>
            </div>
                <div :class="styles['hero-text']">
                    <h1 :class="styles['hero-name']">{{ profile.name || $t('notSet') }}</h1>
                    <p v-if="heroRoleLabel" :class="styles['hero-role']">{{ heroRoleLabel }}</p>
                    <div v-if="heroLocationLabel || heroJoinedLabel" :class="styles['hero-meta']">
                        <span v-if="heroLocationLabel">{{ heroLocationLabel }}</span>
                        <span v-if="heroLocationLabel && heroJoinedLabel">•</span>
                        <span v-if="heroJoinedLabel">{{ heroJoinedLabel }}</span>
                    </div>
                </div>
            </div>
            <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/gif,image/webp"
                style="display:none" @change="handleFileChange" />
        </section>

        <div :class="styles['content-grid']">
            <div :class="styles['left-column']">
                <div :class="styles['info-card']">
                    <ul :class="styles['info-list']">
                        <li v-for="item in contactItems" :key="item.key">
                            <span :class="styles['info-label']">{{ item.label }}</span>
                            <span :class="styles['info-value']">{{ item.value || $t('notSet') }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div :class="styles['forms-grid']">
            <div :class="styles['form-card']">
                <div :class="styles['form-card__header']">
                    <div>
                        <p :class="styles['form-card__title']">{{ $t('personalInformation') }}</p>
                        <p :class="styles['form-card__sub']">{{ $t('updateYourContactDetails') }}</p>
                    </div>
                </div>
                <div :class="styles['form-card__content']">
                    <div :class="styles['field-group']">
                        <label :class="styles['field-label']">{{ $t('fullName2') }}</label>
                        <div :class="styles['input-wrap']">
                            <svg :class="styles['input-icon']" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                                <circle cx="12" cy="7" r="4" />
                            </svg>
                            <input v-model="profile.name" :class="[styles['input'], profileErrors.name && styles['input--error']]" type="text"
:placeholder="$t('fullName')" autocomplete="name" />
                        </div>
                        <p v-if="profileErrors.name" :class="styles['field-error']">{{ profileErrors.name }}</p>
                    </div>
                    <div :class="styles['field-group']">
                        <label :class="styles['field-label']">{{ $t('email') }}</label>
                        <div :class="styles['input-wrap']">
                            <svg :class="styles['input-icon']" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="20" height="16" x="2" y="4" rx="2" />
                                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                            </svg>
                            <input v-model="profile.email" :class="[styles['input'], profileErrors.email && styles['input--error']]" type="email"
:placeholder="$t('emailAddress')" autocomplete="email" />
                        </div>
                        <p v-if="profileErrors.email" :class="styles['field-error']">{{ profileErrors.email }}</p>
                    </div>
                    <div :class="styles['field-group']">

                        <label :class="styles['field-label']">{{ $t('phoneNumber3') }}</label>
                        <div :class="styles['input-wrap']">
                            <svg :class="styles['input-icon']" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path
                                    d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.77 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 8.91a16 16 0 0 0 5.91 5.91l.82-.91a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" />
                            </svg>
                            <input v-model="profile.phone" :class="[styles['input'], profileErrors.phone && styles['input--error']]" type="tel" placeholder="+855 12 345 678"
                                autocomplete="tel" />
                        </div>
                        <p v-if="profileErrors.phone" :class="styles['field-error']">{{ profileErrors.phone }}</p>
                    </div>
                </div>
                <button
                    :class="[styles['btn-primary'], loading.profile && styles['btn-primary--loading']]"
                    type="button"
                    :disabled="loading.profile"
                    @click="saveProfile"
                >
                    <svg v-if="!loading.profile" width="16" height="16" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12" />
                    </svg>
                    <span :class="styles['spinner']" v-if="loading.profile"></span>
                    {{ loading.profile ? $t('saving') : $t('saveChanges') }}
                </button>
            </div>
            <div :class="styles['form-card']">
                <div :class="styles['form-card__header']">
                    <div>
                        <p :class="styles['form-card__title']">{{ $t('changePassword') }}</p>
                        <p :class="styles['form-card__sub']">{{ $t('keepYourAccountSecureWithAStrongPassword') }}</p>
                    </div>
                </div>
                <div :class="styles['form-card__content']">
                    <div :class="styles['field-group']">
                        <label :class="[styles['field-label'], styles['field-label--danger']]">{{ $t('currentPassword') }}</label>
                        <div :class="styles['input-wrap']">
                            <svg :class="styles['input-icon']" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                            <input v-model="passwordForm.current_password" :class="[styles['input'], passwordErrors.current_password && styles['input--error']]"
                                :type="showPwd.current ? 'text' : 'password'" :placeholder="$t('currentPassword')"
                                autocomplete="current-password" />
                            <button :class="styles['eye-btn']" type="button" @click="showPwd.current = !showPwd.current"
                                :aria-label="showPwd.current ? $t('hidePassword') : $t('showPassword')">
                                <svg v-if="showPwd.current" width="17" height="17" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg v-else width="17" height="17" viewBox="0 0 24 24" fill="none"

                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path
                                        d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                                    <line x1="1" y1="1" x2="23" y2="23" />
                                </svg>
                            </button>
                        </div>
                        <p v-if="passwordErrors.current_password" :class="styles['field-error']">{{ passwordErrors.current_password }}</p>
                    </div>
                    <div :class="styles['field-group']">
                        <label :class="[styles['field-label'], styles['field-label--danger']]">{{ $t('newPassword') }}</label>
                        <div :class="styles['input-wrap']">
                            <svg :class="styles['input-icon']" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                            <input v-model="passwordForm.new_password" :class="styles['input']"
                                :type="showPwd.newPwd ? 'text' : 'password'" :placeholder="$t('newPassword')"
                                @blur="touched.newPassword = true" autocomplete="new-password" />
                            <button :class="styles['eye-btn']" type="button" @click="showPwd.newPwd = !showPwd.newPwd"
                                :aria-label="showPwd.newPwd ? $t('hidePassword') : $t('showPassword')">
                                <svg v-if="showPwd.newPwd" width="17" height="17" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg v-else width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path
                                        d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                                    <line x1="1" y1="1" x2="23" y2="23" />
                                </svg>
                            </button>
                        </div>
                        <div v-if="pwdStrength" :class="styles['strength']">
                            <div :class="styles['strength__bars']">
                                <span :class="[styles['strength__bar'], styles[`strength__bar--${pwdStrength.level}`]]"></span>
                                <span
                                    :class="[styles['strength__bar'], (pwdStrength.level === 'medium' || pwdStrength.level === 'strong') && styles[`strength__bar--${pwdStrength.level}`]]"></span>
                                <span
                                    :class="[styles['strength__bar'], pwdStrength.level === 'strong' && styles['strength__bar--strong']]"></span>
                            </div>
                            <span :class="[styles['strength__label'], styles[`strength__label--${pwdStrength.level}`]]">{{
                                pwdStrength.label }}</span>
                        </div>

                        <p :class="styles['field-hint']">{{ $t('min8CharsUppercaseLowercaseNumberSpecialCharacter') }}</p>
                        <p v-if="passwordErrors.new_password" :class="styles['field-error']">{{ passwordErrors.new_password }}</p>
                    </div>
                    <div :class="styles['field-group']">
                        <label :class="[styles['field-label'], styles['field-label--danger']]">{{ $t('confirmNewPassword') }}</label>
                        <div :class="styles['input-wrap']">
                            <svg :class="styles['input-icon']" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                            <input v-model="passwordForm.new_password_confirmation" :class="styles['input']"
                                :type="showPwd.confirm ? 'text' : 'password'" :placeholder="$t('confirmNewPassword')"
                                autocomplete="new-password" />
                            <button :class="styles['eye-btn']" type="button" @click="showPwd.confirm = !showPwd.confirm"
                                :aria-label="showPwd.confirm ? $t('hidePassword') : $t('showPassword')">
                                <svg v-if="showPwd.confirm" width="17" height="17" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                                <svg v-else width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path
                                        d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                                    <line x1="1" y1="1" x2="23" y2="23" />
                                </svg>
                            </button>
                        </div>
                        <p v-if="passwordErrors.new_password_confirmation" :class="styles['field-error']">{{ passwordErrors.new_password_confirmation }}</p>
                    </div>
                </div>
                <button :class="[styles['btn-primary'], loading.password && styles['btn-primary--loading']]" type="button"
                    :disabled="loading.password" @click="changePassword">
                    <span :class="styles['spinner']" v-if="loading.password"></span>
                    {{ loading.password ? $t('updating') : $t('updatePassword') }}
                </button>
            </div>
        </div>
    </div>
        <!-- Common Footer -->
        <CommonFooter />
    </div>
    </MobileCustomerLayout>
</template>
<style module>
/* ─── Page Layout ──────────────────────────────────────────── */
.page {
    max-width: 1280px;
    margin: 0 auto;
    padding: 20px 20px 72px;
    display: flex;
    flex-direction: column;
    gap: 32px;
}



.section-header__title {
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--color-text-primary);
}

.section-header__sub {
    font-size: 0.82rem;
    color: var(--color-text-secondary);
    margin-top: 3px;
}



/* ─── Avatar Row ───────────────────────────────────────────── */
.avatar-row {
    display: flex;
    align-items: center;
    gap: 18px;
    margin-bottom: 24px;
}


/* The avatar circle – fixed dimensions; image never changes its size */
.avatar {
    width: 72px;
    height: 72px;
    min-width: 72px;
    border-radius: 50%;
    background: var(--color-avatar-bg);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    font-weight: 700;
    color: var(--color-avatar-text);
    cursor: pointer;
    position: relative;
    overflow: hidden;
    position: relative;
    box-shadow: 0 15px 35px rgba(20, 22, 27, 0.15);
}

.hero-stripes {
    height: 128px;
    background: #1639b8;
    box-shadow: inset 0 -6px 0 #1639b8, inset 0 -12px 0 #ffd02e, inset 0 -18px 0 #1639b8, inset 0 -22px 0 #ffd02e;
}

.hero-content {
    background: #fff;
    display: flex;
    align-items: flex-start;
    gap: 24px;
    padding: 0 0 24px;
    border-bottom: 2px solid #14161b;
}

.hero-avatar {
    flex: none;
    width: 128px;
    height: 128px;
    margin-top: -48px;
    border-radius: 50%;
    background: #eef1f7;
    display: grid;
    place-items: center;
    font-size: 1.5rem;
    font-weight: 700;
    color: #14161b;
    position: relative;
    cursor: pointer;
    border: 4px solid #fff;
    overflow: hidden;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.hero-avatar:hover {
    border-color: #ffd02e;
}

.hero-avatar__img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
}

.hero-avatar__initials {
    letter-spacing: 0.3px;
}

.hero-avatar__overlay {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: rgba(22, 57, 184, 0.16);
    display: grid;
    place-items: center;
    opacity: 0;
    transition: opacity 0.2s;
    color: #1639b8;
}

.hero-avatar:hover .hero-avatar__overlay,
.hero-avatar:focus-visible .hero-avatar__overlay {
    opacity: 1;
}

.hero-avatar--loading {
    cursor: wait;
}

.hero-avatar__loader {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: rgba(20, 22, 27, 0.45);
    display: grid;
    place-items: center;
    z-index: 2;
}

.hero-avatar__loader-dot {
    width: 22px;
    height: 22px;
    border: 3px solid rgba(255, 255, 255, 0.65);
    border-top-color: transparent;
    border-radius: 50%;
    animation: spin 0.9s linear infinite;
}

.hero-text {
    flex: 1;
    min-width: 0;
    padding-top: 16px;
}

.hero-name {
    margin: 0;
    font-size: 1.75rem;
    font-weight: 700;
    color: #14161b;
}

.hero-role {
    margin: 0.1rem 0;
    font-size: 1rem;
    color: #4c505b;
    font-weight: 600;
}

.hero-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.9rem;
    color: #636874;
}



.status-btn {
    border: none;
    background: #1639b8;
    color: #fff;
    padding: 10px 18px;
    border-radius: 4px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    box-shadow: none;
}

.tab-nav {
    background: #fff;
    border-radius: 6px;
    padding: 10px;
    display: flex;
    gap: 10px;
    box-shadow: 0 10px 25px rgba(20, 22, 27, 0.08);
    flex-wrap: wrap;
}

.tab {
    border: none;
    background: transparent;
    padding: 10px 20px;
    border-radius: 4px;
    font-weight: 600;
    color: #4c505b;
    cursor: pointer;
}

.tab--active {
    background: #eef1fc;
    color: #4c505b;
}

.content-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 24px;
}

.left-column,
.right-column {
    display: flex;
    flex-direction: column;
    gap: 22px;
}

.info-card,
.activity-card {
    background: #fff;
    border-radius: 6px;
    padding: 20px;
    box-shadow: 0 12px 30px rgba(20, 22, 27, 0.08);
}

.card-header {
    margin-bottom: 16px;
}

.card-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: #14161b;
}

.card-subtitle {
    margin: 2px 0 0;
    font-size: 0.85rem;
    color: #636874;
}


.info-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    flex-flow: row wrap;
    gap: 12px 56px;
}

.info-list li {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.info-label {
    font-size: 0.78rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: #858a96;
}

.info-value {
    font-size: 1rem;
    color: #14161b;
    font-weight: 600;
}

.overview-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
}

.overview-item {
    background: #f7f7f9;
    border-radius: 6px;
    padding: 12px 14px;
}

.overview-value {
    margin: 0;
    font-size: 1.4rem;
    font-weight: 700;
    color: #14161b;
}

.overview-label {
    margin: 4px 0 0;
    font-size: 0.8rem;
    color: #636874;
}

.timeline {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.timeline-event {
    display: grid;
    grid-template-columns: auto 1fr auto;
    gap: 12px;
    align-items: center;
}

.timeline-dot {
    width: 14px;
    height: 14px;
    border-radius: 50%;
}

.timeline-content {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.timeline-title {
    margin: 0;
    font-weight: 600;
    color: #14161b;
}

.timeline-desc {
    margin: 0;
    font-size: 0.85rem;
    color: #636874;
}

.timeline-time {
    font-size: 0.75rem;
    color: #858a96;
}

.connections-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.connection-item {
    display: grid;
    grid-template-columns: auto 1fr auto;
    align-items: center;
    gap: 12px;
    padding: 10px 4px;
}

.connection-avatar {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: grid;
    place-items: center;
    font-weight: 600;
    color: #fff;
}

.connection-details {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.connection-name {
    font-weight: 600;
    color: #14161b;
}

.connection-info {
    font-size: 0.78rem;
    color: #636874;
}

.connection-action {
    border: none;
    background: #eef1fc;
    color: #4c505b;
    width: 36px;
    height: 36px;
    border-radius: 4px;
    display: grid;
    place-items: center;
    cursor: pointer;
}

.teams-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.team-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #d9dbe0;
}

.team-item:last-child {
    border-bottom: none;
}

.team-name {
    margin: 0;
    font-weight: 600;
    color: #14161b;
}

.team-members {
    margin: 2px 0 0;
    font-size: 0.78rem;
    color: #636874;
}

.badge {
    padding: 4px 10px;
    border-radius: 4px;
    font-size: 0.75rem;
    font-weight: 600;
}

.badge--developer {
    background: #eef1fc;
    color: #1639b8;
}

.badge--support {
    background: #dde3f9;
    color: #0f2a8f;
}

.badge--designer {
    background: #fce7f3;
    color: #be185d;
}

.badge--marketing {
    background: #fef3c7;
    color: #b45309;
}

.forms-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 24px;
}

.form-card {
    background: #fff;
    border-radius: 6px;
    padding: 28px;
    border: 1px solid #d9dbe0;
}

.form-card__header {
    margin-bottom: 18px;
}

.form-card__title {
    margin: 0;
    font-family: var(--font-serif);
    font-size: 1.35rem;
    font-weight: 400;
    color: #14161b;
}

.form-card__sub {
    margin: 4px 0 0;
    font-size: 0.85rem;
    color: #636874;
}

.form-card__content {
    display: flex;
    flex-direction: column;
}

.field-group {
    margin-bottom: 18px;
}

.field-label {
    display: block;
    font-size: 0.84rem;
    font-weight: 600;
    color: #4c505b;
    margin-bottom: 6px;
}

.field-label--danger {
    color: #3c4049;
}

.input-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    border-radius: 6px;
    padding: 10px 14px;
    background: #f7f7f9;
    border: 1px solid #d9dbe0;
}

.input-wrap:focus-within {
    border-color: #4c505b;
    box-shadow: 0 0 0 2px rgba(67, 56, 202, 0.15);
    background: #fff;
}


.input-icon {
    color: #858a96;
    flex-shrink: 0;
}

.input {
    flex: 1;
    border: none;
    outline: none;
    background: transparent;
    font-size: 0.95rem;
    color: #14161b;
}

.input::placeholder {
    color: #858a96;
}

.input--error {
    border-color: #dc2626 !important;
}

.field-error {
    color: #dc2626;
    font-size: 0.78rem;
    margin-top: 6px;
}

.field-hint {
    font-size: 0.78rem;
    color: #636874;
    margin-top: 6px;
}

.eye-btn {
    background: none;
    border: none;
    padding: 6px 0 6px 8px;
    color: #858a96;
    display: flex;
    align-items: center;
    cursor: pointer;
    flex-shrink: 0;
}

.eye-btn:hover {
    color: #14161b;
}

.strength {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
}

.strength__bars {
    display: flex;
    gap: 4px;
}

.strength__bar {
    width: 32px;
    height: 4px;
    border-radius: 99px;
    background: #d9dbe0;
}

.strength__bar--weak {
    background: #dc2626;
}

.strength__bar--medium {
    background: #d97706;
}

.strength__bar--strong {
    background: #16a34a;
}

.strength__label {
    font-size: 0.75rem;
    font-weight: 600;
}

.strength__label--weak {
    color: #dc2626;
}

.strength__label--medium {
    color: #d97706;
}

.strength__label--strong {
    color: #16a34a;
}

.btn-primary {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    justify-content: center;
    padding: 12px 20px;
    border-radius: 4px;
    background: #1639b8;
    color: #fff;
    font-weight: 600;
    border: none;
    cursor: pointer;
    box-shadow: none;
    transition: transform 0.15s ease;
}

.btn-primary:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    box-shadow: none;
}

.btn-primary--loading {
    pointer-events: none;
}

.spinner {
    width: 15px;
    height: 15px;
    border: 2px solid rgba(255, 255, 255, 0.4);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

.toast {
    position: fixed;
    bottom: 30px;
    right: 30px;
    background: #fff;
    padding: 14px 18px;
    border-radius: 6px;
    box-shadow: 0 25px 50px rgba(20, 22, 27, 0.25);
    display: flex;
    align-items: center;
    gap: 10px;
    border: 1px solid #d9dbe0;
    font-weight: 600;
    color: #14161b;
}

.toast--success {
    border-color: #16a34a;
    color: #16a34a;
}

.toast--danger {
    border-color: #dc2626;
    color: #b91c1c;
}

.toast--info {
    border-color: #c98a00;
    color: #a16207;
}

.toast__icon {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
}

.toast__msg {
    font-size: 0.9rem;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 960px) {
    .hero-content {
        flex-direction: column;
        align-items: flex-start;
        gap: 0;
    }
    .status-btn {
        align-self: stretch;
        justify-content: center;
    }
}
</style>

<style>
/* Back button bar */
.settings-back-bar {
  max-width: 1280px;
  margin: 0 auto;
  padding: 24px 20px 0;
}

.btn-back-top {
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

.btn-back-top:hover {
  background: #f7f7f9;
  color: #1639b8;
  transform: translateX(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.btn-back-top i {
  font-size: 0.85rem;
}

.slide-right-enter-active {
    animation: slideInRight 0.35s ease;
}

.slide-right-leave-active {
    animation: slideOutRight 0.3s ease forwards;
}

@keyframes slideInRight {
    from {
        opacity: 0;
        transform: translateX(40px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes slideOutRight {
    from {
        opacity: 1;
        transform: translateX(0);
    }
    to {
        opacity: 0;
        transform: translateX(40px);
    }
}
</style>
