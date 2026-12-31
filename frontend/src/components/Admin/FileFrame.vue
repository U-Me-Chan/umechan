<template>
  <PhoneLayout class="file-frame" :class="{ 'file-frame--no-volume': hideVolume }">
    <template #screen>
      <!-- Превью файла: картинка или видео в зависимости от типа -->
      <div
        class="frame-screen"
        @touchstart="onTouchStart"
        @touchend="onTouchEnd"
        @touchmove="onTouchMove"
      >
        <img
          v-if="fileType === 'image'"
          :src="currentFile.original"
          :alt="currentFile.name"
          class="frame-media"
          @error="onMediaError"
        />

        <video
          v-else-if="fileType === 'video'"
          :src="currentFile.original"
          class="frame-media"
          controls
        >
          Ваш браузер не поддерживает тег video
        </video>

        <div v-else class="frame-empty">
          <span class="frame-empty-icon">📄</span>
          <span>{{ currentFile.name }}</span>
        </div>

        <!-- Полупрозрачные кнопки листания (только ПК, на мобильных — свайпы) -->
        <button
          v-if="currentIndex > 0"
          class="frame-nav frame-nav-prev"
          title="Назад"
          @click="prevFile"
        >
          ‹
        </button>
        <button
          v-if="currentIndex < files.length - 1"
          class="frame-nav frame-nav-next"
          title="Вперёд"
          @click="nextFile"
        >
          ›
        </button>

        <span v-if="files.length > 1" class="frame-counter">
          {{ currentIndex + 1 }} / {{ files.length }}
        </span>
      </div>
    </template>

    <template #controls>
      <div class="frame-info">
        <div class="info-row">
          <span class="info-label">Размер</span>
          <span class="info-value">{{
            currentSize === null ? '—' : formatBytes(currentSize)
          }}</span>
        </div>

        <div v-if="currentPostIds.length > 0" class="info-row">
          <span class="info-label">Посты</span>
          <span class="info-value">
            <a v-for="id in currentPostIds" :key="id" class="post-link" :href="`/thread/${id}`">
              #{{ id }}
            </a>
          </span>
        </div>

        <div v-else class="info-row">
          <span class="info-label">Посты</span>
          <span class="info-value">—</span>
        </div>

        <div class="info-row info-row-tags">
          <span class="info-label">Теги</span>
          <div class="tags">
            <span
              v-for="tag in localTags"
              :key="tag"
              class="tag"
              title="Клик — включить тег в фильтр; повторный клик — исключить (!)"
              @click="emitFrame('tag-click', tag)"
            >
              {{ tag }}
              <span
                v-if="isUserTag(tag)"
                class="tag-remove"
                title="Удалить тег"
                @click.stop="onRemoveTag(tag)"
              >
                ×
              </span>
            </span>
          </div>
        </div>

        <div class="info-row info-row-tags">
          <span class="info-label">Добавить тег</span>
          <div class="tag-add">
            <input v-model="newTag" type="text" placeholder="категория" />
            <button class="tag-add-btn" @click="onAddTag">+</button>
          </div>
        </div>

        <div class="info-actions">
          <a :href="currentFile.original" target="_blank" class="action-link">Оригинал ↗</a>
          <button class="action-danger" @click="onDeleteFile">Удалить</button>
        </div>
      </div>
    </template>
  </PhoneLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useToast } from 'buefy'

import PhoneLayout from '../PhoneLayout.vue'
import { deleteFile, addFileTag, removeFileTag } from '../../api/files'
import { getAdminKey, isAdminKeyExist } from '../../stores/admin_key'
import { emit } from '../../utils/event_bus'
import { formatBytes } from '../../utils/filesize_formatter'

const props = defineProps({
  // Весь список файлов, открыт индекс текущего (листание по списку)
  files: { type: Array, default: () => [] },
  startIndex: { type: Number, default: 0 }
})

const emitFrame = defineEmits(['deleted', 'tag-click'])

const toast = useToast()

const currentIndex = ref(
  Math.min(Math.max(props.startIndex, 0), Math.max(props.files.length - 1, 0))
)

const currentFile = computed(
  () =>
    props.files[currentIndex.value] || {
      name: '',
      original: '',
      post_ids: [],
      size: null,
      tags: []
    }
)

const localTags = ref([...currentFile.value.tags])
const newTag = ref('')

// Список мог перезагрузиться (фильтр/пагинация) — сбрасываем индекс и теги
watch(
  () => props.files.length,
  () => {
    currentIndex.value = Math.min(currentIndex.value, Math.max(props.files.length - 1, 0))
    localTags.value = [...currentFile.value.tags]
    newTag.value = ''
  }
)

const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg']
const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mkv', 'avi', 'mov', 'ogv']

const fileType = computed(() => {
  const extension = (currentFile.value.name || '').split('.').pop().toLowerCase()

  if (IMAGE_EXTENSIONS.includes(extension)) return 'image'
  if (VIDEO_EXTENSIONS.includes(extension)) return 'video'

  return 'unknown'
})

// Ползунок громкости нужен только видео — для картинок и прочего скрываем
const hideVolume = computed(() => fileType.value !== 'video')

const currentSize = computed(() => currentFile.value.size)
const currentPostIds = computed(() => currentFile.value.post_ids || [])

// ===== Листание списка =====
const prevFile = () => {
  if (currentIndex.value > 0) {
    currentIndex.value--
    localTags.value = [...currentFile.value.tags]
    newTag.value = ''
  }
}

const nextFile = () => {
  if (currentIndex.value < props.files.length - 1) {
    currentIndex.value++
    localTags.value = [...currentFile.value.tags]
    newTag.value = ''
  }
}

// ===== Свайпы (мобильные): вверх — вперёд, вниз — назад =====
const SWIPE_THRESHOLD = 50
let touchStartY = null
let swiped = false

const onTouchStart = (event) => {
  touchStartY = event.touches[0].clientY
  swiped = false
}

const onTouchMove = (event) => {
  if (touchStartY === null || swiped || props.files.length < 2) {
    return
  }

  const delta = event.touches[0].clientY - touchStartY

  if (delta < -SWIPE_THRESHOLD) {
    swiped = true
    nextFile()
  } else if (delta > SWIPE_THRESHOLD) {
    swiped = true
    prevFile()
  }
}

const onTouchEnd = () => {
  touchStartY = null
  swiped = false
}

const onMediaError = () => {
  toast.open('Не удалось загрузить файл')
}

const isUserTag = (tag) => tag.startsWith('user:')

const onAddTag = () => {
  const tag = newTag.value.trim()

  if (tag === '') {
    toast.open('Введите название тега')
    return
  }

  addFileTag(currentFile.value.name, tag)
    .then((response) => {
      localTags.value = response.data.tags
      newTag.value = ''
    })
    .catch(() => {
      toast.open('Произошла ошибка при добавлении тега')
    })
}

const onRemoveTag = (tag) => {
  // админ-ключ хранится в localStorage (stores/admin_key), не в cookie
  const key = isAdminKeyExist() ? getAdminKey() : prompt('Admin key', [''])

  removeFileTag(currentFile.value.name, {
    data: { tag },
    headers: {
      Key: key
    }
  })
    .then((response) => {
      localTags.value = response.data.tags
    })
    .catch(() => {
      toast.open('Произошла ошибка при удалении тега')
    })
}

const onDeleteFile = () => {
  const key = isAdminKeyExist() ? getAdminKey() : prompt('Admin key', [''])

  deleteFile(currentFile.value.name, {
    data: {},
    headers: {
      Key: key
    }
  })
    .then((response) => {
      emit('files.file.deleted', [response])
      emitFrame('deleted')
    })
    .catch(() => {
      toast.open('Произошла ошибка при удалении файла')
    })
}
</script>

<style scoped>
.file-frame {
  max-width: 360px;
  margin: 0 auto;
  width: 100%;
}

/* Картинки/не-видео: убираем ползунок громкости */
.file-frame--no-volume :deep(.phone-volume-wrap) {
  display: none;
}

/* ===== "Экран": превью файла с оверлеями навигации ===== */
.frame-screen {
  position: relative;
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.frame-media {
  width: 100%;
  height: auto;
  max-height: 50vh;
  object-fit: contain;
}

.frame-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  color: var(--color-text-secondary);
  font-size: 12px;
  word-break: break-all;
}

.frame-empty-icon {
  font-size: 32px;
}

/* ===== Полупрозрачные кнопки листания по краям (ПК) ===== */
.frame-nav {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  z-index: 3;
  border: none;
  border-radius: 50%;
  width: 48px;
  height: 48px;
  font-size: 28px;
  line-height: 1;
  background-color: rgba(0, 0, 0, 0.35);
  color: var(--color-btn-text);
  cursor: pointer;
  transition: background-color 0.15s ease;
}

.frame-nav:hover {
  background-color: rgba(0, 0, 0, 0.55);
}

.frame-nav-prev {
  left: 8px;
}

.frame-nav-next {
  right: 8px;
}

/* Счётчик позиции в списке */
.frame-counter {
  position: absolute;
  bottom: 6px;
  right: 8px;
  z-index: 3;
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 11px;
  color: var(--color-btn-text);
  background-color: rgba(0, 0, 0, 0.35);
  border-radius: 4px;
  padding: 2px 6px;
  pointer-events: none;
}

/* На мобильных кнопки скрыты — там работают свайпы вверх/вниз */
@media (max-width: 768px) {
  .frame-nav {
    display: none;
  }
}

/* ===== Блок информации под экраном ===== */
.frame-info {
  display: flex;
  flex-direction: column;
  gap: 6px;
  text-align: left;
  font-size: 0.85em;
}

.info-row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.info-label {
  color: var(--color-text-secondary);
  white-space: nowrap;
  min-width: 90px;
}

.info-value {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.post-link {
  margin-right: 6px;
  color: var(--color-link);
}

.info-row-tags {
  align-items: flex-start;
}

.tags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.tag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 6px;
  border-radius: 4px;
  background-color: var(--color-tag-bg);
  border: 1px solid var(--color-border);
  cursor: pointer;
}

.tag:hover {
  background-color: var(--color-tag-info-bg);
  color: var(--color-tag-info-text);
}

.tag-remove {
  cursor: pointer;
  opacity: 0.6;
}

.tag-remove:hover {
  opacity: 1;
}

.tag-add {
  display: flex;
  flex: 1;
  gap: 4px;
}

.tag-add input {
  flex: 1;
  min-width: 0;
}

.tag-add-btn {
  border: none;
  border-radius: 4px;
  background-color: var(--color-accent);
  color: var(--color-btn-text);
  padding: 4px 10px;
  cursor: pointer;
}

.info-actions {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  margin-top: 4px;
}

.action-link {
  color: var(--color-link);
}

.action-danger {
  border: 1px solid var(--color-border);
  border-radius: 4px;
  background-color: transparent;
  color: var(--color-hashtag-color);
  padding: 4px 10px;
  cursor: pointer;
}

.action-danger:hover {
  border-color: var(--color-hashtag-color);
}
</style>
