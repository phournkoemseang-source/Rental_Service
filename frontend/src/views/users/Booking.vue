<template>
  <MobileCustomerLayout :title="$t('checkout')" :show-back="true">
  <div class="booking-checkout-page">
    <UserNavbar :show-back-button="false" :show-fallback-message="false" />

    <div class="page-container">
      <!-- Back Button -->
      <div class="booking-back-bar">
        <button class="btn-back-top" type="button" @click="goToShop">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          <span>{{ $t('back') }}</span>
        </button>
      </div>

      <div class="page-heading-row">
        <div class="title-block">
          <h1>{{ $t('checkout') }}</h1>
        </div>
      </div>

      <!-- Where the customer is in the booking -->
      <ol class="checkout-steps" :aria-label="$t('checkout')">
        <li class="is-done">
          <span class="checkout-steps__dot"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
          <span>{{ $t('checkoutStepVehicle') }}</span>
        </li>
        <li :class="confirmed ? 'is-done' : 'is-current'" :aria-current="confirmed ? undefined : 'step'">
          <span class="checkout-steps__dot">
            <i v-if="confirmed" class="fa-solid fa-check" aria-hidden="true"></i>
            <template v-else>2</template>
          </span>
          <span>{{ $t('checkoutStepPay') }}</span>
        </li>
        <li :class="{ 'is-current': confirmed }">
          <span class="checkout-steps__dot">3</span>
          <span>{{ $t('checkoutStepDone') }}</span>
        </li>
      </ol>

      <p v-if="isLoading" class="page-subtitle">{{ $t('loadingVehicleDetails') }}</p>

      <div v-else-if="loadingError" class="checkout-state card">
        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
        <p>{{ loadingError }}</p>
        <div class="checkout-state__actions">
          <button type="button" class="btn-book btn-book--inline" @click="loadVehicleDetail">{{ $t('retry') }}</button>
          <button type="button" class="btn-back-top" @click="goToShop">{{ $t('goBack') }}</button>
        </div>
      </div>

      <template v-else-if="vehicle">
        <p class="page-subtitle">
          {{ $t('completeBookingFor', { name: rental.title }) }}
        </p>

        <div class="card checkout-card-single">
          <!-- Vehicle Summary -->
          <div class="vehicle-summary-row">
            <div class="vehicle-thumb">
              <img :src="vehicleImage" :alt="rental.title" @error="onImageError" />
              <span v-if="vehicleTag" class="vehicle-tag-sm">{{ vehicleTag }}</span>
            </div>
            <div class="vehicle-info">
              <h2 class="item-title">{{ rental.title }}</h2>
              <p v-if="shop?.name" class="item-location">{{ shop.name }}</p>
              <p v-if="rental.location" class="item-location">{{ rental.location }}</p>
              <div class="vehicle-meta">
                <template v-if="rental.riders">
                  <span>{{ rental.riders }}</span>
                  <span class="meta-dot">·</span>
                </template>
                <span>${{ rental.dailyRate.toFixed(2) }}{{ $t('perDayShort') }}</span>
              </div>
            </div>
          </div>

          <!-- Promo Code -->
          <div class="section-block">
            <div class="promo-input-group">
              <input type="text" :placeholder="$t('promoCode')" :aria-label="$t('promoCode')" v-model="promoCode" />
              <button class="btn-promo" type="button" @click="applyPromoCode">
                {{ appliedCoupon && promoCode === appliedCoupon.code ? $t('applied') : $t('apply') }}
              </button>
            </div>
            <p v-if="promoFeedback" :class="['promo-feedback', `promo-feedback--${promoFeedbackType}`]">
              {{ promoFeedback }}
            </p>
            <p v-if="appliedCoupon && couponDiscount === 0 && couponMinimum > 0" class="promo-feedback promo-feedback--error">
              {{ $t('couponMinimumNotMet', { amount: couponMinimum.toFixed(2) }) }}
            </p>
          </div>

          <hr class="section-divider" />

          <!-- Contact & Dates -->
          <div class="section-block">
            <div class="form-row">
              <label for="checkout-phone">{{ $t('phoneNumber3') }}<span class="required">*</span></label>
              <input
                id="checkout-phone"
                type="tel"
                v-model="customerPhone"
                placeholder="+855 12 345 678"
                autocomplete="tel"
                :aria-invalid="phoneError ? 'true' : 'false'"
                @input="phoneError = ''"
                required
              />
              <p v-if="phoneError" class="date-error field-error">{{ phoneError }}</p>
            </div>
            <label class="save-phone-check">
              <input type="checkbox" v-model="savePhoneToProfile" />
              <span class="check-box"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
              <span>{{ $t('saveToMyProfile') }}</span>
            </label>

            <div class="date-row">
              <div class="form-row date-field">
                <label for="checkout-start">{{ $t('pickUp') }}</label>
                <input id="checkout-start" type="date" v-model="rental.startDate" :min="minDate" @change="validateDates" required />
              </div>
              <span class="date-arrow" aria-hidden="true">→</span>
              <div class="form-row date-field">
                <label for="checkout-end">{{ $t('dropOff') }}</label>
                <input id="checkout-end" type="date" v-model="rental.endDate" :min="minEndDate" @change="validateDates" required />
              </div>
            </div>
            <p class="date-error" v-if="dateError">{{ dateError }}</p>
          </div>

          <hr class="section-divider" />

          <!-- Pricing -->
          <div class="section-block">
            <div class="pricing-rows">
              <div class="price-row">
                <span>{{ $t('dailyRate') }} × {{ $t('dayCount', rentalDays) }}</span>
                <span>${{ subtotal.toFixed(2) }}</span>
              </div>
              <div v-if="vehicleInsurance > 0" class="insurance-toggle">
                <label class="insurance-check">
                  <input type="checkbox" v-model="includeInsurance" />
                  <span class="check-box"><i class="fa-solid fa-check" aria-hidden="true"></i></span>
                  {{ $t('insurancePerBooking') }}
                </label>
                <span>${{ insuranceAmount.toFixed(2) }}</span>
              </div>
              <div v-if="taxesAmount > 0" class="price-row">
                <span>{{ $t('taxesFee') }}</span>
                <span>${{ taxesAmount.toFixed(2) }}</span>
              </div>
              <div v-if="appliedCoupon && couponDiscount > 0" class="price-row coupon-row">
                <span>{{ $t('coupon') }} ({{ appliedCoupon.code }})</span>
                <span class="discount-amount">-${{ couponDiscount.toFixed(2) }}</span>
              </div>
            </div>
            <div class="total-row">
              <span>{{ $t('total3') }}</span>
              <span class="total-amount">${{ totalAmount.toFixed(2) }}</span>
            </div>
          </div>

          <hr class="section-divider" />

          <!-- Payment Method -->
          <div class="section-block">
            <div
              v-if="shopQrUrl"
              class="payment-tabs-single segmented"
              role="tablist"
              :aria-label="$t('paymentMethod')"
            >
              <button class="tab segmented__btn" :class="{ active: method === 'qr' }" type="button" role="tab" :aria-selected="method === 'qr'" @click="method = 'qr'">{{ $t('payAbaKhqr') }}</button>
              <button class="tab segmented__btn" :class="{ active: method === 'later' }" type="button" role="tab" :aria-selected="method === 'later'" @click="method = 'later'">{{ $t('payAtPickup') }}</button>
            </div>

            <!-- QR (the shop's own payment QR) -->
            <div v-if="method === 'qr' && shopQrUrl" class="qr-section">
              <div class="qr-display">
                <img :src="shopQrUrl" :alt="$t('shopPaymentQrAlt', { shop: shop?.name || '' })" class="qr-img qr-img--shop" />
              </div>
              <p class="qr-amount">{{ $t('amountToPay') }}: <strong>${{ totalAmount.toFixed(2) }}</strong></p>
              <p class="info-text">{{ $t('qrPayInstructions') }}</p>
            </div>

            <!-- Pay at shop -->
            <div v-else class="later-info">
              <p v-if="!shopQrUrl" class="info-text">{{ $t('shopHasNoQr') }}</p>
              <p v-else class="info-text">{{ $t('payDirectlyAtTheShopWhenYouPickUpYourVehicle') }}</p>
            </div>

            <p v-if="submitError" class="date-error submit-error" role="alert">{{ submitError }}</p>

            <button type="button" class="btn-book" :disabled="!isFormValid || isSubmittingPayment" @click="handlePayment">
              {{ isSubmittingPayment ? $t('bookingInProgress') : $t('confirmBooking') }}
            </button>
          </div>
        </div>
      </template>
    </div>

    <div
      v-if="showSuccessModal && confirmed"
      class="success-modal-overlay"
      @click="goToMyBookings"
    >
      <div class="success-modal receipt-modal" role="dialog" aria-modal="true" @click.stop>
        <div class="simple-success-header">
          <div class="success-check-icon">
            <i class="fas fa-check-circle" aria-hidden="true"></i>
          </div>
          <h2 class="success-title">{{ $t('bookingRequestSent') }}</h2>
          <p class="success-note">
            {{ confirmed.method === 'qr' ? $t('bookingSuccessQrNote') : $t('bookingSuccessLaterNote') }}
          </p>
        </div>

        <div class="receipt-preview-container">
          <ReceiptCard v-bind="receiptProps" />
        </div>

        <!-- Hidden wrapper for printing -->
        <div id="receipt-wrapper" style="display: none;">
          <ReceiptCard v-bind="receiptProps" />
        </div>

        <div class="modal-actions">
          <button class="btn-download" type="button" @click="downloadReceipt">
            <i class="fas fa-download" aria-hidden="true"></i>{{ $t('downloadReceipt') }}</button>
          <button class="btn-close" type="button" @click="goToMyBookings">{{ $t('viewMyBookings') }}</button>
        </div>
      </div>
    </div>
    <CommonFooter />
  </div>
  </MobileCustomerLayout>
</template>


<script setup>
import { localDate, term } from '@/utils/localize'
import { computed, ref, watch } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useI18n } from "vue-i18n";
import api, { couponApi, shopApi } from "@/services/api";
import { userService } from "../../services/database.js";
import { useToast } from "@/composables/useToast";
import CommonFooter from '../../components/CommonFooter.vue';
import UserNavbar from '@/components/UserNavbar.vue';
import ReceiptCard from '@/components/ReceiptCard.vue';
import MobileCustomerLayout from '@/components/MobileCustomerLayout.vue';
import "../../assets/user/booking.css";

const router = useRouter();
const route = useRoute();
const { t, locale } = useI18n();
const toast = useToast();

const goToShop = () => {
  if (window.history.length > 1) {
    router.back()
  } else {
    router.push('/view_shop')
  }
}

// ── Helpers ─────────────────────────────────────────────────────────────

// Local (Cambodia) calendar date as YYYY-MM-DD; toISOString() would shift to UTC.
const toLocalYmd = (date) => {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, "0");
  const d = String(date.getDate()).padStart(2, "0");
  return `${y}-${m}-${d}`;
};
const parseYmd = (value) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ""))) return null;
  const [y, m, d] = String(value).split("-").map(Number);
  const date = new Date(y, m - 1, d);
  return Number.isNaN(date.getTime()) ? null : date;
};
const addDays = (ymd, days) => {
  const date = parseYmd(ymd) || new Date();
  date.setDate(date.getDate() + days);
  return toLocalYmd(date);
};
const firstQuery = (value) => (Array.isArray(value) ? value[0] : value);

const PLACEHOLDER_IMAGE =
  "data:image/svg+xml;utf8," +
  encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300"><rect width="400" height="300" fill="#f1f2f4"/><g fill="none" stroke="#858a96" stroke-width="10" stroke-linecap="round" stroke-linejoin="round"><circle cx="130" cy="190" r="38"/><circle cx="270" cy="190" r="38"/><path d="M130 190l45-70h50l45 70M175 120h-25M225 120l20-25h25"/></g></svg>'
  );

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || `${window.location.origin}/api`;
const API_ROOT = API_BASE_URL.replace(/\/api\/?$/, "");

const resolveStorageUrl = (value) => {
  const raw = String(value || "").trim();
  if (!raw) return "";
  if (/^(https?:\/\/|data:|blob:)/i.test(raw)) return raw;
  const normalized = raw.replace(/^\/+/, "");
  if (normalized.startsWith("storage/")) return `${API_ROOT}/${normalized}`;
  return `${API_ROOT}/storage/${normalized}`;
};

const getVehicleName = (item) =>
  item ? item.name || [item.brand, item.model].filter(Boolean).join(" ") : "";

const getVehicleImage = (item) => {
  if (item?.image_url_full) return item.image_url_full;
  if (Array.isArray(item?.photo_urls) && item.photo_urls.length > 0) {
    return resolveStorageUrl(item.photo_urls[0]);
  }
  return resolveStorageUrl(item?.image_url) || PLACEHOLDER_IMAGE;
};

const onImageError = (event) => {
  if (event?.target && event.target.src !== PLACEHOLDER_IMAGE) {
    event.target.src = PLACEHOLDER_IMAGE;
  }
};

const stripMapLinks = (value) => {
  if (!value) return "";
  return String(value)
    .replace(/https?:\/\/maps\.app\.goo\.gl\/\S+/gi, "")
    .replace(/https?:\/\/(www\.)?google\.com\/maps\/\S+/gi, "")
    .replace(/\s{2,}/g, " ")
    .trim();
};

// ── State ───────────────────────────────────────────────────────────────

const vehicle = ref(null);
const shop = ref(null);
const isLoading = ref(false);
const loadingError = ref("");

const vehicleId = computed(() => {
  const value = Number(route.params.id);
  return Number.isFinite(value) && value > 0 ? value : null;
});

const method = ref("later");
const promoCode = ref("");
const appliedCoupon = ref(null);
const promoFeedback = ref("");
const promoFeedbackType = ref("success");
const showSuccessModal = ref(false);
const isSubmittingPayment = ref(false);
const dateError = ref("");
const phoneError = ref("");
const submitError = ref("");
const customerPhone = ref("");
const savePhoneToProfile = ref(false);
const includeInsurance = ref(false);
const confirmed = ref(null);

const rental = ref({
  title: "",
  location: "",
  startDate: "",
  endDate: "",
  riders: "",
  dailyRate: 0,
});

const vehicleTag = computed(() => (vehicle.value?.type ? term(String(vehicle.value.type).toUpperCase()) : ""));
const vehicleImage = computed(() => getVehicleImage(vehicle.value));

// The shop's own payment QR (uploaded by the owner in Settings), or "" if none.
const shopQrUrl = computed(() => {
  const s = shop.value;
  if (!s) return "";
  return s.qr_img_url_full || resolveStorageUrl(s.qr_img_url) || "";
});

watch(shopQrUrl, (url) => {
  method.value = url ? "qr" : "later";
}, { immediate: true });

// ── Loading ─────────────────────────────────────────────────────────────

const loadVehicleDetail = async () => {
  if (!vehicleId.value) {
    loadingError.value = t("vehicleNotFound");
    return;
  }

  isLoading.value = true;
  loadingError.value = "";

  try {
    const resp = await api.get(`/vehicles/${vehicleId.value}`);
    const found = resp?.data?.data || resp?.data || null;
    if (!found || !found.id) {
      loadingError.value = t("vehicleNotFound");
      return;
    }

    vehicle.value = found;

    const shopId = Number(found.shop_id ?? found.shop?.id);
    if (shopId) {
      try {
        const shopResp = await shopApi.getById(shopId);
        shop.value = shopResp?.data?.data || shopResp?.data || null;
      } catch {
        shop.value = found.shop || null;
      }
    }

    rental.value.title = getVehicleName(found) || t("vehicle2");
    rental.value.location = stripMapLinks(shop.value?.address || "");
    rental.value.dailyRate = Number(found.price_per_day ?? found.price ?? 0);
    if (!rental.value.riders && found.rider_details) {
      rental.value.riders = String(found.rider_details);
    }
  } catch (error) {
    const status = error?.response?.status;
    if (status === 404) {
      loadingError.value = t("vehicleNotFound");
    } else if (status === 401) {
      loadingError.value = t("loginRequiredToBook");
    } else if (!error?.response) {
      loadingError.value = t("errorNetwork");
    } else {
      loadingError.value = t("checkoutLoadError");
    }
  } finally {
    isLoading.value = false;
  }
};

// ── Route defaults (dates / insurance / coupon from the vehicle page) ─────

const minDate = computed(() => toLocalYmd(new Date()));
const minEndDate = computed(() => addDays(rental.value.startDate || minDate.value, 1));

const initDates = () => {
  const today = minDate.value;
  const qStart = firstQuery(route.query.startDate);
  const qEnd = firstQuery(route.query.endDate);
  const start = parseYmd(qStart);
  const end = parseYmd(qEnd);
  const todayDate = parseYmd(today);

  if (start && end && start >= todayDate && end > start) {
    rental.value.startDate = qStart;
    rental.value.endDate = qEnd;
  } else {
    rental.value.startDate = today;
    rental.value.endDate = addDays(today, 1);
  }
};

const applyRouteDefaults = () => {
  const includeRaw = String(firstQuery(route.query.includeInsurance) ?? "").toLowerCase();
  if (["1", "true", "yes", "on"].includes(includeRaw)) includeInsurance.value = true;
  if (["0", "false", "no", "off"].includes(includeRaw)) includeInsurance.value = false;

  const riders = firstQuery(route.query.riderDetails);
  if (riders && String(riders).trim()) {
    rental.value.riders = String(riders).trim();
  }

  const couponCode = firstQuery(route.query.coupon_code);
  if (couponCode) {
    promoCode.value = String(couponCode);
  }
};

const loadCouponFromRoute = async () => {
  const couponId = Number(firstQuery(route.query.coupon_id));
  if (!couponId) return;

  try {
    const response = await api.get(`/coupons/${couponId}`);
    appliedCoupon.value = response?.data?.data || response?.data || null;
    if (appliedCoupon.value?.code) {
      promoCode.value = appliedCoupon.value.code;
      showPromoFeedback(t("couponApplied", { code: appliedCoupon.value.code }), "success");
    }
  } catch {
    appliedCoupon.value = null;
    promoFeedback.value = "";
  }
};

// ── Pricing (mirrors the server: flat insurance & taxes, coupon on subtotal) ─

const rentalDays = computed(() => {
  const start = parseYmd(rental.value.startDate);
  const end = parseYmd(rental.value.endDate);
  if (!start || !end) return 0;
  const days = Math.round((end.getTime() - start.getTime()) / 86400000);
  return days > 0 ? days : 0;
});

const vehicleInsurance = computed(() => Number(vehicle.value?.insurance_fee ?? 0) || 0);
const insuranceAmount = computed(() => (includeInsurance.value && vehicleInsurance.value > 0 ? vehicleInsurance.value : 0));
const taxesAmount = computed(() => Number(vehicle.value?.taxes_fee ?? 0) || 0);
const subtotal = computed(() => Math.max(1, rentalDays.value) * rental.value.dailyRate);
const couponMinimum = computed(() => Number(appliedCoupon.value?.minimum_amount || 0));

const couponDiscount = computed(() => {
  const coupon = appliedCoupon.value;
  if (!coupon) return 0;
  if (couponMinimum.value > 0 && subtotal.value < couponMinimum.value) return 0;
  if (coupon.discount_percent !== null && coupon.discount_percent !== undefined) {
    return subtotal.value * (Number(coupon.discount_percent) / 100);
  }
  if (coupon.discount_amount !== null && coupon.discount_amount !== undefined) {
    return Number(coupon.discount_amount);
  }
  return 0;
});

const totalAmount = computed(() =>
  Math.max(0, subtotal.value + insuranceAmount.value + taxesAmount.value - couponDiscount.value)
);

const isFormValid = computed(() =>
  !!vehicle.value && !!rental.value.startDate && !!rental.value.endDate && rentalDays.value > 0 && !dateError.value
);

// ── Coupons ─────────────────────────────────────────────────────────────

const showPromoFeedback = (message, type = "success") => {
  promoFeedback.value = message;
  promoFeedbackType.value = type;
};

const formatBackendValidationError = (error) => {
  const errors = error?.response?.data?.errors;
  if (errors && typeof errors === "object") {
    for (const key of Object.keys(errors)) {
      const entry = errors[key];
      if (Array.isArray(entry)) {
        const first = entry.find((item) => typeof item === "string" && item.trim());
        if (first) return first;
      } else if (typeof entry === "string" && entry.trim()) {
        return entry;
      }
    }
  }
  return null;
};

const applyPromoCode = async () => {
  const code = String(promoCode.value || "").trim().toUpperCase();

  if (!code) {
    appliedCoupon.value = null;
    showPromoFeedback(t("enterCouponCode"), "error");
    return;
  }

  try {
    const shopId = vehicle.value?.shop_id ?? vehicle.value?.shop?.id ?? null;
    const validation = await couponApi.validate(code, subtotal.value, shopId);
    const payload = validation?.data || {};

    if (!payload.valid || !payload.coupon) {
      appliedCoupon.value = null;
      showPromoFeedback(payload?.message || t("couponNotFound"), "error");
      return;
    }

    appliedCoupon.value = payload.coupon;
    promoCode.value = payload.coupon.code || code;
    showPromoFeedback(t("couponApplied", { code: promoCode.value }), "success");
  } catch (error) {
    appliedCoupon.value = null;
    showPromoFeedback(
      formatBackendValidationError(error) || error?.response?.data?.message || t("couponApplyFailed"),
      "error"
    );
  }
};

// ── Validation ──────────────────────────────────────────────────────────

const validateDates = () => {
  dateError.value = "";
  submitError.value = "";

  const start = parseYmd(rental.value.startDate);
  const end = parseYmd(rental.value.endDate);
  if (!start || !end) {
    dateError.value = t("selectBothDates");
    return;
  }
  if (rental.value.startDate < minDate.value) {
    dateError.value = t("pickupInPast");
    return;
  }
  if (end <= start) {
    dateError.value = t("dropoffAfterPickup");
  }
};

const validatePhone = () => {
  const value = String(customerPhone.value || "").trim();
  if (!value) {
    phoneError.value = t("phoneRequired");
  } else if (!/^\+?[\d\-()]{7,15}$/.test(value.replace(/\s/g, ""))) {
    phoneError.value = t("phoneInvalid");
  } else {
    phoneError.value = "";
  }
  return !phoneError.value;
};

// ── Submit ──────────────────────────────────────────────────────────────

const formatShortDate = (ymd) => {
  const date = parseYmd(ymd);
  if (!date) return ymd || "";
  return localDate(date, { month: "short", day: "numeric" });
};

const createBooking = async () => {
  const currentUser = userService.getCurrentUser();
  if (!currentUser?.id) {
    return { success: false, message: t("loginRequiredToBook") };
  }

  // Prices are recomputed by the server; insurance_fee > 0 only signals "customer opted in".
  const payload = {
    user_id: currentUser.id,
    vehicle_id: vehicleId.value,
    shop_id: Number(vehicle.value?.shop_id ?? vehicle.value?.shop?.id) || null,
    coupon_id: couponDiscount.value > 0 ? appliedCoupon.value?.id || null : null,
    start_date: rental.value.startDate,
    total_days: rentalDays.value,
    total_price: totalAmount.value,
    status: "pending",
    deposit_amount: 0,
    deposit_status: "unpaid",
    phone_number: String(customerPhone.value).trim(),
    daily_rate: rental.value.dailyRate,
    insurance_fee: insuranceAmount.value,
    taxes_fee: taxesAmount.value,
  };
  if (rental.value.riders) payload.rider_details = rental.value.riders;

  try {
    const response = await api.post("/bookings", payload);
    const record = response?.data?.data || response?.data || {};
    const bookingCode = record.booking_code || (record.id ? `#${record.id}` : "");
    const serverTotal = Number(record.total_price ?? totalAmount.value);

    try {
      await api.post("/payments", {
        booking_id: record.id,
        transaction_id: record.booking_code || `BOOKING-${record.id}`,
        amount: serverTotal,
        payment_method: method.value,
        payment_status: "pending",
        paid_at: null,
      });
    } catch {
      // The booking exists; the shop can still record the payment later.
    }

    return { success: true, record, bookingCode, serverTotal };
  } catch (error) {
    const status = error?.response?.status;
    let message =
      formatBackendValidationError(error) ||
      error?.response?.data?.message ||
      "";
    if (!error?.response) message = t("errorNetwork");
    else if (status >= 500 || !message) message = t("bookingFailed");
    return { success: false, message };
  }
};

const handlePayment = async () => {
  if (isSubmittingPayment.value) return;
  submitError.value = "";

  validateDates();
  const phoneOk = validatePhone();

  if (dateError.value || !isFormValid.value) {
    toast.error(dateError.value || t("selectValidDates"));
    return;
  }
  if (!phoneOk) {
    toast.error(phoneError.value);
    document.getElementById("checkout-phone")?.focus();
    return;
  }

  isSubmittingPayment.value = true;
  try {
    const result = await createBooking();

    if (!result.success) {
      submitError.value = result.message;
      toast.error(result.message);
      return;
    }

    const record = result.record || {};
    const days = Number(record.total_days || rentalDays.value);
    const dailyRate = Number(record.daily_rate ?? rental.value.dailyRate);
    const insurance = Number(record.insurance_fee ?? insuranceAmount.value);
    const taxes = Number(record.taxes_fee ?? taxesAmount.value);
    const recordSubtotal = dailyRate * days;
    const discount = Math.max(0, recordSubtotal + insurance + taxes - result.serverTotal);

    confirmed.value = {
      id: record.id,
      code: result.bookingCode,
      method: method.value,
      total: result.serverTotal,
      subtotal: recordSubtotal,
      insurance,
      taxes,
      discount,
      dailyRate,
      days,
      period: `${formatShortDate(rental.value.startDate)} → ${formatShortDate(rental.value.endDate)}`,
      createdAt: localDate(new Date(), {
        year: "numeric", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit",
      }),
    };
    showSuccessModal.value = true;

    if (savePhoneToProfile.value && customerPhone.value) {
      try {
        const currentUser = userService.getCurrentUser();
        if (currentUser?.id) {
          await api.put(`/users/${currentUser.id}`, { phone: String(customerPhone.value).trim() });
          localStorage.setItem("user", JSON.stringify({ ...currentUser, phone: String(customerPhone.value).trim() }));
          window.dispatchEvent(new Event("user-updated"));
        }
      } catch {
        toast.warning(t("phoneNotSavedToProfile"));
      }
    }
  } finally {
    isSubmittingPayment.value = false;
  }
};

const receiptProps = computed(() => {
  const c = confirmed.value || {};
  return {
    bookingId: c.code || "",
    totalAmount: Number(c.total || 0),
    subtotal: Number(c.subtotal || 0),
    insurance: Number(c.insurance || 0),
    taxes: Number(c.taxes || 0),
    discount: Number(c.discount || 0),
    dailyRate: Number(c.dailyRate || 0),
    totalDays: Number(c.days || 1),
    dateTime: c.createdAt || "",
    ownerName: shop.value?.owner?.name || "",
    customerPhone: String(customerPhone.value || ""),
    vehicleName: rental.value.title,
    plateNumber: vehicle.value?.plate_number || "",
    address: rental.value.location || shop.value?.name || "",
    rentalPeriod: c.period || "",
    paymentMethod: c.method || "later",
    paymentStatus: "pending",
  };
});

const goToMyBookings = () => {
  const id = confirmed.value?.id;
  showSuccessModal.value = false;
  router.replace(id ? { name: "my-bookings", query: { booking: String(id) } } : { name: "my-bookings" });
};

// ── Receipt PDF ─────────────────────────────────────────────────────────

const loadExternalScript = (src) =>
  new Promise((resolve, reject) => {
    const existing = document.querySelector(`script[src="${src}"]`);
    if (existing) return resolve();
    const s = document.createElement("script");
    s.src = src;
    s.onload = () => resolve();
    s.onerror = (e) => reject(e);
    document.head.appendChild(s);
  });

const renderReceiptToPdf = async (filename) => {
  try {
    await loadExternalScript("https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js");
    await loadExternalScript("https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js");

    const html2canvas = window.html2canvas;
    const jspdfModule = window.jspdf;
    const jsPDF = jspdfModule?.jsPDF || jspdfModule?.default?.jsPDF || jspdfModule?.default || null;
    if (!html2canvas || !jsPDF) throw new Error("PDF libraries not available");

    const el = document.getElementById("receipt-wrapper");
    if (!el) throw new Error("Receipt element not found");

    const originalDisplay = el.style.display;
    el.style.display = "block";
    try {
      const canvas = await html2canvas(el, { scale: 2, useCORS: true });
      if (canvas.width <= 0 || canvas.height <= 0) throw new Error("Invalid canvas dimensions");
      const imgData = canvas.toDataURL("image/jpeg", 0.95);
      const widthInPts = canvas.width * 0.75;
      const heightInPts = canvas.height * 0.75;
      const pdf = new jsPDF({ unit: "pt", format: [widthInPts, heightInPts] });
      pdf.addImage(imgData, "JPEG", 0, 0, widthInPts, heightInPts);
      pdf.save(filename);
      return true;
    } finally {
      el.style.display = originalDisplay;
    }
  } catch {
    return false;
  }
};

const downloadReceipt = async () => {
  const code = String(confirmed.value?.code || Date.now()).replace(/[^\w-]/g, "");
  const ok = await renderReceiptToPdf(`receipt_${code}.pdf`);
  if (!ok) {
    toast.error(t("receiptDownloadFailed"));
  }
};

// ── Init ────────────────────────────────────────────────────────────────

initDates();
applyRouteDefaults();

const currentUser = userService.getCurrentUser();
if (currentUser?.phone) {
  customerPhone.value = currentUser.phone;
}

watch(vehicleId, () => {
  loadVehicleDetail();
}, { immediate: true });

watch(
  () => [route.query.includeInsurance, route.query.riderDetails, route.query.coupon_code],
  applyRouteDefaults
);

watch(() => route.query.coupon_id, loadCouponFromRoute, { immediate: true });

// Changing dates or insurance clears a stale server error.
watch(() => [rental.value.startDate, rental.value.endDate], () => {
  submitError.value = "";
});
</script>

<style scoped>
.checkout-steps {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 4px 0 18px;
  padding: 0;
  list-style: none;
  counter-reset: none;
}

.checkout-steps li {
  display: flex;
  flex: 1;
  align-items: center;
  gap: 8px;
  min-width: 0;
  font-size: 0.85rem;
  font-weight: 600;
  color: #858a96;
}

.checkout-steps li:not(:last-child)::after {
  content: '';
  flex: 1;
  height: 2px;
  min-width: 12px;
  border-radius: 2px;
  background: #d9dbe0;
}

.checkout-steps li.is-done:not(:last-child)::after {
  background: #1639b8;
}

.checkout-steps__dot {
  display: grid;
  flex: none;
  place-items: center;
  width: 28px;
  height: 28px;
  font-size: 0.8rem;
  font-weight: 800;
  color: #858a96;
  border: 2px solid #d9dbe0;
  border-radius: 50%;
  background: #fff;
}

.checkout-steps li.is-done,
.checkout-steps li.is-current {
  color: #14161b;
}

.checkout-steps li.is-done .checkout-steps__dot {
  color: #fff;
  border-color: #1639b8;
  background: #1639b8;
}

.checkout-steps li.is-current .checkout-steps__dot {
  color: #1639b8;
  border-color: #1639b8;
  box-shadow: 0 0 0 4px #dde3f9;
}

@media (max-width: 480px) {
  .checkout-steps li > span:last-child {
    display: none;
  }

  .checkout-steps li.is-current {
    flex: none;
  }

  .checkout-steps li.is-current > span:last-child {
    display: inline;
    white-space: nowrap;
  }

  .date-row {
    flex-direction: column;
    align-items: stretch;
    gap: 14px;
  }

  .date-arrow {
    display: none;
  }
}

/* The phone header already has a back button. */
@media (max-width: 767px) {
  .booking-back-bar {
    display: none;
  }
}

.checkout-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: 32px 20px;
  text-align: center;
  color: #3c4049;
}

.checkout-state > i {
  font-size: 2rem;
  color: #dc2626;
}

.checkout-state__actions {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  justify-content: center;
}

.btn-book--inline {
  width: auto;
  padding: 0 24px;
}

.field-error {
  margin-top: 6px;
}

.submit-error {
  margin: 0 0 12px;
}

.qr-img--shop {
  width: 220px;
  height: auto;
  max-height: 320px;
  object-fit: contain;
}

.qr-amount {
  margin: 0 0 10px;
  color: #3c4049;
  font-size: 0.95rem;
}

.qr-amount strong {
  color: #14161b;
}

.success-note {
  margin: 6px auto 0;
  max-width: 380px;
  color: #4c505b;
  font-size: 0.92rem;
  line-height: 1.5;
  text-align: center;
}
</style>
