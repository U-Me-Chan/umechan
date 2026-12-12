<template>
<div class="media-video" role="button" tabindex="0" @click="$emit('open')" @keydown.enter="$emit('open')">
  <img :src="previewUrl">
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
/* video = film strip with sprocket holes */
.media-video {
    position: relative;
    display: inline-block;
    cursor: pointer;
    padding: 15px 6px;
    background-color: rgba(16, 14, 26, 0.92);
    border-radius: 8px;
    box-shadow: 0 4px 12px var(--color-shadow);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}

.media-video::before,
.media-video::after {
    content: '';
    position: absolute;
    left: 6px;
    right: 6px;
    height: 8px;
    border-radius: 2px;
    /* holes are "punched" in the card background color */
    background-image: repeating-linear-gradient(
        90deg,
        var(--color-card-bg) 0 7px,
        transparent 7px 16px
    );
}

.media-video::before {
    top: 3px;
}

.media-video::after {
    bottom: 3px;
}

.media-video:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 18px var(--color-shadow);
}

.media-video img {
    display: block;
    max-width: 240px;
    max-height: 200px;
    width: auto;
    border-radius: 2px;
}

@media (prefers-reduced-motion: reduce) {
    .media-video,
    .media-video:hover {
        transition: none;
        transform: none;
    }
}
</style>