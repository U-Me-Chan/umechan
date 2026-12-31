<template>
  <b-tag
    size="is-small"
    :style="{ backgroundColor: 'var(--color-tag-info-bg)', color: 'var(--color-tag-info-text)' }"
    >{{ subject }}</b-tag
  >
</template>

<script setup>
defineProps({
  subject: { type: String, default: null }
})
</script>

<style scoped>
.post-subject {
  white-space: normal;
}
</style>
