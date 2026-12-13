<template>
  <div
    class="media-video"
    role="button"
    tabindex="0"
    @click="$emit('open')"
    @keydown.enter="$emit('open')"
  >
    <img :src="previewUrl" />
  </div>
</template>

<script>
export default {
  name: 'Video',
  props: {
    originalUrl: String,
    previewUrl: String
  }
}
</script>

<style scoped>
.media-video img {
  display: block;
  max-width: 240px;
  max-height: 200px;
  width: auto;
  border-radius: 2px;
}
</style>
