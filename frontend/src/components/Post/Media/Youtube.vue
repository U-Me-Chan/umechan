<template>
<a target="_blank" :href="originalUrl" class="media-youtube">
  <img :src="previewUrl">
  <svg class="play-badge" viewBox="0 0 48 48" aria-hidden="true">
    <circle cx="24" cy="24" r="22" fill="rgba(18, 16, 30, 0.72)"/>
    <polygon points="19,15 35,24 19,33" fill="#ff4d6d"/>
  </svg>
</a>
</template>

<script>
export default {
  name: 'Youtube',
  props: {
    originalUrl: String,
    previewUrl: String
  }
}
</script>

<style scoped>
/* youtube = player with a play badge */
.media-youtube {
    position: relative;
    display: inline-block;
    border-radius: 12px;
    box-shadow: 0 4px 12px var(--color-shadow);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}

.media-youtube:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 18px rgba(255, 77, 109, 0.35);
}

.media-youtube img {
    display: block;
    max-width: 240px;
    max-height: 200px;
    width: auto;
    border-radius: 12px;
}

.play-badge {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 28px;
    height: 28px;
    transform: translate(-50%, -50%);
    transition: transform 0.25s ease;
    pointer-events: none;
}

.media-youtube:hover .play-badge {
    transform: translate(-50%, -50%) scale(1.12);
}

@media (prefers-reduced-motion: reduce) {
    .media-youtube,
    .media-youtube:hover,
    .play-badge,
    .media-youtube:hover .play-badge {
        transition: none;
        transform: translate(-50%, -50%);
    }

    .media-youtube:hover {
        transform: translateY(0);
    }
}
</style>
