<template>
  <div class="file-viewer">
    <div v-if="isEmptyFilesList" class="media-card">
      <div class="media-screen media-empty">
        <span class="empty-title">— НЕТ СИГНАЛА —</span>
        <p class="empty-hint">Вставьте кассету… то есть файлы.</p>
      </div>
    </div>

    <template v-else>
      <!-- Карточка плеера -->
      <div class="media-card">
        <div class="card-top">
          <span class="brand-label">UMECHAN&trade; FILES</span>
          <span class="model-label">VC-2000 STEREO HI-FI</span>
        </div>

        <!-- Экран -->
        <div class="media-screen file-container" v-if="currentFile">
          <img
            v-if="currentFile.type === 'image'"
            :src="currentFile.link"
            alt="Файл"
            class="file-image"
            @load="onImageLoad"
            @error="onFileError"
          />

          <video
            v-else-if="currentFile.type === 'video'"
            :src="currentFile.link"
            class="file-video"
            controls
            :autoplay="!isAutoPlayDisabled"
            @ended="onVideoEnd"
            @error="onFileError"
            @volumechange="onVolumeChange"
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
      </div>

      <!-- Режимы воспроизведения -->
      <div class="mode-panel">
        <button @click="shuffleFilesList" class="nav-btn mode-key">SHUFFLE</button>
        <button @click="reverseFileList" class="nav-btn mode-key">REVERSE</button>
      </div>
    </template>
  </div>
</template>

<script>
import axios from 'axios'

const config = require('../../config')

export default {
  name: 'MediaPlayer',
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
      files: [],
      currentVideoVolume: 0.2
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
    if (this.files.length > 0) {
      this.startTimer()
      this.restoreVolume()
    }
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
          this.restoreVolume()
        }
      },
      deep: true
    },
    currentIndex: {
      handler() {
        this.$nextTick(() => {
          this.restoreVolume()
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
    },
    onVideoEnd() {
      if (this.isAutoPlayDisabled) {
        return
      }

      this.nextFile()
    },
    onFileError() {
      this.clearTimers()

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
    onVolumeChange() {
      if (this.$refs.videoPlayer && this.currentFile?.type === 'video') {
        const volume = this.$refs.videoPlayer.volume
        const key = `video_volume`
        localStorage.setItem(key, volume.toString())
        this.currentVideoVolume = volume
      }
    },
    restoreVolume() {
      if (this.currentFile && this.currentFile.type === 'video' && this.$refs.videoPlayer) {
        const key = `video_volume`
        const savedVolume = localStorage.getItem(key)

        if (savedVolume !== null) {
          const volume = parseFloat(savedVolume)
          if (volume >= 0 && volume <= 1) {
            this.$refs.videoPlayer.volume = volume
            this.currentVideoVolume = volume
          }
        } else {
          this.$refs.videoPlayer.volume = 0.2
          this.currentVideoVolume = 0.2
        }
      }
    }
  }
}
</script>

<style scoped>
/* ===== Карточка плеера (плоский стиль, как у Radio.vue) ===== */
.file-viewer {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 20px;
  margin: 0 auto;
}

.media-card {
  width: 100%;
  max-width: 960px;
  background-color: var(--color-surface);
  border: 2px solid var(--color-tos-card-border);
  border-radius: 28px;
  padding: 14px 18px 18px;
  box-shadow: 0 6px 16px var(--color-shadow), inset 0 1px 0 var(--color-tos-shine);
  transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.media-card:hover {
  border-color: var(--color-tos-card-hover-border);
}

.card-top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  padding: 2px 6px 10px;
  border-bottom: 1px solid var(--color-border);
  margin-bottom: 14px;
}

.brand-label {
  font-size: 15px;
  font-weight: 900;
  letter-spacing: 0.2em;
  color: var(--color-tos-terminal);
}

.model-label {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 10px;
  letter-spacing: 0.25em;
  color: var(--color-text-secondary);
  text-transform: uppercase;
}

/* ===== Экран ===== */
.media-screen {
  position: relative;
  overflow: hidden;
  background-color: #000;
  border: 2px solid var(--color-tos-card-border);
  border-radius: 16px;
  transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.media-screen:hover {
  border-color: var(--color-tos-card-hover-border);
}

.file-container {
  width: 100%;
  text-align: center;
  margin-bottom: 20px;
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
  margin-bottom: 12px;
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
  margin-top: 16px;
}

.mode-key {
  border-radius: 999px;
  font-size: 12px !important;
  letter-spacing: 0.25em !important;
}

@media (prefers-reduced-motion: reduce) {
  .media-card,
  .media-screen,
  .nav-btn {
    transition: none;
  }
}
</style>
