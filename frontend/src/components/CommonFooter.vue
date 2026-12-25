<script setup>
import { RouterLink } from 'vue-router'
import LanguageSwitcher from '@/components/LanguageSwitcher.vue'

const quickLinks = [
  { labelKey: 'navHome', to: '/view_shop' },
  { labelKey: 'myBookings', to: '/my-bookings' },
  { labelKey: 'navProfile', to: '/user/profile' }
]
const paymentMethods = [
  { labelKey: 'payAbaKhqr', icon: 'fa-solid fa-qrcode' },
  { labelKey: 'payCashAtShop', icon: 'fa-solid fa-money-bill-wave' }
]
</script>

<template>
  <footer class="common-footer">
    <div class="common-footer__content">
      <div class="common-footer__brand">
        <span class="common-footer__name">Chong Choul</span>
        <p>{{ $t('connectingAdventurousTravelersWithTheBestLocalVehicleRentalsAcrossTheKingdomOfWonder') }}</p>
      </div>

      <div>
        <h2>{{ $t('quickLinks') }}</h2>
        <RouterLink v-for="item in quickLinks" :key="item.labelKey" :to="item.to">{{ $t(item.labelKey) }}</RouterLink>
      </div>

      <div>
        <h2>{{ $t('paymentMethods') }}</h2>
        <span v-for="method in paymentMethods" :key="method.labelKey">
          <i :class="method.icon" aria-hidden="true"></i> {{ $t(method.labelKey) }}
        </span>
      </div>

      <div>
        <h2>{{ $t('language') }}</h2>
        <LanguageSwitcher variant="list" />
      </div>
    </div>

    <p class="common-footer__bottom">{{ $t('footerCopyright') }}</p>
  </footer>
</template>

<style scoped>
.common-footer {
  --gutter: max(20px, calc((100% - 1240px) / 2));
  padding: clamp(48px, 6vw, 80px) var(--gutter) 28px;
  color: #c6c9d1;
  background: var(--color-asphalt);
}

.common-footer__content {
  display: grid;
  gap: 36px;
}

.common-footer__name {
  font-family: var(--font-serif);
  font-size: clamp(2.2rem, 4.4vw, 3.2rem);
  line-height: 1.1;
  color: #fff;
}

.common-footer__brand p {
  max-width: 28em;
  margin-top: 14px;
}

.common-footer h2 {
  margin-bottom: 10px;
  font-size: 1.15rem;
  line-height: 1.3;
  color: #fff;
}

.common-footer__content > div:not(.common-footer__brand) > :is(a, span) {
  display: block;
  padding: 5px 0;
}

.common-footer a:hover {
  color: #fff;
  text-decoration: underline;
  text-underline-offset: 5px;
}

.common-footer i {
  width: 22px;
}

.common-footer :deep(.lang-switcher__btn) {
  padding-left: 0;
}

.common-footer__bottom {
  margin-top: 48px;
  padding-top: 22px;
  font-size: 0.9rem;
  border-top: 1px solid #3a3d45;
}

@media (min-width: 640px) {
  .common-footer__content {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .common-footer__brand {
    grid-column: 1 / -1;
  }
}

@media (min-width: 900px) {
  .common-footer__content {
    grid-template-columns: 2fr 1fr 1fr 1fr;
  }

  .common-footer__brand {
    grid-column: auto;
  }
}
</style>
