<template>
  <span class="app-brand" :class="{ 'app-brand--plate': plate }" :style="{ '--logo': `${size}px` }">
    <img src="/Images/logo-removebg.png" alt="Chong Choul" />
  </span>
</template>

<script setup>
// The logo file is a square with wide empty margins; this shows only the artwork.
defineProps({
  /** Width of the full square file. The visible artwork is about 70% of it. */
  size: { type: Number, default: 200 },
  /** White plate behind the logo, for dark backgrounds. */
  plate: { type: Boolean, default: false },
})
</script>

<style scoped>
.app-brand {
  position: relative;
  display: block;
  flex: none;
  width: calc(var(--logo) * 0.7);
  height: calc(var(--logo) * 0.25);
  overflow: hidden;
}

.app-brand img {
  position: absolute;
  top: calc(var(--logo) * -0.377);
  left: calc(var(--logo) * -0.15);
  width: var(--logo);
  max-width: none;
}

.app-brand--plate {
  box-sizing: content-box;
  border: 6px solid #fff;
  border-radius: 4px;
  background: #fff;
}
</style>
