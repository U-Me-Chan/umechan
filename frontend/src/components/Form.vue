<template>
  <div class="box form" @paste="handlePasteEvent">
    <span class="form__tape form__tape-left" aria-hidden="true"></span>
    <span class="form__tape form__tape-right" aria-hidden="true"></span>

    <h2 class="form__title y2k-heading">
      <span class="form__spark form__spark-l" aria-hidden="true">✦</span>
      {{ parentId ? 'Ответить в тред' : 'Создать тред' }}
      <span class="form__spark form__spark-r" aria-hidden="true">✦</span>
    </h2>
    <p class="y2k-terminal form__tagline">
      {{ parentId ? '// reply 2 thread_ ♡' : '// new thread 4 u_ ♡' }}
    </p>

    <b-switch v-if="parentId" v-model="isSage" class="form__sage-selector"> Не поднимать </b-switch>

    <b-field label="Имя">
      <b-input
        v-model="poster"
        custom-class="form__poster-input"
        placeholder="Anonymous"
        icon-right="close-circle"
        icon-right-clickable
        :data-is-empty="(poster.length > 0).toString()"
        @icon-right-click="onPosterReset"
      />
    </b-field>

    <b-field label="Тема">
      <b-input v-model="subject" custom-class="form__field-input" />
    </b-field>

    <b-field label="Сообщение">
      <b-input v-model="message" custom-class="form__field-input" type="textarea" />
    </b-field>

    <b-field label="Медиафайлы">
      <div class="form__file-uploader-wrap">
        <b-upload
          v-model="files"
          class="file-label form__uploader"
          :accept="supportedMimetypesAsString"
          drag-drop
          multiple
        >
          <span class="file-cta">
            <b-icon class="file-icon" icon="upload" />
            <span class="file-label">Выберите файл</span>
          </span>
        </b-upload>

        <transition-group
          v-if="filesNames.length > 0"
          name="form-file"
          tag="ul"
          class="form__files-list"
        >
          <li
            v-for="(filename, index) in filesNames"
            :key="filename"
            :style="{ '--i': index }"
            class="uploaded-filename form__filename"
          >
            <span aria-hidden="true">✿</span> {{ filename }}
          </li>
        </transition-group>
      </div>
    </b-field>

    <b-button
      :loading="isLoading"
      custom-class="form__submit"
      type="is-primary"
      expanded
      @click="defineOutputData(parentId ? 'reply' : 'thread')"
    >
      {{ parentId ? 'Ответить ♡' : 'Создать ☆' }}
    </b-button>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useToast } from 'buefy'

import { createReply, createThread } from '../api/posts'
import { uploadFile, getSupportedMimetypes } from '../api/files'
import { CLPBRD_ERR } from '../constants/common-error-texts'
import { convertBytesToMegabytes } from '../utils/filesize_formatter'
import { getPoster, setPoster, resetPoster } from '../stores/poster'
import { setPostPassword } from '../stores/post_password'
import { maxFilesize } from '../config'
import { emit } from '../utils/event_bus'

const props = defineProps({
  tag: {
    type: String,
    default: null
  },
  parentId: {
    type: [String, Boolean, Number],
    default: false
  },
  message: {
    type: String,
    default: ''
  }
})

const toast = useToast()

const poster = ref(getPoster())
const subject = ref('')
const isSage = ref(false)
const files = ref([])
const filesNames = ref([])
const isLoading = ref(false)
const supportedMimetypesAsString = ref('Ошибка загрузки поддерживаемых типов файлов')
// prefilled message for replies (">>id\n")
const message = ref(props.message)

const init = () => {
  subject.value = ''
  message.value = ''
  isSage.value = false
}

const onPosterReset = () => {
  resetPoster()
  poster.value = getPoster()
}

const onNavigatorPaste = async (event) => {
  try {
    const clipboardItems = await navigator.clipboard.read()
    const textMimeType = clipboardItems[0].types.find((value) => value.startsWith('text/'))
    const mediaMimeType = clipboardItems[0].types.find(
      (value) => value.startsWith('image/') || value.startsWith('video/')
    )

    if (clipboardItems.length < 1) {
      toast.open(CLPBRD_ERR.empty)
    }

    if (clipboardItems.length > 0) {
      if (mediaMimeType) {
        event.preventDefault()

        const blob = await clipboardItems[0].getType(mediaMimeType)
        const file = new File([blob], 'screenshot.png', {
          type: mediaMimeType
        })
        file.uid = String(Math.random())

        files.value.push(file)
      }

      if (!mediaMimeType && !textMimeType) {
        toast.open(CLPBRD_ERR.mime)
      }
    }
  } catch (error) {
    const errTips =
      error.name === 'NotAllowedError'
        ? CLPBRD_ERR.allow
        : error.name === 'DataError'
          ? CLPBRD_ERR.data
          : CLPBRD_ERR.unknown

    toast.open(`${errTips} (${error.message})`, 5)
  }
}

const onEventPaste = (event) => {
  const clipboardItems = event.clipboardData?.files

  if (clipboardItems?.length < 1) {
    toast.open(CLPBRD_ERR.empty)
  }

  if (clipboardItems?.length > 0) {
    const imageType = clipboardItems[0].type

    const hasTextMimeType = imageType.startsWith('text/')
    const hasMediaMimeType = imageType.startsWith('image/') || imageType.startsWith('video/')

    if (hasMediaMimeType) {
      event.preventDefault()

      const blob = clipboardItems[0]
      const file = new File([blob], 'screenshot.png', {
        type: clipboardItems?.[0].type
      })
      file.uid = String(Math.random())
      files.value.push(file)
    }

    if (!hasMediaMimeType && !hasTextMimeType) {
      toast.open(CLPBRD_ERR.mime)
    }
  }
}

const handlePasteEvent = async (event) => {
  // нативный clipboard API недоступен (старые браузеры / insecure context) —
  // используем data из paste-события
  if (typeof navigator.clipboard === 'undefined') {
    onEventPaste(event)
  } else {
    onNavigatorPaste(event)
  }
}

const sendFile = async (file) => {
  if (file.size > maxFilesize) {
    return Promise.reject(
      `Превышен максимальный размер файла в ${convertBytesToMegabytes(maxFilesize)} Мбайт`
    )
  }

  // нативный FormData в браузере заменяет node-пакет form-data
  const uploadData = new FormData()

  uploadData.append('image', file)

  return uploadFile(uploadData).then((response) => {
    const orig = response.data.original_file
    const thumb = response.data.thumbnail_file

    message.value = `${message.value}\n[![](${thumb})](${orig})`

    return file.name
  })
}

const handleUploadFile = async () => {
  // пустой список файлов — не ошибка, а состояние «нечего грузить»
  // (watch срабатывает и на сброс files после успешной загрузки)
  if (files.value.length === 0) return

  isLoading.value = true

  return Promise.all(
    files.value.map((file) =>
      sendFile(file).then((filename) => {
        filesNames.value.push(filename)
      })
    )
  )
    .then(() => {
      files.value = []
    })
    .catch((error) => {
      toast.open(`Ошибка загрузки файла: ${error}`)
    })
    .finally(() => {
      isLoading.value = false
    })
}

const defineOutputData = (type) => {
  if (message.value.length < 1) {
    toast.open('Нельзя отправить пустое сообщение!')

    return
  }

  isLoading.value = true

  const outputData = {}
  const isNewThread = type === 'thread'

  outputData['poster'] = poster.value
  outputData['subject'] = subject.value
  outputData['message'] = message.value
  outputData['tag'] = props.tag

  if (!isNewThread && isSage.value) {
    outputData['sage'] = true
  }

  // createReply требует id треда вторым аргументом
  const request = isNewThread ? createThread(outputData) : createReply(outputData, props.parentId)

  request
    .then(({ data }) => {
      // payload.post_id — integer (см. openapi: PostCreated), а не объект с .value
      setPostPassword(data.payload.post_id, data.payload.password)
      init()
      emit('form:success', [data])
      setPoster(outputData['poster'])
      toast.open('Отправлено!')
    })
    .catch((error) => {
      toast.open(`Ошибка: ${error.response.data.error.message}`)
    })
    .finally(() => {
      isLoading.value = false
    })
}

getSupportedMimetypes().then((response) => {
  supportedMimetypesAsString.value = response.data.mimetypes.join(', ')
})

// b-upload mutates files in place — watch catches added files
// b-upload in multiple mode mutates the same array in place and re-emits
// update:modelValue with the same reference — a shallow watch(files) would
// never fire, so we watch deeply (matches the Vue 2 behavior)
watch(
  files,
  () => {
    handleUploadFile()
  },
  { deep: true }
)
</script>

<style scoped>
/* ===== form box ===== */
.form {
  position: relative;
  background-color: var(--color-surface);
  color: var(--color-text);
  border: 1px solid var(--color-tos-card-border);
  box-shadow: 0 3px 10px var(--color-shadow);
  animation: form-pop-in 0.35s ease-out both;
}

.form:hover {
  border-color: var(--color-tos-card-hover-border);
}

/* tape strips, like on TOS sticky notes */
.form__tape {
  position: absolute;
  top: -10px;
  width: 58px;
  height: 20px;
  background-color: var(--color-tos-tape);
  border-left: 1px dashed rgba(255, 255, 255, 0.4);
  border-right: 1px dashed rgba(255, 255, 255, 0.4);
  box-shadow: 0 1px 3px var(--color-shadow);
  pointer-events: none;
}

.form__tape-left {
  left: 18px;
  transform: rotate(-8deg);
}

.form__tape-right {
  right: 18px;
  transform: rotate(6deg);
}

/* ===== title & tagline ===== */
.form__title {
  text-align: center;
  font-size: 1.5rem;
  margin-bottom: 0;
}

.form__spark {
  display: inline-block;
  font-size: 0.6em;
  vertical-align: super;
  background-image: linear-gradient(100deg, var(--color-tos-title-c), var(--color-tos-title-a));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  animation: form-spark-twinkle 1.8s ease-in-out infinite;
}

.form__spark-l {
  margin-right: 0.3em;
}

.form__spark-r {
  margin-left: 0.3em;
  animation-delay: 0.9s;
}

.form__tagline {
  text-align: center;
  font-size: 12px;
  margin: 4px 0 16px;
}

/* ===== sage switch ===== */
.form__sage-selector {
  margin-bottom: 0.75rem;
}

/* ===== inputs focus glow ===== */
.form :deep(.form__field-input.input),
.form :deep(.form__field-input.textarea),
.form :deep(.form__poster-input.input) {
  background-color: var(--color-input-bg);
  color: var(--color-input-text);
  border-color: var(--color-input-border);
  transition:
    border-color 0.25s ease,
    box-shadow 0.25s ease;
}

.form :deep(.form__field-input.input:focus),
.form :deep(.form__field-input.textarea:focus),
.form :deep(.form__poster-input.input:focus) {
  border-color: var(--color-accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-accent) 25%, transparent);
}

/* ===== file uploader ===== */
.form__file-uploader-wrap {
  display: flex;
  flex-direction: column;
  gap: 0.75em;
  width: 100%;
}

.form :deep(.form__uploader .file-cta) {
  background-color: var(--color-upload-bg);
  color: var(--color-upload-text);
  border-style: dashed;
  transition:
    transform 0.2s ease,
    box-shadow 0.2s ease,
    border-color 0.2s ease;
}

.form :deep(.form__uploader:hover .file-cta) {
  transform: translateY(-2px);
  border-color: var(--color-accent);
  box-shadow: 0 4px 10px var(--color-shadow);
}

.form__files-list {
  margin: 0;
  padding: 0;
}

.uploaded-filename {
  list-style-type: none;
  font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
  font-size: 13px;
  color: var(--color-text-secondary);
  padding: 2px 0;
}

.uploaded-filename span {
  color: var(--color-tos-title-a);
}

/* staggered entrance for uploaded file names */
.form-file-enter-active {
  animation: form-file-slide-in 0.3s ease-out both;
  animation-delay: calc(var(--i, 0) * 60ms);
}

.form-file-leave-active {
  transition:
    opacity 0.2s ease,
    transform 0.2s ease;
}

.form-file-leave-to {
  opacity: 0;
  transform: translateX(12px);
}

/* ===== submit button shine sweep ===== */
.form :deep(.form__submit.button) {
  position: relative;
  overflow: hidden;
  transition:
    transform 0.2s ease,
    box-shadow 0.2s ease;
}

.form :deep(.form__submit.button::after) {
  content: '';
  position: absolute;
  inset: -1px;
  pointer-events: none;
  background-image: linear-gradient(
    105deg,
    transparent 40%,
    var(--color-tos-shine) 50%,
    transparent 60%
  );
  transform: translateX(-120%);
  transition: transform 0.6s ease;
}

.form :deep(.form__submit.button:hover::after) {
  transform: translateX(120%);
}

.form :deep(.form__submit.button:hover:not([disabled])) {
  transform: translateY(-2px);
  box-shadow: 0 6px 14px var(--color-shadow);
}

.form :deep(.form__submit.button:active:not([disabled])) {
  transform: translateY(0) scale(0.98);
}

/* ===== keyframes ===== */
@keyframes form-pop-in {
  from {
    opacity: 0;
    transform: translateY(12px) scale(0.98);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

@keyframes form-spark-twinkle {
  0%,
  100% {
    opacity: 0.25;
    transform: scale(0.7) rotate(0deg);
  }
  50% {
    opacity: 1;
    transform: scale(1.15) rotate(25deg);
  }
}

@keyframes form-file-slide-in {
  from {
    opacity: 0;
    transform: translateX(-12px);
  }
  to {
    opacity: 1;
    transform: translateX(0);
  }
}

/* ===== reduced motion ===== */
@media (prefers-reduced-motion: reduce) {
  .form,
  .form__spark {
    animation: none;
  }

  .form-file-enter-active {
    animation: none;
  }

  .form :deep(.form__uploader .file-cta),
  .form :deep(.form__submit.button),
  .form :deep(.form__field-input.input),
  .form :deep(.form__field-input.textarea),
  .form :deep(.form__poster-input.input) {
    transition: none;
  }

  .form :deep(.form__submit.button::after) {
    display: none;
  }
}
</style>

<style>
.form__poster-input[data-is-empty='false'] + .icon {
  visibility: hidden;
}
</style>
