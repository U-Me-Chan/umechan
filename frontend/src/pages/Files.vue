<template>
  <div class="file-list">
    <div class="files-header">
      <h1 class="y2k-heading">Files ✦</h1>
    </div>

    <b-pagination
      v-model="current"
      :total="count"
      :per-page="perPage"
      :page-input="true"
      order="is-centered"
      size="is-small"
      @change="changePage"
    />

    <div class="files">
      <File
        v-for="file in files"
        :key="file.name"
        :name="file.name"
        :original="file.original"
        :thumbnail="file.thumbnail"
        :post-ids="file.post_ids"
        :size="file.size"
        :hash="file.hash"
        :tags="file.tags"
      />
    </div>

    <b-pagination
      v-model="current"
      :total="count"
      :per-page="perPage"
      :page-input="true"
      order="is-centered"
      size="is-small"
      @change="changePage"
    />
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import File from '../components/Admin/File.vue'
import { getFiles } from '../api/files'
import { on, off, emit } from '../utils/event_bus'

const route = useRoute()
const router = useRouter()

const files = ref([])
const count = ref(0)
const currentPage = () => Number(route.params.page ?? 1)
const current = ref(currentPage())
const perPage = 6

const onFileDeleted = () => {
  getFilesFromApi(current.value)
}

const changePage = (page) => {
  router.push(`/admin/files/${page}`)
}

const getFilesFromApi = async (page) => {
  emit('app.loader', [true])

  const offset = (page - 1) * perPage

  try {
    const response = await getFiles({
      offset,
      limit: perPage
    })

    files.value = response.data.files
    count.value = response.data.count

    emit('app.loader', [false])
  } catch {
    emit('app.loader', [false])
  }
}

const init = () => {
  current.value = currentPage()
  getFilesFromApi(current.value)
}

watch(
  () => route.path,
  (to, from) => {
    if (to !== from) {
      init()
    }
  }
)

onMounted(() => {
  init()

  on('files.file.deleted', onFileDeleted)
})

onBeforeUnmount(() => {
  off('files.file.deleted', onFileDeleted)
})
</script>

<style scoped>
.files-header {
  text-align: center;
}

.files-header h1 {
  font-size: clamp(36px, 6vw, 56px);
  margin: 20px;
  transform: rotate(-1.5deg);
}

.files {
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
}

.theme-dark .file-list .box {
  background-color: var(--color-card-bg);
  color: var(--color-text);
}
</style>
