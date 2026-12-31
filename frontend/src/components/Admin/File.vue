<template>
  <div class="file card">
    <a :href="original" target="_blank"><img :src="thumbnail" /></a>
    <a v-for="id in postIds" :key="id" :href="`/thread/${id}`" target="_blank">Post #{{ id }}</a>
    <span v-if="postIds.length === 0">Нет постов</span>
    <span @click="onDeleteFile()">delete</span>
  </div>
</template>

<script setup>
import { useToast } from 'buefy'

import { deleteFile } from '../../api/files'
import { getAdminKey, isAdminKeyExist } from '../../stores/admin_key'
import { emit } from '../../utils/event_bus'

const props = defineProps({
  name: { type: String, default: null },
  original: { type: String, default: null },
  thumbnail: { type: String, default: null },
  postIds: { type: Array, default: () => [] }
})

const toast = useToast()

const onDeleteFile = () => {
  // админ-ключ хранится в localStorage (stores/admin_key), не в cookie
  const key = isAdminKeyExist() ? getAdminKey() : prompt('Admin key', [''])

  deleteFile(props.name, {
    data: {},
    headers: {
      Key: key
    }
  })
    .then((response) => {
      emit('files.file.deleted', [response])
    })
    .catch(() => {
      toast.open('Произошла ошибка при удалении файла')
    })
}
</script>

<style scoped>
.card {
  margin: 10px;
  padding: 5px;
  background-color: var(--color-card-bg);
}

img {
  width: 200px;
}

.file {
  display: flex;
  flex-direction: column;
}
</style>
