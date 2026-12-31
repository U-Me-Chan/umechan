<template>
  <div
    class="media-picture"
    role="button"
    tabindex="0"
    @click="emit('open')"
    @keydown.enter="emit('open')"
  >
    <img :src="previewUrl" />
  </div>
</template>

<script setup>
defineProps({
  originalUrl: { type: String, default: null },
  previewUrl: { type: String, default: null }
})

const emit = defineEmits(['open'])
</script>

<style scoped>
.media-picture {
  position: relative;
  display: inline-block;
  cursor: pointer;
  padding: 8px 8px 22px;
  border-radius: 6px;
  transform: rotate(-1.5deg);
  transition:
    transform 0.25s ease,
    box-shadow 0.25s ease;
}

.media-picture:hover {
  transform: rotate(0deg) translateY(-3px);
}

.media-picture img {
  display: block;
  max-width: 240px;
  max-height: 200px;
  width: auto;
  border-radius: 3px;
}

@media (prefers-reduced-motion: reduce) {
  .media-picture,
  .media-picture:hover {
    transition: none;
    transform: rotate(-1.5deg);
  }
}
</style>
