<template>
  <transition name="splash-fade">
    <div v-if="show" class="splash-screen">
      <div class="splash-content">
        <BrandLogo :size="320" plate />
        <p class="splash-tagline">{{ $t('premiumVehicleRentals') }}</p>
        <div class="splash-track"><div class="splash-fill"></div></div>
        <span class="splash-loading">{{ $t('startingYourJourney') }}</span>

        <div v-if="locationRequired" class="splash-location-notice">
          <strong>{{ $t('locationPermissionRequired') }}</strong>
          <p>{{ $t('enableLocationToUseLoginAndRegisterWithNearbyShopMatching') }}</p>
        </div>
      </div>
    </div>
  </transition>
</template>

<script setup>
import BrandLogo from '@/components/BrandLogo.vue'

defineProps({
  show: {
    type: Boolean,
    default: true
  },
  locationRequired: {
    type: Boolean,
    default: false
  }
})
</script>

<style scoped>
.splash-screen {
  position: fixed;
  inset: 0;
  z-index: 99999;
  display: grid;
  place-items: center;
  padding: 24px;
  background: #1639b8;
  color: #fff;
  font-family: var(--font-sans);
}

/* Twin racing stripes along the bottom edge, as on the home page photo. */
.splash-screen::after {
  content: '';
  position: absolute;
  inset: auto 0 40px;
  height: 8px;
  background: #ffd02e;
  box-shadow: 0 16px 0 #ffd02e;
}

.splash-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.splash-tagline {
  margin: 28px 0 32px;
  font-family: var(--font-serif);
  font-size: 1.6rem;
}

.splash-track {
  position: relative;
  width: 240px;
  height: 4px;
  overflow: hidden;
  background: rgba(255, 255, 255, 0.25);
}

.splash-fill {
  position: absolute;
  inset: 0 auto 0 0;
  width: 40%;
  background: #ffd02e;
  animation: splash-run 1.6s infinite ease-in-out;
}

.splash-loading {
  margin-top: 14px;
  font-size: 0.95rem;
}

.splash-location-notice {
  max-width: 440px;
  margin-top: 28px;
  padding: 16px 20px;
  border-radius: 4px;
  background: #fff;
  color: #14161b;
}

.splash-location-notice p {
  margin: 4px 0 0;
  font-size: 0.9rem;
}

.splash-fade-leave-active {
  transition: opacity 0.35s ease;
}

.splash-fade-leave-to {
  opacity: 0;
}

@keyframes splash-run {
  from { transform: translateX(-100%); }
  to { transform: translateX(250%); }
}

@media (prefers-reduced-motion: reduce) {
  .splash-fill {
    width: 100%;
    animation: none;
  }
}
</style>
