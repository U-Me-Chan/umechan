<template>
  <div class="file card">
    <a :href="original" target="_blank"><img :src="thumbnail" /></a>
    <div class="meta">
      <span>Размер: {{ size === null ? '—' : formatBytes(size) }}</span>
      <span v-if="hash">
        Хеш: <span :title="hash">{{ hash.slice(0, 12) }}…</span>
      </span>
      <span v-else>Хеш: —</span>
    </div>
    <div class="tags">
      <span v-for="tag in localTags" :key="tag" class="tag">
        {{ tag }}
        <span v-if="isUserTag(tag)" class="tag-remove" title="Удалить тег" @click="onRemoveTag(tag)">×</span>
      </span>
      <div class="tag-add">
        <input v-model="newTag" type="text" placeholder="user:категория" />
        <button @click="onAddTag">добавить</button>
      </div>
    </div>
    <a v-for="id in postIds" :key="id" :href="`/thread/${id}`" target="_blank">Post #{{ id }}</a>
    <span v-if="postIds.length === 0">Нет постов</span>
    <span @click="onDeleteFile()">delete</span>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useToast } from 'buefy'

import { deleteFile, addFileTag, removeFileTag } from '../../api/files'
import { getAdminKey, isAdminKeyExist } from '../../stores/admin_key'
import { emit } from '../../utils/event_bus'
import { formatBytes } from '../../utils/filesize_formatter'

const props = defineProps({
  name: { type: String, default: null },
  original: { type: String, default: null },
  thumbnail: { type: String, default: null },
  postIds: { type: Array, default: () => [] },
  size: { type: Number, default: null },
  hash: { type: String, default: null },
  tags: { type: Array, default: () => [] }
})

const toast = useToast()

const localTags = ref([...props.tags])
const newTag = ref('')

const isUserTag = (tag) => tag.startsWith('user:')

const onAddTag = () => {
  const tag = newTag.value.trim()

  if (!tag.startsWith('user:') || tag === 'user:') {
    toast.open('Пользовательский тег должен иметь вид user:категория')
    return
  }

  addFileTag(props.name, tag)
    .then((response) => {
      localTags.value = response.data.tags
      newTag.value = ''
    })
    .catch(() => {
      toast.open('Произошла ошибка при добавлении тега')
    })
}

const onRemoveTag = (tag) => {
  // админ-ключ хранится в localStorage (stores/admin_key), не в cookie
  const key = isAdminKeyExist() ? getAdminKey() : prompt('Admin key', [''])

  removeFileTag(props.name, {
    data: { tag },
    headers: {
      Key: key
    }
  })
    .then((response) => {
      localTags.value = response.data.tags
    })
    .catch(() => {
      toast.open('Произошла ошибка при удалении тега')
    })
}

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

.meta {
  display: flex;
  gap: 12px;
  font-size: 0.9em;
  color: var(--color-muted);
}

.tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
  margin: 6px 0;
}

.tag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: 4px;
  background-color: var(--color-tag-bg);
  font-size: 0.85em;
}

.tag-remove {
  cursor: pointer;
  opacity: 0.6;
}

.tag-remove:hover {
  opacity: 1;
}

.tag-add {
  display: flex;
  gap: 4px;
}

.tag-add input {
  width: 150px;
}
</style>
