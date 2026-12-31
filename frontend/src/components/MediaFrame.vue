<template>
  <PhoneLayout ref="layout" class="media-frame" @volume-change="emit('volume-change', $event)">
    <template #screen>
      <slot name="screen"></slot>
    </template>

    <template #controls>
      <slot name="controls"></slot>
    </template>
  </PhoneLayout>
</template>

<script setup>
import { useTemplateRef } from 'vue'

import PhoneLayout from './PhoneLayout.vue'

const emit = defineEmits(['volume-change'])

const layout = useTemplateRef('layout')

// Прокси к PhoneLayout: текущий (сохранённый) уровень громкости 0–100
const getVolume = () => layout.value.getVolume()

defineExpose({ getVolume })
</script>

<style scoped>
/* Экран MediaPlayer — максимально широкий и по высоте */
.media-frame {
  width: 100%;
  /* Чёрный экран для медиа-контента */
  --phone-screen-bg: #000;
}

.media-frame :deep(.phone-screen) {
  padding: 8px;
}

/* Мобильные устройства: телефон занимает ровно высоту вьюпорта,
   медиа-контент подстраивается под высоту экрана, а не раздвигает layout */
@media (max-width: 768px) {
  .media-frame {
    height: 100vh;
    height: 100dvh;
    min-height: 0;
    /* У base-стиля PhoneLayout есть margin-bottom: 10px —
       на мобильных он создаёт лишний скролл */
    margin-bottom: 0;
  }

  .media-frame :deep(.phone-screen) {
    flex: 1;
    /* Разрешаем экрану сжиматься — иначе контент раздвинет корпус */
    min-height: 0;
  }

  /* Медиа вписывается в уже заданную высоту экрана */
  .media-frame :deep(.media-screen) {
    height: 100%;
  }

  .media-frame :deep(.file-image),
  .media-frame :deep(.file-video) {
    max-height: 100%;
  }

  .media-frame :deep(.media-empty) {
    min-height: 0;
  }
}
</style>
