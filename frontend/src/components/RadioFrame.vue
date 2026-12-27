<template>
  <PhoneLayout
    ref="layout"
    class="radio-frame"
    :screen-active="screenActive"
    @volume-change="$emit('volume-change', $event)"
  >
    <template #screen>
      <slot name="screen"></slot>
    </template>

    <template #controls>
      <div class="radio-buttons-wrap">
        <slot name="controls"></slot>
      </div>
    </template>
  </PhoneLayout>
</template>

<script>
import PhoneLayout from './PhoneLayout.vue'

export default {
  name: 'RadioFrame',
  components: { PhoneLayout },
  props: {
    screenActive: {
      type: Boolean,
      default: false
    }
  },
  methods: {
    // Прокси к PhoneLayout: текущий (сохранённый) уровень громкости 0–100
    getVolume() {
      return this.$refs.layout.getVolume()
    }
  }
}
</script>

<style scoped>
/* "Реальный" размер смартфона: постоянный блок в правом углу страницы */
.radio-frame {
  width: 100%;
  max-width: 320px;
  margin-left: auto;
  margin-right: auto;
}

.radio-frame marquee {
  margin-left: 0;
  margin-right: 0;
}

/* Кнопки Radio в один ряд (как в исходном layout) */
.radio-buttons-wrap {
  display: flex;
  justify-content: space-around;
  align-items: center;
  width: 100%;
}
</style>
