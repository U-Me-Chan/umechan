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
          crossorigin="anonymous"
          :src="currentFile.link"
          class="file-video"
          controls
          :autoplay="!isAutoPlayDisabled"
          @ended="onVideoEnd"
          @error="onFileError"
          ref="videoPlayer"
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
          @click="onStartList"
          :disabled="currentIndex <= 0"
          class="nav-btn"
          title="В начало кассеты"
        >
          |&#9664;&#9664;
        </button>
        <button @click="prevFile" :disabled="currentIndex <= 0" class="nav-btn" title="Назад">
          &#9664;&#9664;
        </button>

        <span class="file-info">
          {{ String(currentIndex + 1).padStart(2, '0') }}/{{
            String(files.length).padStart(2, '0')
          }}
        </span>

        <button
          @click="nextFile"
          :disabled="currentIndex >= files.length - 1"
          class="nav-btn"
          title="Вперёд"
        >
          &#9654;&#9654;
        </button>
        <button
          @click="onEndList"
          :disabled="currentIndex >= files.length - 1"
          class="nav-btn"
          title="В конец кассеты"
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
        <button @click="shuffleFilesList" class="nav-btn mode-key">SHUFFLE</button>
        <button @click="reverseFileList" class="nav-btn mode-key">REVERSE</button>
      </div>
    </template>
  </MediaFrame>
</template>

<script>
import axios from 'axios'
import MediaFrame from './MediaFrame.vue'

const config = require('../../config')

export default {
  name: 'MediaPlayer',
  components: { MediaFrame },
  props: {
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
  },
  data() {
    return {
      currentIndex: 0,
      isLoading: false,
      progress: 0,
      timer: null,
      videoTimer: null,
      files: []
    }
  },
  computed: {
    currentFile() {
      return this.files[this.currentIndex] || null
    },
    isEmptyFilesList() {
      return this.files.length === 0
    },
    // Файл открыт по клику из поста (передан postFiles) — не автозапускать
    // и не переходить автоматически на следующий файл.
    // В режиме списка (файлы подгружаются из API) автовоспроизведение включено.
    isAutoPlayDisabled() {
      return Array.isArray(this.postFiles) && this.postFiles.length > 0
    }
  },
  created: function () {
    if (this.postFiles && this.postFiles.length > 0) {
      this.files = [...this.postFiles]

      return
    }

    axios
      .get(config.chan_url + '/v2/post/' + this.$route.params.id + '/files')
      .then((response) => {
        this.files = response.data.payload.files
      })
      .catch(() => {})
  },
  mounted: function () {
    // MediaFrame хранит общий уровень громкости (Radio + MediaPlayer)
    this.restoreVolume()
  },
  beforeDestroy() {
    this.clearTimers()
  },
  watch: {
    files: {
      handler() {
        this.currentIndex = Math.min(this.startFileIndex, Math.max(this.files.length - 1, 0))
        this.clearTimers()
        if (this.files.length > 0) {
          this.startTimer()
        }
        this.restoreVolume()

        // Если currentIndex не изменился (например, startFileIndex = 0),
        // его watcher не сработает — запускаем ambilight для видео сами
        this.$nextTick(() => {
          if (this.currentFile?.type === 'video') {
            this.startVideoAmbilight()
          }
        })
      },
      deep: true
    },
    currentIndex: {
      handler() {
        this.$nextTick(() => {
          this.restoreVolume()
          this.resetAmbilight()

          // Для видео цвет краёв кадра меняется — сэмплируем периодически
          if (this.currentFile?.type === 'video') {
            this.startVideoAmbilight()
          }
        })
      }
    }
  },
  methods: {
    startTimer() {
      this.clearTimers()

      // Открыт из поста — без автоперехода по картинкам
      if (this.isAutoPlayDisabled) {
        return
      }

      if (this.currentFile && this.currentFile.type === 'image') {
        this.progress = 0
        this.timer = setInterval(() => {
          this.progress += 1
          if (this.progress >= 100) {
            this.nextFile()
          }
        }, 100)
      }
    },
    clearTimers() {
      if (this.timer) {
        clearInterval(this.timer)
        this.timer = null
      }
      if (this.videoTimer) {
        clearInterval(this.videoTimer)
        this.videoTimer = null
      }
    },
    onImageLoad() {
      this.isLoading = false
      this.clearTimers()
      this.startTimer()

      // Картинка статична — цвет краёв достаточно Measure один раз
      this.updateAmbilight()
    },
    onVideoEnd() {
      if (this.isAutoPlayDisabled) {
        return
      }

      this.nextFile()
    },
    onFileError() {
      this.clearTimers()
      this.resetAmbilight()

      if (this.isAutoPlayDisabled) {
        return
      }

      this.nextFile()
    },
    prevFile() {
      if (this.currentIndex > 0) {
        this.currentIndex--
        this.clearTimers()
        this.startTimer()
      }
    },
    nextFile() {
      if (this.currentIndex < this.files.length - 1) {
        this.currentIndex++
        this.clearTimers()
        this.startTimer()
      }
    },
    onEndList() {
      this.currentIndex = this.files.length - 1
    },
    onStartList() {
      this.currentIndex = 0
    },
    shuffleFilesList() {
      this.files.sort(() => Math.random() - 0.5)
    },
    reverseFileList() {
      this.files.reverse()
    },
    changeVolume(value) {
      // Общий уровень громкости хранится в MediaFrame/PhoneLayout,
      // здесь только применяем его к видео-плееру
      if (this.$refs.videoPlayer && this.currentFile?.type === 'video') {
        this.$refs.videoPlayer.volume = value / 100
      }
    },
    restoreVolume() {
      if (this.currentFile && this.currentFile.type === 'video' && this.$refs.videoPlayer) {
        const volume = this.$refs.frame.getVolume() / 100

        this.$refs.videoPlayer.volume = volume
      }
    },

    // ===== Ambilight: подсветка экрана цветом краёв медиа-контента =====
    getAmbilightCanvas() {
      if (!this.ambilightCanvas) {
        this.ambilightCanvas = document.createElement('canvas')
        this.ambilightCanvas.width = 16
        this.ambilightCanvas.height = 16
      }

      return this.ambilightCanvas
    },
    updateAmbilight() {
      const mediaEl =
        this.currentFile?.type === 'image' ? this.$refs.imagePlayer : this.$refs.videoPlayer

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

      const canvas = this.getAmbilightCanvas()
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
        const brighten = function (v) {
          return Math.min(255, Math.round((v / count) * 1.8))
        }

        this.$el.style.setProperty(
          '--phone-screen-glow',
          `rgba(${brighten(r)}, ${brighten(g)}, ${brighten(b)}, 0.9)`
        )
      } catch (error) {
        // Тainted canvas (cross-origin контент) или кадр недоступен —
        // молча пропускаем, свечение останется прежним
      }
    },
    resetAmbilight() {
      this.$el.style.setProperty('--phone-screen-glow', 'transparent')
    },
    // Для видео — периодический сэмплинг (400мс): дёшево —
    // canvas 16×16, один drawImage + один getImageData за тик
    startVideoAmbilight() {
      this.stopVideoAmbilight()

      this.videoTimer = setInterval(() => this.updateAmbilight(), 400)
    },
    stopVideoAmbilight() {
      if (this.videoTimer) {
        clearInterval(this.videoTimer)
        this.videoTimer = null
      }
    }
  }
}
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
  box-shadow: 0 2px 4px var(--color-shadow), inset 0 1px 0 var(--color-tos-shine);
  transition: transform 0.15s ease, border-color 0.25s ease, box-shadow 0.25s ease;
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
