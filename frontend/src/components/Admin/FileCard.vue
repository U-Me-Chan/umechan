<template>
  <div class="file-card" title="Открыть файл" @click="emit('select')">
    <div class="card-thumb">
      <img :src="thumbnail" :alt="name" loading="lazy" />
    </div>

    <div class="card-meta">
      <span class="card-name" :title="name">{{ name }}</span>
      <span class="card-extra">
        <span v-if="size !== null" class="card-size">{{ formatBytes(size) }}</span>
        <span v-if="postIds.length > 0" class="card-posts">
          {{ postIds.length }} {{ pluralPosts(postIds.length) }}
        </span>
      </span>
    </div>
  </div>
</template>

<script setup>
import { formatBytes } from '../../utils/filesize_formatter'

defineProps({
  name: { type: String, default: null },
  thumbnail: { type: String, default: null },
  size: { type: Number, default: null },
  postIds: { type: Array, default: () => [] }
})

const emit = defineEmits(['select'])

const pluralPosts = (count) => {
  const mod10 = count % 10
  const mod100 = count % 100

  if (mod10 === 1 && mod100 !== 11) return 'пост'
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'поста'

  return 'постов'
}
</script>

<style scoped>
/* Карточка в стиле danbooru: фиксированная высота превью,
   подпись — узкой полосой под картинкой */
.file-card {
  display: flex;
  flex-direction: column;
  border-radius: 6px;
  overflow: hidden;
  background-color: var(--color-card-bg);
  cursor: pointer;
  transition:
    box-shadow 0.2s ease,
    transform 0.2s ease;
}

.file-card:hover {
  box-shadow: 0 3px 10px var(--color-shadow);
  transform: translateY(-2px);
}

.card-thumb {
  height: 160px;
  background-color: var(--color-surface);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.card-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.card-meta {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  padding: 4px 8px;
  font-size: 0.8em;
  color: var(--color-text-secondary);
}

.card-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
}

.card-extra {
  display: flex;
  gap: 6px;
  white-space: nowrap;
  opacity: 0.8;
}

.theme-dark .file-card {
  background-color: var(--color-card-bg);
  color: var(--color-text);
}

.theme-dark .card-thumb {
  background-color: var(--color-surface);
}
</style>
