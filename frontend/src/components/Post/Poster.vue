<template>
  <span class="poster">
    <span v-if="isVerify" class="poster-verified">
      <b-tag size="is-small" type="is-success">
        <b-tooltip label="Личность этого автора удостоверена" class="poster-tooltip">
          {{ poster }}
        </b-tooltip>
      </b-tag>
    </span>
    <b-tag v-if="!isVerify" size="is-small" :style="tagStyle">{{ poster }}</b-tag>
  </span>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  poster: { type: String, default: null },
  isVerify: { type: Boolean, default: false }
})

// Вычисляет оттенок (0-359) из хеша имени автора
const hashColor = (str) => {
  if (!str) return 0
  let hash = 0
  for (let i = 0; i < str.length; i++) {
    hash = str.charCodeAt(i) + ((hash << 5) - hash)
    hash |= 0 // приводим к 32-битному целому
  }
  return Math.abs(hash) % 360
}

const tagStyle = computed(() => {
  const hue = hashColor(props.poster)

  return {
    // пастельный фон + тёмный текст того же оттенка
    backgroundColor: `hsl(${hue}, 60%, 85%)`,
    color: `hsl(${hue}, 45%, 30%)`
  }
})
</script>
