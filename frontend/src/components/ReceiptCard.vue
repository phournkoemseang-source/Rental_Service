<template>
  <div class="receipt-container" id="receipt-content">
    <div class="receipt-card">
      <!-- High-Fidelity Blue Header -->
      <div class="receipt-header-blue">
        <div class="brand-section">
          <h1 class="brand-logo-white">CHONG CHOUL</h1>
        </div>
        <div class="receipt-title-kh-white">បង្កាន់ដៃ</div>
      </div>

      <!-- Main Amount with Blue Highlight -->
      <div class="amount-section-highlight">
        <div class="amount-label-kh">{{ $t('totalAmount') }}</div>
        <div class="main-amount-blue">
          <span class="currency">$</span>{{ totalAmount.toFixed(2) }}
        </div>
        <div :class="['payment-status-badge-fancy', paymentStatus]">
          {{ paymentStatusLabel }}
        </div>
      </div>

      <!-- Breakdown Details -->
      <div class="details-section">
        <!-- New breakdown requested by user -->
        <div class="detail-row">
          <span class="detail-label-kh">{{ $t('originalPrice1Day') }}</span>
          <span class="detail-value">${{ dailyRate.toFixed(2) }}</span>
        </div>
        <div class="detail-row">
          <span class="detail-label-kh">{{ $t('rentalDuration') }}</span>
          <span class="detail-value">{{ $t('dayCount', totalDays) }}</span>
        </div>

        <div class="total-divider"></div>

        <div class="detail-row">
          <span class="detail-label-kh">{{ $t('vehicleSubtotal') }}</span>
          <span class="detail-value">${{ subtotal.toFixed(2) }}</span>
        </div>
        <div class="detail-row" v-if="insurance > 0">
          <span class="detail-label-kh">{{ $t('insurance') }}</span>
          <span class="detail-value">${{ insurance.toFixed(2) }}</span>
        </div>
        <div class="detail-row" v-if="taxes > 0">
          <span class="detail-label-kh">{{ $t('taxesFee') }}</span>
          <span class="detail-value">${{ taxes.toFixed(2) }}</span>
        </div>
        <div class="detail-row discount" v-if="discount > 0">
          <span class="detail-label-kh">{{ $t('discount2') }}</span>
          <span class="detail-value">-${{ discount.toFixed(2) }}</span>
        </div>
        <div class="total-divider"></div>
        <div class="detail-row total-row-fancy">
          <span class="detail-label-kh bold">{{ $t('grandTotal') }}</span>
          <span class="detail-value bold-blue">${{ totalAmount.toFixed(2) }}</span>
        </div>
      </div>


      <!-- Information Grid -->
      <div class="info-grid-fancy">
        <div class="info-item">
          <div class="info-label-kh-small">{{ $t('dateTime') }}</div>
          <div class="info-value-dark">{{ dateTime }}</div>
        </div>
        <div v-if="ownerName" class="info-item">
          <div class="info-label-kh-small">{{ $t('shopOwner2') }}</div>
          <div class="info-value-dark">{{ ownerName }}</div>
        </div>
        <div v-if="vehicleName" class="info-item">
          <div class="info-label-kh-small">{{ $t('vehicle2') }}</div>
          <div class="info-value-dark">{{ vehicleName }}</div>
        </div>
        <div v-if="plateNumber" class="info-item">
          <div class="info-label-kh-small">{{ $t('licensePlate') }}</div>
          <div class="info-value-dark plate-tag">{{ plateNumber }}</div>
        </div>
        <div v-if="rentalPeriod" class="info-item full-width">
          <div class="info-label-kh-small">{{ $t('rentalPeriod') }}</div>
          <div class="info-value-dark">{{ rentalPeriod }}</div>
        </div>
        <div v-if="address" class="info-item full-width">
          <div class="info-label-kh-small">{{ $t('pickupLocation') }}</div>
          <div class="info-value-dark">
            <i class="fas fa-map-marker-alt map-icon-blue"></i> {{ address }}
          </div>
        </div>
        <div class="info-item">
          <div class="info-label-kh-small">{{ $t('paymentMethod2') }}</div>
          <div class="info-value-dark">{{ paymentMethodLabel }}</div>
        </div>
        <div v-if="customerPhone" class="info-item">
          <div class="info-label-kh-small">{{ $t('phoneNumber2') }}</div>
          <div class="info-value-dark">{{ customerPhone }}</div>
        </div>
        <div v-if="bookingId" class="info-item">
          <div class="info-label-kh-small">{{ $t('bookingId2') }}</div>
          <div class="info-value-dark">{{ bookingId }}</div>
        </div>
      </div>

      <!-- Footer -->
      <div class="receipt-footer-fancy">
        <div class="footer-brand-dark">CHONG CHOUL</div>
        <div class="support-email-gray">{{ $t('supportChongchoulCom') }}</div>
        <div class="thanks-note">{{ $t('thankYouForYourBooking') }}</div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

const props = defineProps({
  bookingId: { type: [String, Number], default: '' },
  totalAmount: { type: Number, default: 0 },
  subtotal: { type: Number, default: 0 },
  insurance: { type: Number, default: 0 },
  taxes: { type: Number, default: 0 },
  discount: { type: Number, default: 0 },
  dailyRate: { type: Number, default: 0 },
  totalDays: { type: Number, default: 1 },
  riderCount: { type: Number, default: 1 },
  dateTime: { type: String, default: () => new Date().toLocaleString() },
  ownerName: { type: String, default: '' },
  customerPhone: { type: String, default: '' },
  vehicleName: { type: String, default: '' },
  plateNumber: { type: String, default: '' },
  address: { type: String, default: '' },
  rentalPeriod: { type: String, default: '' },
  paymentMethod: { type: String, default: 'later' },
  paymentStatus: { type: String, default: 'pending' }
});

const paymentMethodLabel = computed(() => {
  if (props.paymentMethod === 'qr') return t('payAbaKhqr');
  if (props.paymentMethod === 'later') return t('payAtPickup');
  if (props.paymentMethod === 'bank_transfer') return t('bankTransfer');
  return props.paymentMethod;
});

// Customers never see "PAID" here: the shop confirms QR payments afterwards.
const paymentStatusLabel = computed(() => {
  if (props.paymentStatus === 'paid') return t('paymentConfirmed');
  if (props.paymentMethod === 'qr') return t('paymentPendingShop');
  return t('payAtPickup');
});
</script>

<style scoped>
.receipt-container {
  display: flex;
  justify-content: center;
  padding: 10px;
  /* keep container transparent so the modal's white background shows fully */
  background-color: transparent;
  font-family: var(--font-sans);
}

.receipt-card {
  width: 100%;
  max-width: 480px;
  background: white;
  margin-top: 14px;
  border-radius: 6px;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
  overflow: hidden;
  border: 1px solid #d9dbe0;
}

/* Blue Header Style */
.receipt-header-blue {
  background: #1639b8;
  padding: 25px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  color: white;
}


.brand-logo-white {
  color: white;
  font-weight: 900;
  font-size: 22px;
  margin: 0;
  letter-spacing: -0.5px;
}

.brand-tagline-white {
  font-size: 10px;
  color: rgba(255, 255, 255, 0.8);
  margin: 2px 0 0;
  text-transform: uppercase;
  letter-spacing: 1px;
}

.receipt-title-kh-white {
  font-family: var(--font-sans);
  color: white;
  font-weight: 700;
  font-size: 18px;
}

/* Amount Section Style */
.amount-section-highlight {
  padding: 30px 25px;
  text-align: center;
  background-color: #ffffff;
  border-bottom: 1px dashed #c3c6cd;
}

.amount-label-kh {
  font-size: 12px;
  color: #636874;
  margin-bottom: 10px;
}

.main-amount-blue {
  font-size: 42px;
  font-weight: 900;
  color: #14161b;
  margin-bottom: 15px;
}

.currency {
  font-size: 24px;
  vertical-align: super;
  margin-right: 4px;
  color: #1639b8;
}

.payment-status-badge-fancy {
  display: inline-block;
  padding: 6px 16px;
  border-radius: 6px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
}

.payment-status-badge-fancy.paid {
  background-color: #dcfce7;
  color: #15803d;
}

.payment-status-badge-fancy.pending {
  background-color: #fef3c7;
  color: #92400e;
}

/* Details Style */
.details-section {
  padding: 25px;
}

.detail-row {
  display: flex;
  justify-content: space-between;
  margin-bottom: 12px;
  font-size: 14px;
}

.detail-label-kh {
  color: #636874;
}

.detail-value {
  font-weight: 600;
  color: #23262d;
}

.detail-row.discount .detail-value {
  color: #dc2626;
}

.total-divider {
  height: 1px;
  background-color: #d9dbe0;
  margin: 15px 0;
}

.total-row-fancy {
  display: flex;
  justify-content: space-between;
  margin-top: 10px;
}

.bold-blue {
  font-weight: 900;
  color: #1639b8;
  font-size: 20px;
}

/* Grid Style */
.info-grid-fancy {
  padding: 0 25px 25px;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
}

.info-item.full-width {
  grid-column: span 2;
}

.info-label-kh-small {
  font-size: 10px;
  color: #858a96;
  margin-bottom: 5px;
  text-transform: uppercase;
  font-weight: 800;
  letter-spacing: 0.5px;
}

.info-value-dark {
  font-size: 13px;
  font-weight: 700;
  color: #3c4049;
}

.info-value-dark.verified {
  display: flex;
  align-items: center;
  gap: 5px;
}

.check-icon {
  color: #16a34a;
  font-size: 14px;
}

.plate-tag {
  background: #f1f2f4;
  padding: 3px 8px;
  border-radius: 4px;
  border: 1px solid #d9dbe0;
  font-family: var(--font-sans);
  font-size: 12px;
}

.map-icon-blue {
  color: #1639b8;
  margin-right: 4px;
}

/* Footer Style */
.receipt-footer-fancy {
  background-color: #f7f7f9;
  padding: 25px;
  text-align: center;
  border-top: 1px solid #f1f2f4;
}

.footer-brand-dark {
  font-weight: 800;
  color: #4c505b;
  margin-bottom: 5px;
  font-size: 16px;
}

.support-email-gray {
  font-size: 12px;
  color: #636874;
  margin-bottom: 15px;
}

.social-icons-blue {
  display: flex;
  justify-content: center;
  gap: 20px;
  color: #1639b8;
  font-size: 20px;
  margin-bottom: 15px;
}

.thanks-note {
  font-size: 11px;
  color: #858a96;
  font-style: italic;
}

@media print {
  .receipt-container {
    background: white;
    padding: 0;
  }
  .receipt-card {
    box-shadow: none;
    border: none;
  }
}
</style>
