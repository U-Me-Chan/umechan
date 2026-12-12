<template>
<div class="file-viewer">

  <div v-if="isEmptyFilesList" class="vhs-chassis">
    <div class="crt-screen crt-empty">
      <span class="y2k-terminal no-signal">— NO SIGNAL —</span>
      <p class="empty-hint">Вставьте кассету… то есть файлы.</p>
    </div>
  </div>

  <template v-else>
    <!-- Корпус VHS-проигрывателя -->
    <div class="vhs-chassis">
      <div class="chassis-top">
        <span class="brand-label y2k-terminal">UMECHAN&trade; VIDEO</span>
        <span class="model-label">VC-2000 STEREO HI-FI</span>
      </div>

      <!-- Кинескоп -->
      <div class="file-container crt-screen" v-if="currentFile">
        <img
          v-if="currentFile.type === 'image'"
          :src="currentFile.link"
          alt="Файл"
          class="file-image"
          @load="onImageLoad"
          @error="onFileError"
          >

        <video
          v-else-if="currentFile.type === 'video'"
          :src="currentFile.link"
          class="file-video"
          controls
          autoplay
          @ended="onVideoEnd"
          @error="onFileError"
          @volumechange="onVolumeChange"
          ref="videoPlayer"
          >
          Ваш браузер не поддерживает видео тег
        </video>

        <div v-if="isLoading && currentFile.type === 'image'" class="loading">
          <span class="y2k-terminal">TRACKING...</span>
        </div>

        <!-- OSD-индикаторы поверх экрана -->
        <div class="osd osd-play">&#9654; PLAY</div>
        <div class="osd osd-counter y2k-terminal">
          SP {{String(currentIndex + 1).padStart(3, '0')}}:{{String(files.length).padStart(3, '0')}}
        </div>

        <!-- CRT-эффекты -->
        <div class="crt-scanlines"></div>
        <div class="crt-vignette"></div>
      </div>

      <!-- Панель управления (как кнопки VCR) -->
      <div class="navigation">
        <button
          @click="onStartList"
          :disabled="currentIndex <= 0"
          class="nav-btn vcr-key" title="В начало кассеты">|&#9664;&#9664;</button>
        <button
          @click="prevFile"
          :disabled="currentIndex <= 0"
          class="nav-btn vcr-key" title="Назад">&#9664;&#9664;</button>

        <span class="file-info y2k-terminal">
          {{String(currentIndex + 1).padStart(2, '0')}}/{{String(files.length).padStart(2, '0')}}
        </span>

        <button
          @click="nextFile"
          :disabled="currentIndex >= files.length - 1"
          class="nav-btn vcr-key" title="Вперёд">&#9654;&#9654;</button>
        <button
          @click="onEndList"
          :disabled="currentIndex >= files.length - 1"
          class="nav-btn vcr-key" title="В конец кассеты">&#9654;&#9654;|</button>
      </div>

      <!-- Индикатор положения ленты -->
      <div v-if="currentFile && currentFile.type === 'image'" class="tape-counter">
        <span class="counter-label y2k-terminal">TAPE POSITION</span>
        <div class="progress-bar">
          <div
            class="progress-fill"
            :style="{ width: progress + '%' }"
            ></div>
        </div>
      </div>
    </div>

    <!-- Режимы воспроизведения -->
    <div class="mode-panel">
      <button @click="shuffleFilesList" class="nav-btn vcr-key mode-key">SHUFFLE</button>
      <button @click="reverseFileList" class="nav-btn vcr-key mode-key">REVERSE</button>
    </div>
  </template>
</div>
</template>

<script>
const config = require('../../config');
const axios  = require('axios');

export default {
  name: 'FileViewer',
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
      return this.files[this.currentIndex] || null;
    },
    isEmptyFilesList() {
      return this.files.length === 0;
    }
  },
  created: function () {
    if (this.postFiles && this.postFiles.length > 0) {
      this.files = [...this.postFiles];

      return;
    }

    axios.get(config.chan_url + '/v2/post/' + this.$route.params.id + '/files').then((response) => {
      this.files = response.data.payload.files
    }).catch((error) => {
      console.error(error);
    });
  },
  mounted: function () {
    if (this.files.length > 0) {
      this.startTimer();
      this.restoreVolume();
    }
  },
  beforeDestroy() {
    this.clearTimers();
  },
  watch: {
    files: {
      handler() {
        this.currentIndex = Math.min(this.startFileIndex, Math.max(this.files.length - 1, 0));
        this.clearTimers();
        if (this.files.length > 0) {
          this.startTimer();
          this.restoreVolume();
        }
      },
      deep: true
    },
    currentIndex: {
      handler() {
        this.$nextTick(() => {
          this.restoreVolume();
        });
      }
    }
  },
  methods: {
    startTimer() {
      this.clearTimers();

      if (this.currentFile && this.currentFile.type === 'image') {
        this.progress = 0;
        this.timer = setInterval(() => {
          this.progress += 1;
          if (this.progress >= 100) {
            this.nextFile();
          }
        }, 100);
      }
    },
    clearTimers() {
      if (this.timer) {
        clearInterval(this.timer);
        this.timer = null;
      }
      if (this.videoTimer) {
        clearInterval(this.videoTimer);
        this.videoTimer = null;
      }
    },
    onImageLoad() {
      this.isLoading = false;
      this.clearTimers();
      this.startTimer();
    },
    onVideoEnd() {
      this.nextFile();
    },
    onFileError() {
      console.error('Ошибка загрузки файла:', this.currentFile?.link);
      this.clearTimers();
      this.nextFile();
    },
    prevFile() {
      if (this.currentIndex > 0) {
        this.currentIndex--;
        this.clearTimers();
        this.startTimer();
      }
    },
    nextFile() {
      if (this.currentIndex < this.files.length - 1) {
        this.currentIndex++;
        this.clearTimers();
        this.startTimer();
      }
    },
    onEndList() {
      this.currentIndex = this.files.length - 1;
    },
    onStartList() {
      this.currentIndex = 0;
    },
    onNavigateToNumber(number) {
      console.debug(this.currentIndex, number);
    },
    shuffleFilesList() {
      this.files.sort(() => Math.random() - 0.5);
    },
    reverseFileList() {
      this.files.reverse();
    },
    onVolumeChange() {
      if (this.$refs.videoPlayer && this.currentFile?.type === 'video') {
        const volume = this.$refs.videoPlayer.volume;
        const key = `video_volume`;
        localStorage.setItem(key, volume.toString());
        this.currentVideoVolume = volume;
      }
    },
    restoreVolume() {
      if (this.currentFile && this.currentFile.type === 'video' && this.$refs.videoPlayer) {
        const key = `video_volume`;
        const savedVolume = localStorage.getItem(key);

        if (savedVolume !== null) {
          const volume = parseFloat(savedVolume);
          if (volume >= 0 && volume <= 1) {
            this.$refs.videoPlayer.volume = volume;
            this.currentVideoVolume = volume;
          }
        } else {
          this.$refs.videoPlayer.volume = 0.2;
          this.currentVideoVolume = 0.2;
        }
      }
    }
  }
}
</script>

<style scoped>
/* ===== Корпус VHS-проигрывателя ===== */
.file-viewer {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 20px;
    margin: 0 auto;
}

.vhs-chassis {
    width: 100%;
    max-width: 960px;
    background:
        linear-gradient(180deg,
            var(--color-toggle-form-bg) 0%,
            var(--color-surface-secondary) 4%,
            var(--color-card-bg) 50%,
            var(--color-surface-secondary) 96%,
            var(--color-toggle-form-border) 100%
        );
    border: 2px solid var(--color-toggle-form-border);
    border-radius: 14px;
    padding: 14px 18px 18px;
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.08),
        inset 0 -2px 6px var(--color-shadow),
        0 8px 24px var(--color-shadow);
}

.chassis-top {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
    padding: 2px 6px 10px;
    border-bottom: 1px solid var(--color-toggle-form-border);
    margin-bottom: 14px;
}

.brand-label {
    font-size: 15px;
    font-weight: 900;
    letter-spacing: 0.2em;
    background-image: linear-gradient(
        100deg,
        var(--color-tos-title-a) 0%,
        var(--color-tos-title-b) 50%,
        var(--color-tos-title-c) 100%
    );
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.model-label {
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    font-size: 10px;
    letter-spacing: 0.25em;
    color: var(--color-text-secondary);
    text-transform: uppercase;
}

/* ===== Кинескоп (CRT) ===== */
.crt-screen {
    position: relative;
    overflow: hidden;
    background: #000;
    border-radius: 18px / 26px; /* лёгкая «бугристость» кинескопа */
    box-shadow:
        inset 0 0 4px rgba(0, 0, 0, 0.9),
        inset 0 0 32px rgba(0, 0, 0, 0.75),
        0 0 0 6px var(--color-toggle-form-border),
        0 0 0 8px var(--color-surface-secondary);
}

.file-container {
    position: relative;
    width: 100%;
    text-align: center;
    margin-bottom: 20px;
}

.crt-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 320px;
}

.no-signal {
    font-size: 26px;
    letter-spacing: 0.3em;
    animation: crt-flicker 1.4s infinite steps(2, jump-none);
}

.empty-hint {
    color: var(--color-text-secondary);
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    font-size: 13px;
}

.file-image {
    display: block;
    margin: 0 auto;
    max-width: 100%;
    max-height: 72vh;
    object-fit: contain;
    /* лёгкая хроматическая аберрация + свечение фосфора */
    filter: saturate(1.15) contrast(1.06);
}

.file-video {
    display: block;
    margin: 0 auto;
    width: 100%;
    max-width: 100%;
    max-height: 72vh;
    height: auto;
    filter: saturate(1.1) contrast(1.05);
}

/* Строки развёртки */
.crt-scanlines {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background:
        repeating-linear-gradient(
            0deg,
            rgba(0, 0, 0, 0.22) 0px,
            rgba(0, 0, 0, 0.22) 1px,
            transparent 1px,
            transparent 3px
        );
    mix-blend-mode: multiply;
    animation: crt-roll 1s linear infinite;
}

/* Виньетка кинескопа */
.crt-vignette {
    position: absolute;
    inset: 0;
    pointer-events: none;
    border-radius: inherit;
    background:
        radial-gradient(
            ellipse at center,
            transparent 55%,
            rgba(0, 0, 0, 0.35) 82%,
            rgba(0, 0, 0, 0.7) 100%
        );
    box-shadow: inset 0 0 60px rgba(0, 0, 0, 0.5);
}

/* OSD-надписи как на старых ТВ */
.osd {
    position: absolute;
    z-index: 3;
    pointer-events: none;
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    color: var(--color-tos-terminal);
    text-shadow:
        0 0 6px var(--color-tos-terminal),
        1px 1px 0 rgba(0, 0, 0, 0.8);
}

.osd-play {
    top: 12px;
    left: 16px;
    font-size: 14px;
    letter-spacing: 0.15em;
    animation: crt-flicker 3s infinite steps(2, jump-none);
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
    background: var(--color-toggle-form-bg);
    border: 1px solid var(--color-toggle-form-border);
    color: var(--color-tos-terminal);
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

.nav-btn.vcr-key {
    padding: 8px 16px;
    background-image: linear-gradient(
        180deg,
        var(--color-surface-secondary) 0%,
        var(--color-card-bg) 45%,
        var(--color-toggle-form-border) 100%
    );
    color: var(--color-btn-text);
    border: 1px solid var(--color-toggle-form-border);
    border-bottom-width: 3px;
    border-radius: 6px;
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: 0.1em;
    cursor: pointer;
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.15),
        0 2px 4px var(--color-shadow);
    transition: transform 0.08s ease, filter 0.2s ease;
}

.nav-btn.vcr-key:hover:not(:disabled) {
    background-image: linear-gradient(
        180deg,
        var(--color-card-bg) 0%,
        var(--color-surface-secondary) 45%,
        var(--color-toggle-form-border) 100%
    );
    filter: brightness(1.1);
}

.nav-btn.vcr-key:active:not(:disabled) {
    transform: translateY(2px);
    border-bottom-width: 1px;
    box-shadow: var(--color-shadow-inset-grey) var(--color-toggle-form-border);
}

.nav-btn.vcr-key:disabled {
    background: var(--color-navigation-disabled);
    color: var(--color-text-secondary);
    cursor: not-allowed;
    filter: none;
}

.file-info {
    font-size: 16px;
    font-weight: bold;
    min-width: 90px;
    text-align: center;
    color: var(--color-tos-terminal);
    background: #000;
    border: 1px solid var(--color-toggle-form-border);
    border-radius: 4px;
    padding: 5px 10px;
    box-shadow: var(--color-shadow-inset-grey) rgba(0, 0, 0, 0.9);
}

/* ===== Индикатор положения ленты ===== */
.tape-counter {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 4px 6px;
}

.counter-label {
    font-size: 10px;
    letter-spacing: 0.25em;
    color: var(--color-text-secondary);
    white-space: nowrap;
}

.progress-bar {
    flex: 1;
    height: 8px;
    background: var(--color-progress-bg);
    border: 1px solid var(--color-toggle-form-border);
    border-radius: 2px;
    overflow: hidden;
    box-shadow: var(--color-shadow-inset-grey) rgba(0, 0, 0, 0.6);
}

.progress-fill {
    height: 100%;
    background-image: linear-gradient(
        90deg,
        var(--color-tos-title-a),
        var(--color-tos-title-b),
        var(--color-tos-title-c)
    );
    box-shadow: 0 0 8px var(--color-tos-terminal);
    transition: width 0.1s linear;
}

/* ===== Режимы ===== */
.mode-panel {
    display: flex;
    gap: 14px;
    margin-top: 16px;
}

.mode-key {
    font-size: 12px !important;
    letter-spacing: 0.25em !important;
}

/* ===== Анимации кинескопа ===== */
@keyframes crt-flicker {
    0%, 100% { opacity: 1; }
    92%      { opacity: 1; }
    93%      { opacity: 0.6; }
    94%      { opacity: 1; }
}

@keyframes crt-roll {
    from { background-position: 0 0; }
    to   { background-position: 0 24px; }
}

@media (prefers-reduced-motion: reduce) {
    .nav-btn.vcr-key {
        transition: none;
    }

    .crt-scanlines,
    .osd-play,
    .no-signal {
        animation: none;
    }
}
</style>
