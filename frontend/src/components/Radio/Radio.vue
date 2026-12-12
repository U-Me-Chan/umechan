<template>
<div class="radio-phone">
  <audio
    class="radio-default-player"
    ref="audioPlayer"
    preload="none"
    :src="streamUrl">
    Ваш браузер не поддерживает возможность воспроизведения аудио. Попробуйте слушать внешним плеером.
    <a :href="m3uUrl">Плейлист для внешнего плеера</a>
  </audio>

  <!-- Верхняя часть телефона: камера и динамик -->
  <div class="radio-phone-top">
    <span class="radio-phone-camera"></span>
    <span class="radio-phone-speaker"></span>
  </div>

  <!-- "Экран" с названием трека -->
  <div
    class="radio-screen"
    v-bind:class="{ 'radio-track-tittle-active': isPlaying }">
    <marquee hspace="15px" direction="rigth" scrollamount="4">
      {{ title }}
      <span v-if="isPlaying">
        {{ formatDuration(duration) }}
      </span>
    </marquee>
  </div>

  <!-- "Громкая связь": ползунок громкости -->
  <div class="radio-volume-wrap">
    <span class="radio-volume-icon">🔈</span>
    <input
      class="radio-volume-slider"
      type="range"
      min="0"
      ref="volumeSlider"
      max="100"
      v-model="volume"
      @change="changeVolume(volume)"/>
  </div>

  <!-- Кнопки в стиле клавиш телефона -->
  <div class="radio-buttons-wrap">
    <b-tooltip
      label="Пауза/Воспроизведение"
      class="radio-button-play"
      :class="{ 'radio-button-play-active' : isPlaying }">
      <a href="#" @click="togglePlay">⏯</a>
    </b-tooltip>

    <b-tooltip label="Плюс треку">
      <a class="radio-button-estimate" href="#" @click="upvoteTrack">💜</a>
    </b-tooltip>

    <b-tooltip label="Минус треку">
      <a class="radio-button-estimate" href="#" @click="downvoteTrack">❌</a>
    </b-tooltip>
  </div>

</div>
</template>

<script>
const axios = require('axios');
const config = require('../../../config');
import { formatDuration } from '../../utils/duration_formatter'

export default {
  name: 'Radio',
  props: {
    initialVolume: {
      type: String,
      default: '20'
    }
  },
  data: function () {
    return {
      title: 'Включите воспроизведение для обновления информации',
      listeners: 0,
      streamUrl: `${config.icecast_url}/stream?bypass_cache_hack=${Date.now()}`,
      m3uUrl: `${config.icecast_url}/stream.m3u`,
      isPlaying: false,
      metadataInterval: null,
      volume: this.initialVolume,
      track_id: 0,
      estimate: 0,
      duration: 1
    }
  },
  methods: {
    formatDuration: function (value) {
      return formatDuration(value);
    },
    estimateTrack: function (track_id, operator) {
      const data = {};
      data['operator'] = operator;

      axios.post(`${config.base_url}/metrics/tracks/${track_id}`, data, { 'headers': { 'Content-type': 'application/json'}}).then(() => {
        this.$buefy.toast.open('Отправлено!');
      }).catch((error) => {
        this.$buefy.toast.open(`Ошибка: ${error}`);
      });
    },
    updateMetadata: function() {
      axios.get(`${config.base_url}/metrics/info`)
        .then(({ data }) => {
          this.title    = `${data.artist} - ${data.title}`;
          this.track_id = data.id;
          this.estimate = data.estimate;
          this.duration = data.duration;
        })
        .catch((error) => {
          this.$buefy.toast.open(`Ошибка: ${error}`);
        })
    },
    upvoteTrack: function (event) {
      event.preventDefault();

      if (!this.isPlaying) {
        return;
      }

      this.estimateTrack(this.track_id, 'plus');
    },
    downvoteTrack: function (event) {
      event.preventDefault();

      if (!this.isPlaying) {
        return;
      }

      this.estimateTrack(this.track_id, 'minus');
    },
    togglePlay: function () {
      if (this.isPlaying) {
        this.$refs.audioPlayer.pause();
        clearInterval(this.metadataInterval);
      }

      if (!this.isPlaying) {
        this.$refs.audioPlayer.play();
        this.updateMetadata();
        this.metadataInterval = setInterval(() => this.updateMetadata(), 5000);
      }

      this.isPlaying = !this.isPlaying;
    },
    changeVolume: function (value) {
      this.$refs.audioPlayer.volume = value / 100;
      this.volume = value;
      this.saveVolume(value);
    },
    init: function () {
      this.changeVolume(this.getVolume());
    },
    getVolume: function () {
      const volume = localStorage.getItem('radio-volume');

      return (volume === 'undefined' || volume === null) ? this.initialVolume : volume;
    },
    saveVolume: function (value) {
      localStorage.setItem('radio-volume', value);
    }
  },
  mounted: function () {
    this.init();
  }
}
</script>

<style scoped>

/* ===== Корпус телефона ===== */
.radio-phone {
    text-align: center;
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 10px;
    padding: 14px 12px 10px;
    background-color: var(--color-surface);
    border: 2px solid var(--color-tos-card-border);
    border-radius: 28px;
    box-shadow:
        0 6px 16px var(--color-shadow),
        inset 0 1px 0 var(--color-tos-shine);
    transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.radio-phone:hover {
    border-color: var(--color-tos-card-hover-border);
}

/* ===== Верхняя грань: камера + динамик ===== */
.radio-phone-top {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 10px;
}

.radio-phone-camera {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: var(--color-text-secondary);
    box-shadow: inset 0 0 2px #000, 0 0 3px var(--color-radio-shadow);
}

.radio-phone-speaker {
    width: 46px;
    height: 5px;
    border-radius: 999px;
    background-color: var(--color-input-border);
    box-shadow: inset 0 1px 2px var(--color-shadow);
}

/* ===== "Экран" с названием трека ===== */
.radio-screen {
    display: flex;
    justify-content: space-around;
    align-items: center;
    background-color: var(--color-radio-title-bg);
    color: var(--color-text-secondary);
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    font-size: 14px;
    padding: 8px 5px;
    height: 38px;
    border: 2px solid var(--color-tos-card-border);
    border-radius: 12px;
    box-shadow: inset 0 2px 6px var(--color-radio-shadow);
    transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.radio-screen:hover {
    border-color: var(--color-tos-card-hover-border);
}

.radio-screen marquee {
    margin-left: 0;
    margin-right: 0;
}

.radio-track-tittle-active {
    box-shadow:
        inset 2px 1px 2px 1px var(--color-radio-shadow),
        0 0 8px var(--color-radio-shadow);
}

/* ===== Кнопки-клавиши ===== */
.radio-buttons-wrap {
    display: flex;
    justify-content: space-around;
    align-items: center;
}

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
    box-shadow:
        0 2px 4px var(--color-shadow),
        inset 0 1px 0 var(--color-tos-shine);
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
    box-shadow:
        inset 1px 1px 3px 1px var(--color-radio-shadow),
        0 0 6px var(--color-radio-shadow);
}

/* ===== Громкость ===== */
.radio-volume-wrap {
    display: flex;
    align-items: center;
    gap: 8px;
}

.radio-volume-icon {
    font-size: 14px;
    color: var(--color-text-secondary);
}

.radio-volume-slider {
    -webkit-appearance: none;
    appearance: none;
    width: 100%;
    height: 6px;
    border-radius: 999px;
    background-color: var(--color-progress-bg);
    outline: none;
    cursor: pointer;
}

.radio-volume-slider::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background-color: var(--color-accent);
    border: 2px solid var(--color-surface-secondary);
    box-shadow: 0 1px 4px var(--color-shadow);
    transition: transform 0.15s ease;
}

.radio-volume-slider::-webkit-slider-thumb:hover {
    transform: scale(1.15);
}

.radio-volume-slider::-moz-range-thumb {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background-color: var(--color-accent);
    border: 2px solid var(--color-surface-secondary);
    box-shadow: 0 1px 4px var(--color-shadow);
}

.radio-volume-slider::-moz-range-track {
    height: 6px;
    border-radius: 999px;
    background-color: var(--color-progress-bg);
}

.radio-default-player {
    display: none;
}

@media (prefers-reduced-motion: reduce) {
    .radio-phone,
    .radio-screen,
    .radio-button-play,
    .radio-button-estimate,
    .radio-volume-slider::-webkit-slider-thumb {
        transition: none;
    }
}
</style>
