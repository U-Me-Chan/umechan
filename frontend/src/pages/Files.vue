<template>
  <div class="files-page">
    <div class="files-header">
      <h1 class="y2k-heading">Files ✦</h1>
    </div>

    <!-- Макет в стиле danbooru: сайдбар фильтров слева, сетка файлов справа -->
    <div class="files-layout">
      <!-- ===== Сайдбар фильтров ===== -->
      <aside class="filters-sidebar">
        <div class="sidebar-block">
          <button class="sidebar-toggle" @click="tagsVisible = !tagsVisible">
            <span class="sidebar-title">Теги</span>
            <span class="sidebar-toggle-arrow">{{ tagsVisible ? '▾' : '▸' }}</span>
          </button>

          <div v-if="tagsVisible" class="sidebar-tags-body">
            <input
              v-model="tagSearch"
              class="sidebar-search"
              type="text"
              placeholder="Поиск тега…"
            />

            <div class="tag-list">
              <button
                v-for="tag in tagsList"
                :key="tag.name"
                class="tag-row"
                :class="{
                  'tag-row--included': isIncluded(tag.name),
                  'tag-row--excluded': isExcluded(tag.name)
                }"
                title="Клик — включить тег в поиск; повторный клик — исключить (!); третий — убрать"
                @click="toggleTag(tag.name)"
              >
                <span class="tag-row-mark">
                  <template v-if="isIncluded(tag.name)">+</template>
                  <template v-else-if="isExcluded(tag.name)">!</template>
                </span>
                <span class="tag-row-name">{{ tag.name }}</span>
                <span class="tag-row-count">{{ tag.file_count }}</span>
              </button>

              <div v-if="tagsList.length === 0" class="sidebar-empty">Теги не найдены</div>
            </div>
          </div>
        </div>

        <div v-if="selectedTags.length > 0" class="sidebar-block">
          <div class="sidebar-title">Активный фильтр</div>
          <div class="active-tags">
            <span
              v-for="tag in selectedTags"
              :key="tag"
              class="active-tag"
              title="Убрать из фильтра"
              @click="removeTag(tag)"
            >
              {{ tag }} ×
            </span>
          </div>
          <button class="sidebar-reset" @click="clearTags">Сбросить фильтр</button>
        </div>

        <div class="sidebar-block sidebar-stats">
          <span class="sidebar-title">Всего файлов</span>
          <span class="sidebar-count">{{ count }}</span>
        </div>
      </aside>

      <!-- ===== Основная область: список файлов ===== -->
      <section class="files-content">
        <b-pagination
          v-model="current"
          :total="count"
          :per-page="perPage"
          :page-input="true"
          order="is-centered"
          size="is-small"
          @change="changePage"
        />

        <div class="files-grid">
          <FileCard
            v-for="file in files"
            :key="file.name"
            :name="file.name"
            :thumbnail="file.thumbnail"
            :size="file.size"
            :post-ids="file.post_ids"
            @select="openFile(file)"
          />

          <div v-if="files.length === 0 && !isLoading" class="files-empty">Файлы не найдены</div>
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
      </section>
    </div>

    <!-- ===== MediaPlayer с открытым файлом (как просмотр медиа поста) ===== -->
    <b-modal v-model="isFrameVisible" :can-close="true">
      <MediaPlayer
        v-if="selectedFile"
        :post-files="playerFiles"
        :start-file-index="selectedFileIndex"
        @tag-click="toggleTag"
        @tag-add="onTagAdd"
        @tag-remove="onTagRemove"
        @file-delete="onFileDeleteFromPlayer"
      />
    </b-modal>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import FileCard from '../components/Admin/FileCard.vue'
import MediaPlayer from '../components/MediaPlayer.vue'
import { useToast } from 'buefy'
import {
  getFiles,
  getTagsList,
  searchFiles,
  deleteFile,
  addFileTag,
  removeFileTag
} from '../api/files'
import { getAdminKey, isAdminKeyExist } from '../stores/admin_key'
import { on, off, emit } from '../utils/event_bus'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const files = ref([])
const count = ref(0)
const isLoading = ref(false)
const currentPage = () => Number(route.params.page ?? 1)
const current = ref(currentPage())
const perPage = 20 // бэкенд filestore ограничивает limit поиска значением 20

// Открытый файл (MediaPlayer в модальном окне) — листается по полному
// списку файлов, найденному по текущему фильтру (не только текущей страницы)
const selectedFile = ref(null)
const selectedFileIndex = ref(0)
const isFrameVisible = ref(false)

const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg']
const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mkv', 'avi', 'mov', 'ogv']

const fileType = (name) => {
  const extension = (name || '').split('.').pop().toLowerCase()

  if (IMAGE_EXTENSIONS.includes(extension)) return 'image'
  if (VIDEO_EXTENSIONS.includes(extension)) return 'video'

  return null
}

// Полный список файлов по текущему фильтру: бэкенд filestore отдаёт
// максимум 20 файлов за запрос, поэтому страницы выборки вычитываются
// по очереди до count. Кэш действителен, пока фильтр не изменился.
const fullList = ref([])
// null — кэш ещё не заполнялся: пустая сигнатура (фильтр не задан)
// не должна совпадать с «кэша нет», иначе первое открытие плеера
// вернёт пустой список и модалка останется пустой
const fullListSignature = ref(null)

const getFullList = async () => {
  const signature = selectedTags.value.join(',')

  // Кэш под текущий фильтр уже собран — повторных запросов не нужно
  if (fullListSignature.value === signature) {
    return fullList.value
  }

  const collected = []
  let offset = 0

  while (true) {
    const response =
      selectedTags.value.length > 0
        ? await searchFiles({
            tags: signature,
            offset,
            limit: perPage
          })
        : await getFiles({
            offset,
            limit: perPage
          })

    const batch = response.data.files

    if (batch.length === 0) {
      break
    }

    collected.push(...batch)
    offset += batch.length

    if (offset >= response.data.count) {
      break
    }
  }

  fullList.value = collected
  fullListSignature.value = signature

  return fullList.value
}

// Синхронизация тегов файла в обоих списках (страница + полный список плеера)
const syncFileTags = (name, tags) => {
  for (const list of [files.value, fullList.value]) {
    const file = list.find((item) => item.name === name)

    if (file) {
      file.tags = tags
    }
  }
}

// Файлы для плеера: только изображение/видео, формат как у playerFiles в Post.vue,
// плюс meta — данные файла для панели в модалке (размер, посты, теги).
// Источник — полный список по фильтру: плеер листает все найденные файлы
const playerFiles = computed(
  () =>
    fullList.value
      .filter((file) => fileType(file.name) !== null)
      .map((file) => ({
        type: fileType(file.name),
        link: file.original,
        meta: {
          name: file.name,
          size: file.size,
          post_ids: file.post_ids,
          tags: file.tags
        }
      }))
)

// Видимость списка тегов в сайдбаре (на мобильных скрыт по умолчанию)
const isMobileViewport = () => window.matchMedia('(max-width: 768px)').matches
const tagsVisible = ref(!isMobileViewport())

// Список тегов с количеством файлов: сортировка и поиск по имени — на бэкенде
const tagsList = ref([])

// Поиск по названию тега в сайдбаре (не влияет на выборку файлов)
const tagSearch = ref('')

// Активный фильтр: теги через запятую, '!' — исключение
const selectedTags = ref([])

const isIncluded = (name) => selectedTags.value.includes(name)
const isExcluded = (name) => selectedTags.value.includes('!' + name)

// Цикл состояний тега: нейтральный → включён → исключён → нейтральный
const toggleTag = (name) => {
  if (isIncluded(name)) {
    selectedTags.value = selectedTags.value.filter((tag) => tag !== name)
    selectedTags.value.push('!' + name)
  } else if (isExcluded(name)) {
    selectedTags.value = selectedTags.value.filter((tag) => tag !== '!' + name)
  } else {
    selectedTags.value.push(name)
  }

  applyFilter()
}

const removeTag = (tag) => {
  selectedTags.value = selectedTags.value.filter((item) => item !== tag)
  applyFilter()
}

const clearTags = () => {
  selectedTags.value = []
  applyFilter()
}

const applyFilter = () => {
  goToPage(1)
}

// Клик по тегу в модалке просмотра — тот же фильтр, что и в сайдбаре
const onTagAdd = (name, tag) => {
  addFileTag(name, tag)
    .then((response) => {
      syncFileTags(name, response.data.tags)
    })
    .catch(() => {
      toast.open('Произошла ошибка при добавлении тега')
    })
}

const onTagRemove = (name, tag) => {
  // админ-ключ хранится в localStorage (stores/admin_key), не в cookie
  const key = isAdminKeyExist() ? getAdminKey() : prompt('Admin key', [''])

  removeFileTag(name, {
    data: { tag },
    headers: {
      Key: key
    }
  })
    .then((response) => {
      syncFileTags(name, response.data.tags)
    })
    .catch(() => {
      toast.open('Произошла ошибка при удалении тега')
    })
}

const onFileDeleteFromPlayer = (name) => {
  // админ-ключ хранится в localStorage (stores/admin_key), не в cookie
  const key = isAdminKeyExist() ? getAdminKey() : prompt('Admin key', [''])

  deleteFile(name, {
    data: {},
    headers: {
      Key: key
    }
  })
    .then((response) => {
      emit('files.file.deleted', [response])
      closeFrame()
    })
    .catch(() => {
      toast.open('Произошла ошибка при удалении файла')
    })
}

const openFile = async (file) => {
  // Подтягиваем полный список по фильтру — плеер листает все найденные файлы,
  // а не только страницу, на которой стоит список.
  // Если выборка упала — плеер откроется на текущей странице, а не молча.
  emit('app.loader', [true])

  try {
    const source = await getFullList()

    // Полный список пуст (например, файл не-media или ошибка) —
    // не оставляем модалку пустой, падаем на файлы текущей страницы
    const list = source.length > 0 ? source : files.value
    const playable = list.filter((item) => fileType(item.name) !== null)
    const index = playable.findIndex((item) => item.name === file.name)

    selectedFile.value = file
    selectedFileIndex.value = Math.min(Math.max(index, 0), Math.max(playable.length - 1, 0))
    isFrameVisible.value = true
  } catch {
    toast.open('Не удалось загрузить список файлов')
  } finally {
    emit('app.loader', [false])
  }
}

const closeFrame = () => {
  isFrameVisible.value = false
  selectedFile.value = null
  selectedFileIndex.value = 0
}

const onFileDeleted = () => {
  // Полный список устарел — сбрасываем кэш, при следующем открытии плеера перечитает его
  fullList.value = []
  fullListSignature.value = null

  getFilesFromApi(current.value)
}

const changePage = (page) => {
  goToPage(page)
}

// Единая точка перехода между страницами.
// URL — источник правды, но push на текущий же путь vue-router игнорирует
// (watcher route.path не сработает), поэтому загрузка идёт напрямую,
// а URL синхронизируется отдельно.
const goToPage = (page) => {
  const targetPath = page === 1 ? '/admin/files' : `/admin/files/${page}`

  if (route.path !== targetPath) {
    router.push(targetPath)
  }

  current.value = page
  getFilesFromApi(page)
}

const getFilesFromApi = async (page) => {
  isLoading.value = true
  emit('app.loader', [true])

  const offset = (page - 1) * perPage

  try {
    // При активном фильтре — поиск по тегам, иначе обычный список
    const response =
      selectedTags.value.length > 0
        ? await searchFiles({
            tags: selectedTags.value.join(','),
            offset,
            limit: perPage
          })
        : await getFiles({
            offset,
            limit: perPage
          })

    files.value = response.data.files
    count.value = response.data.count
  } catch {
    // Список не загрузился — оставим предыдущее состояние
  } finally {
    isLoading.value = false
    emit('app.loader', [false])
  }
}

const getTagsFromApi = async () => {
  const query = tagSearch.value.trim()

  try {
    const response = await getTagsList(query === '' ? undefined : { search: query })

    // Пока шёл запрос, пользователь мог изменить строку поиска —
    // принимаем ответ только для актуального запроса
    if (tagSearch.value.trim() !== query) {
      return
    }

    tagsList.value = response.data.tags
  } catch {
    // Список тегов не критичен для страницы — оставим сайдбар фильтров пустым
  }
}

// Поиск по тегам выполняется на бэкенде с задержкой:
// не дёргаем API на каждый символ ввода
let tagSearchTimer = null

watch(tagSearch, () => {
  clearTimeout(tagSearchTimer)
  tagSearchTimer = setTimeout(getTagsFromApi, 300)
})

const init = () => {
  current.value = currentPage()
  getFilesFromApi(current.value)
}

// init() используется только при монтировании

// Реакция на внешнюю навигацию (кнопки назад/вперёд, ручной URL):
// грузим страницу только если она отличается от уже загруженной,
// иначе собственные router.push из goToPage вызвали бы двойной запрос
watch(
  () => route.path,
  () => {
    const page = currentPage()

    if (page !== current.value) {
      current.value = page
      getFilesFromApi(page)
    }
  }
)

onMounted(() => {
  init()
  getTagsFromApi()

  on('files.file.deleted', onFileDeleted)
})

onBeforeUnmount(() => {
  clearTimeout(tagSearchTimer)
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

/* ===== Двухколоночный макет: фильтры | файлы ===== */
.files-layout {
  display: flex;
  gap: 16px;
  margin: 0 20px 20px;
  align-items: flex-start;
}

/* ===== Сайдбар фильтров ===== */
.filters-sidebar {
  flex: 0 0 240px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 12px;
  background-color: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 8px;
  position: sticky;
  top: 12px;
}

.sidebar-block {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.sidebar-toggle {
  display: flex;
  justify-content: space-between;
  align-items: center;
  width: 100%;
  border: none;
  background-color: transparent;
  cursor: pointer;
  padding: 0;
}

.sidebar-toggle-arrow {
  font-size: 0.85em;
  color: var(--color-text-secondary);
}

.sidebar-tags-body {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.sidebar-title {
  font-size: 0.8em;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--color-text-secondary);
}

.sidebar-search {
  width: 100%;
  padding: 4px 8px;
  border-radius: 4px;
  border: 1px solid var(--color-input-border);
  background-color: var(--color-input-bg);
  color: var(--color-input-text);
}

/* Список тегов без прокрутки — растягивается по всей высоте сайдбара */
.tag-list {
  display: flex;
  flex-direction: column;
  flex: 1;
}

.tag-row {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 4px 8px;
  border: none;
  border-radius: 4px;
  background-color: transparent;
  color: var(--color-text);
  font-size: 0.9em;
  cursor: pointer;
  text-align: left;
  transition: background-color 0.15s ease;
}

.tag-row:hover {
  background-color: var(--color-card-bg);
}

.tag-row--included {
  background-color: var(--color-tag-info-bg);
  color: var(--color-tag-info-text);
}

.tag-row--excluded {
  color: var(--color-text-secondary);
  text-decoration: line-through;
}

.tag-row-mark {
  font-weight: 700;
  min-width: 10px;
}

.tag-row-name {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tag-row-count {
  opacity: 0.6;
  font-size: 0.85em;
}

.sidebar-empty {
  color: var(--color-text-secondary);
  font-size: 0.85em;
}

.active-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  font-size: 0.9em;
}

.active-tag {
  padding: 2px 8px;
  border-radius: 4px;
  background-color: var(--color-card-bg);
  cursor: pointer;
}

.active-tag:hover {
  background-color: var(--color-tag-info-bg);
}

.sidebar-reset {
  border: none;
  border-radius: 4px;
  background-color: transparent;
  color: var(--color-link);
  font-size: 0.9em;
  cursor: pointer;
  text-align: left;
}

.sidebar-stats {
  border-top: 1px solid var(--color-border);
  padding-top: 8px;
}

.sidebar-count {
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 1.4em;
}

/* ===== Сетка файлов ===== */
.files-content {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.files-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 12px;
}

.files-empty {
  grid-column: 1 / -1;
  text-align: center;
  color: var(--color-text-secondary);
  padding: 20px;
}

/* Мобильные: сайдбар уходит наверх, фильтры перед списком */
@media (max-width: 768px) {
  .files-layout {
    flex-direction: column;
  }

  .filters-sidebar {
    flex-basis: auto;
    width: 100%;
    position: static;
  }
}

.theme-dark .filters-sidebar {
  background-color: var(--color-surface);
  color: var(--color-text);
}

.theme-dark .tag-row {
  color: var(--color-text);
}
</style>
