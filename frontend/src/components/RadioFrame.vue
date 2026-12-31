<template>
  <PhoneLayout
    ref="layout"
    class="radio-frame"
    :screen-active="screenActive"
    @volume-change="emit('volume-change', $event)"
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

<script setup>
import { useTemplateRef } from 'vue'

import PhoneLayout from './PhoneLayout.vue'

defineProps({
  screenActive: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['volume-change'])

const layout = useTemplateRef('layout')

// Прокси к PhoneLayout: текущий (сохранённый) уровень громкости 0–100
const getVolume = () => layout.value.getVolume()

defineExpose({ getVolume })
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
