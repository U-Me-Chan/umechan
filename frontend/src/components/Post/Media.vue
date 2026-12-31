<template>
  <div class="post-media">
    <p v-for="(image, index) in images" :key="image.link" class="image-box">
      <Picture
        :original-url="image.link"
        :preview-url="image.preview"
        @open="emit('media:open', { type: 'image', index })"
      />
    </p>

    <p v-for="youtube in youtubes" :key="youtube.link" class="youtube-box">
      <Youtube :original-url="youtube.link" :preview-url="youtube.preview" />
    </p>

    <p v-for="(video, index) in videos" :key="video.link" class="video-box">
      <Video
        :original-url="video.link"
        :preview-url="video.preview"
        @open="emit('media:open', { type: 'video', index })"
      />
    </p>
  </div>
</template>

<script setup>
import Picture from './Media/Picture.vue'
import Youtube from './Media/Youtube.vue'
import Video from './Media/Video.vue'

const emit = defineEmits(['media:open'])

defineProps({
  images: { type: Array, default: () => [] },
  youtubes: { type: Array, default: () => [] },
  videos: { type: Array, default: () => [] }
})
</script>

<style>
.post-media {
  display: flex;
  flex-wrap: wrap;
}
</style>
