<template>
  <PhoneLayout ref="layout" class="media-frame" @volume-change="$emit('volume-change', $event)">
    <template #screen>
      <slot name="screen"></slot>
    </template>

    <template #controls>
      <slot name="controls"></slot>
    </template>
  </PhoneLayout>
</template>

<script>
import PhoneLayout from './PhoneLayout.vue'

export default {
  name: 'MediaFrame',
  components: { PhoneLayout },
  methods: {
    // Прокси к PhoneLayout: текущий (сохранённый) уровень громкости 0–100
    getVolume() {
      return this.$refs.layout.getVolume()
    }
  }
}
</script>

<style scoped>
/* Экран MediaPlayer — максимально широкий и по высоте */
.media-frame {
  width: 100%;
  /* Чёрный экран для медиа-контента */
  --phone-screen-bg: #000;
}

.media-frame ::v-deep .phone-screen {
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

  .media-frame ::v-deep .phone-screen {
    flex: 1;
    /* Разрешаем экрану сжиматься — иначе контент раздвинет корпус */
    min-height: 0;
  }

  /* Медиа вписывается в уже заданную высоту экрана */
  .media-frame ::v-deep .media-screen {
    height: 100%;
  }

  .media-frame ::v-deep .file-image,
  .media-frame ::v-deep .file-video {
    max-height: 100%;
  }

  .media-frame ::v-deep .media-empty {
    min-height: 0;
  }
}
</style>
