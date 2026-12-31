<template>
  <MediaFrame ref="frame" @volume-change="changeVolume">
    <template #screen>
      <div v-if="isEmptyFilesList" class="media-screen media-empty">
        <span class="empty-title">— НЕТ СИГНАЛА —</span>
        <p class="empty-hint">Вставьте кассету… то есть файлы.</p>
      </div>

      <div v-else-if="currentFile" class="media-screen file-container">
        <img
          v-if="currentFile.type === 'image'"
          ref="imagePlayer"
          crossorigin="anonymous"
          :src="currentFile.link"
          alt="Файл"
          class="file-image"
          @load="onImageLoad"
          @error="onFileError"
        />

        <video
          v-else-if="currentFile.type === 'video'"
          ref="videoPlayer"
          crossorigin="anonymous"
          :src="currentFile.link"
          class="file-video"
          controls
          :autoplay="!isAutoPlayDisabled"
          @ended="onVideoEnd"
          @error="onFileError"
        >
          Ваш браузер не поддерживает видео тег
        </video>

        <div v-if="isLoading && currentFile.type === 'image'" class="loading">ЗАГРУЗКА...</div>

        <!-- Индикаторы поверх экрана -->
        <div class="osd osd-play">&#9654; PLAY</div>
        <div class="osd osd-counter">
          SP {{ String(currentIndex + 1).padStart(3, '0') }}:{{
            String(files.length).padStart(3, '0')
          }}
        </div>
      </div>
    </template>

    <template #controls>
      <!-- Панель управления -->
      <div class="navigation">
        <button
          :disabled="currentIndex <= 0"
          class="nav-btn"
          title="В начало кассеты"
          @click="onStartList"
        >
          |&#9664;&#9664;
        </button>
        <button :disabled="currentIndex <= 0" class="nav-btn" title="Назад" @click="prevFile">
          &#9664;&#9664;
        </button>

        <span class="file-info">
          {{ String(currentIndex + 1).padStart(2, '0') }}/{{
            String(files.length).padStart(2, '0')
          }}
        </span>

        <button
          :disabled="currentIndex >= files.length - 1"
          class="nav-btn"
          title="Вперёд"
          @click="nextFile"
        >
          &#9654;&#9654;
        </button>
        <button
          :disabled="currentIndex >= files.length - 1"
          class="nav-btn"
          title="В конец кассеты"
          @click="onEndList"
        >
          &#9654;&#9654;|
        </button>
      </div>

      <!-- Индикатор положения ленты -->
      <div v-if="currentFile && currentFile.type === 'image'" class="tape-counter">
        <span class="counter-label">ПРОГРЕСС</span>
        <div class="progress-bar">
          <div class="progress-fill" :style="{ width: progress + '%' }"></div>
        </div>
      </div>

      <!-- Режимы воспроизведения -->
      <div class="mode-panel">
        <button class="nav-btn mode-key" @click="shuffleFilesList">SHUFFLE</button>
        <button class="nav-btn mode-key" @click="reverseFileList">REVERSE</button>
      </div>
    </template>
  </MediaFrame>
</template>

<script setup>
import {
  ref,
  computed,
  watch,
  nextTick,
  onMounted,
  onBeforeUnmount,
  getCurrentInstance,
  useTemplateRef
} from 'vue'
import axios from 'axios'
import { useRoute } from 'vue-router'

import MediaFrame from './MediaFrame.vue'
import { chanUrl } from '../config'

const props = defineProps({
  // Список файлов вида [{ type: 'image' | 'video', link }] для рендера в модальном окне.
  // Если не передан — файлы загружаются по id из маршрута (режим страницы).
  postFiles: {
    type: Array,
    default: null
  },
  startFileIndex: {
    type: Number,
    default: 0
  }
})

const route = useRoute()
const instance = getCurrentInstance()

const frame = useTemplateRef('frame')
const imagePlayer = useTemplateRef('imagePlayer')
const videoPlayer = useTemplateRef('videoPlayer')

const currentIndex = ref(0)
const isLoading = ref(false)
const progress = ref(0)
const files = ref([])
let timer = null
let videoTimer = null
let ambilightCanvas = null

const currentFile = computed(() => files.value[currentIndex.value] || null)
const isEmptyFilesList = computed(() => files.value.length === 0)
// Файл открыт по клику из поста (передан postFiles) — не автозапускать
// и не переходить автоматически на следующий файл.
// В режиме списка (файлы подгружаются из API) автовоспроизведение включено.
const isAutoPlayDisabled = computed(
  () => Array.isArray(props.postFiles) && props.postFiles.length > 0
)

const getAmbilightCanvas = () => {
  if (!ambilightCanvas) {
    ambilightCanvas = document.createElement('canvas')
    ambilightCanvas.width = 16
    ambilightCanvas.height = 16
  }

  return ambilightCanvas
}

// ===== Ambilight: подсветка экрана цветом краёв медиа-контента =====
const updateAmbilight = () => {
  const mediaEl = currentFile.value?.type === 'image' ? imagePlayer.value : videoPlayer.value

  if (!mediaEl) {
    return
  }

  // Видео ещё не готово к кадрированию — пропускаем тик
  if (mediaEl.tagName === 'VIDEO' && mediaEl.readyState < 2) {
    return
  }

  if (mediaEl.tagName === 'IMG' && !mediaEl.complete) {
    return
  }

  const canvas = getAmbilightCanvas()
  const ctx = canvas.getContext('2d')

  try {
    ctx.drawImage(mediaEl, 0, 0, canvas.width, canvas.height)

    const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height).data

    // Усредняем только приграничные пиксели (рамка 2px)
    let r = 0
    let g = 0
    let b = 0
    let count = 0

    for (let y = 0; y < canvas.height; y++) {
      for (let x = 0; x < canvas.width; x++) {
        const isBorder = x < 2 || x >= canvas.width - 2 || y < 2 || y >= canvas.height - 2

        if (!isBorder) {
          continue
        }

        const i = (y * canvas.width + x) * 4

        r += pixels[i]
        g += pixels[i + 1]
        b += pixels[i + 2]
        count++
      }
    }

    if (count === 0) {
      return
    }

    // Немного Brighten, чтобы свечение было заметно на тёмных кадрах
    const brighten = (v) => Math.min(255, Math.round((v / count) * 1.8))

    instance.proxy.$el.style.setProperty(
      '--phone-screen-glow',
      `rgba(${brighten(r)}, ${brighten(g)}, ${brighten(b)}, 0.9)`
    )
  } catch {
    // Тainted canvas (cross-origin контент) или кадр недоступен —
    // молча пропускаем, свечение останется прежним
  }
}

const resetAmbilight = () => {
  instance.proxy.$el.style.setProperty('--phone-screen-glow', 'transparent')
}

// Для видео — периодический сэмплинг (400мс): дёшево —
// canvas 16×16, один drawImage + один getImageData за тик
const startVideoAmbilight = () => {
  stopVideoAmbilight()

  videoTimer = setInterval(updateAmbilight, 400)
}

const stopVideoAmbilight = () => {
  if (videoTimer) {
    clearInterval(videoTimer)
    videoTimer = null
  }
}

const clearTimers = () => {
  if (timer) {
    clearInterval(timer)
    timer = null
  }

  stopVideoAmbilight()
}

const startTimer = () => {
  clearTimers()

  // Открыт из поста — без автоперехода по картинкам
  if (isAutoPlayDisabled.value) {
    return
  }

  if (currentFile.value && currentFile.value.type === 'image') {
    progress.value = 0
    timer = setInterval(() => {
      progress.value += 1
      if (progress.value >= 100) {
        nextFile()
      }
    }, 100)
  }
}

const nextFile = () => {
  if (currentIndex.value < files.value.length - 1) {
    currentIndex.value++
    clearTimers()
    startTimer()
  }
}

const prevFile = () => {
  if (currentIndex.value > 0) {
    currentIndex.value--
    clearTimers()
    startTimer()
  }
}

const changeVolume = (value) => {
  // Общий уровень громкости хранится в MediaFrame/PhoneLayout,
  // здесь только применяем его к видео-плееру
  if (videoPlayer.value && currentFile.value?.type === 'video') {
    videoPlayer.value.volume = value / 100
  }
}

const restoreVolume = () => {
  if (currentFile.value?.type === 'video' && videoPlayer.value) {
    const volume = frame.value.getVolume() / 100

    videoPlayer.value.volume = volume
  }
}

const onImageLoad = () => {
  isLoading.value = false
  clearTimers()
  startTimer()

  // Картинка статична — цвет краёв достаточно измерить один раз
  updateAmbilight()
}

const onVideoEnd = () => {
  if (isAutoPlayDisabled.value) {
    return
  }

  nextFile()
}

const onFileError = () => {
  clearTimers()
  resetAmbilight()

  if (isAutoPlayDisabled.value) {
    return
  }

  nextFile()
}

const onStartList = () => {
  currentIndex.value = 0
}

const onEndList = () => {
  currentIndex.value = files.value.length - 1
}

const shuffleFilesList = () => {
  files.value.sort(() => Math.random() - 0.5)
}

const reverseFileList = () => {
  files.value.reverse()
}

// Загрузка файлов: из postFiles или из API по id поста (режим страницы)
if (props.postFiles && props.postFiles.length > 0) {
  files.value = [...props.postFiles]
} else {
  axios.get(`${chanUrl}/v2/post/${route.params.id}/files`).then(
    (response) => {
      files.value = response.data.payload.files
    },
    () => {}
  )
}

// Реакция на смену списка файлов и текущего индекса
watch(files, () => {
  currentIndex.value = Math.min(props.startFileIndex, Math.max(files.value.length - 1, 0))
  clearTimers()

  if (files.value.length > 0) {
    startTimer()
  }

  restoreVolume()

  // Если currentIndex не изменился (например, startFileIndex = 0),
  // его watcher не сработает — запускаем ambilight для видео сами
  nextTick(() => {
    if (currentFile.value?.type === 'video') {
      startVideoAmbilight()
    }
  })
})

watch(currentIndex, () => {
  nextTick(() => {
    restoreVolume()
    resetAmbilight()

    // Для видео цвет краёв кадра меняется — сэмплируем периодически
    if (currentFile.value?.type === 'video') {
      startVideoAmbilight()
    }
  })
})

onMounted(() => {
  // MediaFrame хранит общий уровень громкости (Radio + MediaPlayer)
  restoreVolume()
})

onBeforeUnmount(() => {
  clearTimers()
})
</script>

<style scoped>
/* ===== Экран ===== */
.media-screen {
  position: relative;
  overflow: hidden;
  background-color: #000;
  border-radius: 16px;
  width: 100%;
}

.media-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 320px;
}

.empty-title {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 26px;
  letter-spacing: 0.3em;
  color: var(--color-tos-terminal);
}

.empty-hint {
  margin: 0;
  color: var(--color-text-secondary);
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 13px;
}

.file-container {
  text-align: center;
}

/* Для мелких картинок и видео растягиваем просмотр максимально:
   ширина — вся область экрана, пропорции сторон сохраняются,
   высота ограничена 72vh */
.file-image {
  display: block;
  margin: 0 auto;
  width: 100%;
  height: auto;
  max-height: 72vh;
  object-fit: contain;
}

.file-video {
  display: block;
  margin: 0 auto;
  width: 100%;
  height: auto;
  max-height: 72vh;
  object-fit: contain;
}

/* Индикаторы поверх экрана */
.osd {
  position: absolute;
  z-index: 3;
  pointer-events: none;
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  color: var(--color-tos-terminal);
}

.osd-play {
  top: 12px;
  left: 16px;
  font-size: 14px;
  letter-spacing: 0.15em;
}

.osd-counter {
  top: 12px;
  right: 16px;
  font-size: 14px;
  letter-spacing: 0.15em;
}

.loading {
  position: absolute;
  z-index: 3;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  background-color: var(--color-surface);
  border: 1px solid var(--color-tos-card-border);
  border-radius: 8px;
  color: var(--color-tos-terminal);
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  padding: 8px 22px;
  letter-spacing: 0.3em;
}

/* ===== Панель управления ===== */
.navigation {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 14px;
  flex-wrap: wrap;
}

.nav-btn {
  cursor: pointer;
  font-size: 14px;
  min-width: 42px;
  height: 42px;
  display: inline-flex;
  justify-content: center;
  align-items: center;
  padding: 0 12px;
  border-radius: 50%;
  background-color: var(--color-card-bg);
  color: var(--color-text);
  border: 1px solid var(--color-tos-card-border);
  box-shadow:
    0 2px 4px var(--color-shadow),
    inset 0 1px 0 var(--color-tos-shine);
  transition:
    transform 0.15s ease,
    border-color 0.25s ease,
    box-shadow 0.25s ease;
}

.nav-btn:hover:not(:disabled) {
  border-color: var(--color-accent);
  transform: translateY(-1px);
}

.nav-btn:active:not(:disabled) {
  transform: translateY(1px);
  box-shadow: inset 2px 2px 4px var(--color-radio-shadow);
}

.nav-btn:disabled {
  background-color: var(--color-navigation-disabled);
  color: var(--color-text-secondary);
  cursor: not-allowed;
  transform: none;
}

.file-info {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 16px;
  font-weight: bold;
  min-width: 90px;
  text-align: center;
  color: var(--color-tos-terminal);
  background-color: #000;
  border: 2px solid var(--color-tos-card-border);
  border-radius: 12px;
  padding: 5px 10px;
}

/* ===== Индикатор положения ленты ===== */
.tape-counter {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 4px 6px;
}

.counter-label {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 10px;
  letter-spacing: 0.25em;
  color: var(--color-text-secondary);
  white-space: nowrap;
}

.progress-bar {
  flex: 1;
  height: 6px;
  border-radius: 999px;
  background-color: var(--color-progress-bg);
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  border-radius: 999px;
  background-color: var(--color-accent);
  transition: width 0.1s linear;
}

/* ===== Режимы ===== */
.mode-panel {
  display: flex;
  gap: 14px;
}

.mode-key {
  border-radius: 999px;
  font-size: 12px !important;
  letter-spacing: 0.25em !important;
}
</style>
