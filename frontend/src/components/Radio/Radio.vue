<template>
  <RadioFrame ref="frame" :screen-active="isPlaying" @volume-change="changeVolume">
    <template #screen>
      <audio class="radio-default-player" ref="audioPlayer" preload="none" :src="streamUrl">
        Ваш браузер не поддерживает возможность воспроизведения аудио. Попробуйте слушать внешним
        плеером.
        <a :href="m3uUrl">Плейлист для внешнего плеера</a>
      </audio>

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

export default {
  name: 'Radio',
  components: { RadioFrame },
  data: function () {
    return {
      title: 'Включите воспроизведение для обновления информации',
      listeners: 0,
      streamUrl: `${config.icecast_url}/stream?bypass_cache_hack=${Date.now()}`,
      m3uUrl: `${config.icecast_url}/stream.m3u`,
      isPlaying: false,
      metadataInterval: null,
      // Текущий уровень громкости (0–100); хранится общим значением в PhoneLayout
      volume: 20,
      track_id: 0,
      estimate: 0,
      duration: 1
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
  box-shadow: 0 2px 4px var(--color-shadow), inset 0 1px 0 var(--color-tos-shine);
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
  box-shadow: inset 2px 2px 4px var(--color-radio-shadow);
}

.radio-button-play-active {
  border-color: var(--color-accent);
  background-color: var(--color-tag-info-bg);
  color: var(--color-tag-info-text);
  box-shadow: inset 1px 1px 3px 1px var(--color-radio-shadow), 0 0 6px var(--color-radio-shadow);
}

@media (prefers-reduced-motion: reduce) {
  .radio-button-play,
  .radio-button-estimate {
    transition: none;
  }
}
</style>
