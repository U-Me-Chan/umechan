<template>
  <RadioFrame ref="frame" :screen-active="isPlaying" @volume-change="changeVolume">
    <template #screen>
      <audio class="radio-default-player" ref="audioPlayer" preload="none" :src="streamUrl">
        Ваш браузер не поддерживает возможность воспроизведения аудио. Попробуйте слушать внешним
        плеером.
        <a :href="m3uUrl">Плейлист для внешнего плеера</a>
      </audio>

      <!-- Карточка альбома: заглушка обложки, рейтинг-звёздочки, категория плейлиста -->
      <div class="radio-album-card">
        <div class="radio-album-cover" :class="{ 'radio-album-cover-active': isPlaying }">
          <span class="radio-album-cover-disc"></span>
          <span class="radio-album-cover-sparkle radio-album-cover-sparkle-left">✦</span>
          <span class="radio-album-cover-sparkle radio-album-cover-sparkle-right">✦</span>
          <span class="radio-album-cover-initial">{{ artistInitial }}</span>
        </div>

        <div class="radio-album-meta">
          <div class="radio-album-stars" role="img" :aria-label="`Оценка трека: ${stars} из 5`">
            <span v-for="n in stars" :key="'filled-' + n" class="radio-star">★</span>
            <span v-for="n in 5 - stars" :key="'empty-' + n" class="radio-star-empty">☆</span>
            <span class="radio-stars-value">{{ starsLabel }}</span>
          </div>

          <div class="radio-playlist-badge">
            <span class="radio-playlist-icon">📼</span>
            <span class="radio-playlist-name">{{ playlistCategory }}</span>
          </div>
        </div>
      </div>

      <marquee hspace="15px" direction="rigth" scrollamount="4">
        {{ title }}
        <span v-if="isPlaying">
          {{ formatDuration(duration) }}
        </span>
      </marquee>
    </template>

    <template #controls>
      <b-tooltip
        label="Пауза/Воспроизведение"
        class="radio-button-play"
        :class="{ 'radio-button-play-active': isPlaying }"
      >
        <a href="#" @click="togglePlay">⏯</a>
      </b-tooltip>

      <b-tooltip label="Плюс треку">
        <a class="radio-button-estimate" href="#" @click="upvoteTrack">💜</a>
      </b-tooltip>

      <b-tooltip label="Минус треку">
        <a class="radio-button-estimate" href="#" @click="downvoteTrack">❌</a>
      </b-tooltip>
    </template>
  </RadioFrame>
</template>

<script>
import axios from 'axios'
import { formatDuration } from '../../utils/duration_formatter'
import RadioFrame from '../RadioFrame.vue'

const config = require('../../../config')

// Заглушка: категории плейлистов не приходят из API — случайная подпись из набора
// (в radio-scheduler есть плейлисты random/average/best/new/smart)
const PLAYLIST_CATEGORIES = [
  'МИКС-ТЕЙП',
  'СМАРТ-МИКС',
  'НОВИНКИ',
  'ЗОЛОТАЯ ПОЛКА',
  'ЛУЧШЕЕ ЗА НЕДЕЛЮ'
]

function pickPlaylistCategory() {
  return PLAYLIST_CATEGORIES[Math.floor(Math.random() * PLAYLIST_CATEGORIES.length)]
}

export default {
  name: 'Radio',
  components: { RadioFrame },
  data: function () {
    return {
      title: 'Включите воспроизведение для обновления информации',
      artist: '',
      listeners: 0,
      streamUrl: `${config.icecast_url}/stream?bypass_cache_hack=${Date.now()}`,
      m3uUrl: `${config.icecast_url}/stream.m3u`,
      isPlaying: false,
      metadataInterval: null,
      // Текущий уровень громкости (0–100); хранится общим значением в PhoneLayout
      volume: 20,
      track_id: 0,
      estimate: 0,
      duration: 1,
      // Заглушка категории плейлиста: случайный элемент набора,
      // перевыбирается при смене трека
      playlistCategory: pickPlaylistCategory()
    }
  },
  computed: {
    // Заглушка обложки: первая буква артиста, пока нет реальных обложек
    artistInitial: function () {
      const artist = (this.artist || '').trim()

      return artist ? artist.charAt(0).toUpperCase() : '♪'
    },
    // Рейтинг: estimate — суммарные секунды прослушивания всеми слушателями;
    // оценка = отношение прослушанных секунд к длительности трека (0–5 звёзд)
    stars: function () {
      if (!this.duration) {
        return 0
      }

      return Math.min(5, Math.max(0, Math.round(this.estimate / this.duration)))
    },
    starsLabel: function () {
      if (!this.track_id || !this.duration) {
        return '—'
      }

      return `${(this.estimate / this.duration).toFixed(1)}×`
    }
  },
  methods: {
    formatDuration: function (value) {
      return formatDuration(value)
    },
    estimateTrack: function (track_id, operator) {
      const data = {}
      data['operator'] = operator

      axios
        .post(`${config.base_url}/metrics/tracks/${track_id}`, data, {
          headers: { 'Content-type': 'application/json' }
        })
        .then(() => {
          this.$buefy.toast.open('Отправлено!')
        })
        .catch((error) => {
          this.$buefy.toast.open(`Ошибка: ${error}`)
        })
    },
    updateMetadata: function () {
      axios
        .get(`${config.base_url}/metrics/info`)
        .then(({ data }) => {
          this.title = `${data.artist} - ${data.title}`
          this.artist = data.artist

          // Заглушка: при смене трека выбираем новую случайную категорию плейлиста
          if (data.id !== this.track_id) {
            this.playlistCategory = pickPlaylistCategory()
          }

          this.track_id = data.id
          this.estimate = data.estimate
          this.duration = data.duration
        })
        .catch((error) => {
          this.$buefy.toast.open(`Ошибка: ${error}`)
        })
    },
    upvoteTrack: function (event) {
      event.preventDefault()

      if (!this.isPlaying) {
        return
      }

      this.estimateTrack(this.track_id, 'plus')
    },
    downvoteTrack: function (event) {
      event.preventDefault()

      if (!this.isPlaying) {
        return
      }

      this.estimateTrack(this.track_id, 'minus')
    },
    togglePlay: function () {
      if (this.isPlaying) {
        this.$refs.audioPlayer.pause()
        clearInterval(this.metadataInterval)
      }

      if (!this.isPlaying) {
        this.$refs.audioPlayer.play()
        this.updateMetadata()
        this.metadataInterval = setInterval(() => this.updateMetadata(), 5000)
      }

      this.isPlaying = !this.isPlaying
    },
    changeVolume: function (value) {
      // Значение громкости уже сохранено в PhoneLayout (общее для Radio и MediaPlayer),
      // здесь только применяем его к аудио-плееру
      this.volume = value

      if (this.$refs.audioPlayer) {
        this.$refs.audioPlayer.volume = value / 100
      }
    },
    init: function () {
      // PhoneLayout отдаёт сохранённый уровень громкости через volume-change,
      // но это происходит до montажа Radio — применяем значение сами
      this.changeVolume(this.$refs.frame.getVolume())
    }
  },
  mounted: function () {
    this.init()
  },
  beforeDestroy: function () {
    clearInterval(this.metadataInterval)
    this.metadataInterval = null
  }
}
</script>

<style scoped>
/* ===== Карточка альбома на «экран» телефона ===== */
.radio-album-card {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  margin-bottom: 12px;
}

/* Обложка-заглушка: Y2K-градиент «наклейки» с пластинкой внутри */
.radio-album-cover {
  position: relative;
  flex-shrink: 0;
  width: 84px;
  height: 84px;
  border-radius: 16px;
  background-image: linear-gradient(
    135deg,
    var(--color-radio-cover-bg-a) 0%,
    var(--color-radio-cover-bg-b) 50%,
    var(--color-radio-cover-bg-c) 100%
  );
  overflow: hidden;
}

/* Виниловая пластинка: канавки + центрльное отверстие */
.radio-album-cover-disc {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 56px;
  height: 56px;
  margin: -28px 0 0 -28px;
  border-radius: 50%;
  background-image: radial-gradient(
      circle at 50% 50%,
      var(--color-surface-secondary) 0 15%,
      transparent 16%
    ),
    repeating-radial-gradient(circle at 50% 50%, var(--color-shadow) 0 1px, transparent 1px 4px),
    radial-gradient(circle at 50% 50%, var(--color-radio-cover-disc) 0 100%);
}

/* Пластинка крутится, пока играет трек */
.radio-album-cover-active .radio-album-cover-disc {
  animation: radio-disc-spin 3.5s linear infinite;
}

@keyframes radio-disc-spin {
  from {
    transform: rotate(0deg);
  }
  to {
    transform: rotate(360deg);
  }
}

/* Блёстки по углам обложки (как ✦ у verified-бейджа) */
.radio-album-cover-sparkle {
  position: absolute;
  font-size: 10px;
  line-height: 1;
  pointer-events: none;
  animation: radio-cover-twinkle 1.8s ease-in-out infinite;
}

.radio-album-cover-sparkle-left {
  top: 6px;
  left: 6px;
  color: var(--color-tos-title-a);
}

.radio-album-cover-sparkle-right {
  bottom: 8px;
  right: 6px;
  color: var(--color-tos-title-c);
  animation-delay: 0.9s;
}

@keyframes radio-cover-twinkle {
  0%,
  100% {
    opacity: 0.15;
    transform: scale(0.6) rotate(0deg);
  }
  50% {
    opacity: 1;
    transform: scale(1.1) rotate(25deg);
  }
}

/* Буква артиста — «стикер» на обложке, пока нет настоящей обложки */
.radio-album-cover-initial {
  position: absolute;
  bottom: 4px;
  left: 6px;
  padding: 1px 7px;
  border-radius: 999px;
  background-color: var(--color-radio-badge-bg);
  font-size: 10px;
  font-weight: bold;
  color: var(--color-tos-terminal);
}

/* Правая колонка: звёздочки и плейлист */
.radio-album-meta {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 12px;
}

.radio-album-stars {
  display: flex;
  align-items: baseline;
  gap: 5px;
  font-size: 15px;
}

.radio-star {
  color: var(--color-radio-star);
  text-shadow: 0 0 6px var(--color-radio-shadow);
}

.radio-star-empty {
  color: var(--color-radio-star-empty);
}

.radio-stars-value {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 10px;
  letter-spacing: 0.08em;
  color: var(--color-text-secondary);
  white-space: nowrap;
}

/* Бейдж категории плейлиста — «таблетка» в Y2K-стиле */
.radio-playlist-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  padding: 4px 10px;
  border-radius: 999px;
  background-color: var(--color-radio-badge-bg);
}

.radio-playlist-icon {
  font-size: 12px;
}

.radio-playlist-name {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 11px;
  letter-spacing: 0.12em;
  color: var(--color-tos-terminal);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ===== Кнопки-клавиши ===== */
.radio-button-play,
.radio-button-estimate {
  cursor: pointer;
  font-size: 18px;
  width: 42px;
  height: 42px;
  display: inline-flex;
  justify-content: center;
  align-items: center;
  border-radius: 50%;
  background-color: var(--color-card-bg);
  border: 1px solid var(--color-tos-card-border);
  transition: transform 0.15s ease, border-color 0.25s ease, box-shadow 0.25s ease;
}

.radio-button-play:hover,
.radio-button-estimate:hover {
  border-color: var(--color-accent);
  transform: translateY(-1px);
}

.radio-button-play:active,
.radio-button-estimate:active {
  transform: translateY(1px);
}

.radio-button-play-active {
  border-color: var(--color-accent);
  background-color: var(--color-tag-info-bg);
  color: var(--color-tag-info-text);
}

@media (prefers-reduced-motion: reduce) {
  .radio-button-play,
  .radio-button-estimate {
    transition: none;
  }

  .radio-album-cover-sparkle,
  .radio-album-cover-active .radio-album-cover-disc {
    animation: none;
  }

  .radio-album-cover-sparkle {
    opacity: 0.7;
  }
}
</style>
