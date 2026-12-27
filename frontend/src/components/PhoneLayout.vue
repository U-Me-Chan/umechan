<template>
  <div class="phone-layout">
    <!-- Верхняя часть телефона: камера и динамик -->
    <div class="phone-top">
      <span class="phone-camera"></span>
      <span class="phone-speaker"></span>
    </div>

    <!-- "Экран": контент передаётся через слот (трек Radio или медиа MediaPlayer) -->
    <div class="phone-screen" :class="{ 'phone-screen-active': screenActive }">
      <slot name="screen"></slot>
    </div>

    <!-- "Громкая связь": ползунок громкости (общий для Radio и MediaPlayer) -->
    <div class="phone-volume-wrap">
      <span class="phone-volume-icon">🔈</span>
      <input
        class="phone-volume-slider"
        type="range"
        min="0"
        ref="volumeSlider"
        max="100"
        :value="volume"
        @input="onVolumeInput"
      />
    </div>

    <!-- Панель управления: кнопки передаются через слот -->
    <div class="phone-controls-wrap">
      <slot name="controls"></slot>
    </div>
  </div>
</template>

<script>
// Общий уровень громкости между Radio и MediaPlayer
const STORAGE_KEY = 'phone-volume'
const DEFAULT_VOLUME = 20

export default {
  name: 'PhoneLayout',
  props: {
    // Подсветка "экрана" во время воспроизведения
    screenActive: {
      type: Boolean,
      default: false
    }
  },
  data() {
    return {
      volume: this.getSavedVolume()
    }
  },
  mounted() {
    // Сообщаем компоненту-владельцу текущий уровень громкости при старте
    this.$emit('volume-change', this.volume)
  },
  methods: {
    getSavedVolume() {
      const saved = parseInt(localStorage.getItem(STORAGE_KEY), 10)

      return isNaN(saved) ? DEFAULT_VOLUME : Math.min(Math.max(saved, 0), 100)
    },
    getVolume() {
      return this.volume
    },
    // Устанавливает громкость без эмита (для синхронизации из нативных контролов видео)
    setVolume(value) {
      const parsed = Number(value)

      this.volume = isNaN(parsed) ? DEFAULT_VOLUME : Math.min(Math.max(Math.round(parsed), 0), 100)
      localStorage.setItem(STORAGE_KEY, this.volume.toString())
    },
    onVolumeInput(event) {
      const value = Number(event.target.value)

      this.setVolume(value)
      this.$emit('volume-change', value)
    }
  }
}
</script>

<style scoped>
/* ===== Корпус телефона ===== */
.phone-layout {
  text-align: center;
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-bottom: 10px;
  padding: 14px 12px 10px;
  background-color: var(--color-surface);
  border: 2px solid var(--color-tos-card-border);
  border-radius: 28px;
  box-shadow: 0 6px 16px var(--color-shadow), inset 0 1px 0 var(--color-tos-shine);
  transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.phone-layout:hover {
  border-color: var(--color-tos-card-hover-border);
}

/* ===== Верхняя грань: камера + динамик ===== */
.phone-top {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 10px;
}

.phone-camera {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background-color: var(--color-text-secondary);
  box-shadow: inset 0 0 2px #000, 0 0 3px var(--color-radio-shadow);
}

.phone-speaker {
  width: 46px;
  height: 5px;
  border-radius: 999px;
  background-color: var(--color-input-border);
  box-shadow: inset 0 1px 2px var(--color-shadow);
}

/* ===== "Экран": гибкая высота, минимум — под строку с названием трека ===== */
.phone-screen {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  background-color: var(--phone-screen-bg, var(--color-radio-title-bg));
  color: var(--color-text-secondary);
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 14px;
  padding: 8px 5px;
  min-height: 38px;
  border: 2px solid var(--color-tos-card-border);
  border-radius: 12px;
  box-shadow: inset 0 2px 6px var(--color-radio-shadow),
    /* ambilight: свечение экрана цветом краёв медиа-контента */ 0 0 48px
      var(--phone-screen-glow, transparent);
  overflow: hidden;
  transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.phone-screen:hover {
  border-color: var(--color-tos-card-hover-border);
}

.phone-screen-active {
  box-shadow: inset 2px 1px 2px 1px var(--color-radio-shadow), 0 0 8px var(--color-radio-shadow);
}

/* ===== Громкость ===== */
.phone-volume-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
}

.phone-volume-icon {
  font-size: 14px;
  color: var(--color-text-secondary);
}

.phone-volume-slider {
  -webkit-appearance: none;
  appearance: none;
  width: 100%;
  height: 6px;
  border-radius: 999px;
  background-color: var(--color-progress-bg);
  outline: none;
  cursor: pointer;
}

.phone-volume-slider::-webkit-slider-thumb {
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

.phone-volume-slider::-webkit-slider-thumb:hover {
  transform: scale(1.15);
}

.phone-volume-slider::-moz-range-thumb {
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background-color: var(--color-accent);
  border: 2px solid var(--color-surface-secondary);
  box-shadow: 0 1px 4px var(--color-shadow);
}

.phone-volume-slider::-moz-range-track {
  height: 6px;
  border-radius: 999px;
  background-color: var(--color-progress-bg);
}

/* ===== Панель управления ===== */
/* Колонка с растяжением по ширине: контент слота (например, progress-bar
   с flex: 1 в MediaFrame) может занимать всю ширину телефона */
.phone-controls-wrap {
  display: flex;
  flex-direction: column;
  width: 100%;
  gap: 12px;
}

@media (prefers-reduced-motion: reduce) {
  .phone-layout,
  .phone-screen,
  .phone-volume-slider::-webkit-slider-thumb {
    transition: none;
  }
}
</style>
