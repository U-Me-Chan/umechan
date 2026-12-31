<template>
  <div
    v-if="visible"
    class="reply-map"
    :style="positionStyle"
    @mouseenter="cancelHide"
    @mouseleave="scheduleHide"
  >
    <div v-if="state === 'loading'" class="reply-map-status">⏳ Загружаю…</div>
    <div v-else-if="state === 'error'" class="reply-map-status">💔 Не удалось загрузить</div>

    <!-- 🖼️ полное превью поста: мета, медиа, сообщение -->
    <Post
      v-else-if="post"
      :id="Number(post.id)"
      :is-preview="true"
      :poster="post.poster"
      :subject="post.subject"
      :datetime="post.datetime"
      :message="post.truncated_message || post.message || ''"
      :images="mediaOf('images')"
      :youtubes="mediaOf('youtubes')"
      :videos="mediaOf('videos')"
      :is-verify="!!post.is_verify"
      :parent-id="post.parent_id || false"
      :board="post.board"
      :replies-count="post.replies_count || 0"
      :reply-links="replyLinks"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, defineAsyncComponent } from 'vue'

import { resolvePost, getReplyLinksFor } from '../../stores/post_registry'

// ленивый импорт разрывает циклическую зависимость Post <-> ReplyMap
const Post = defineAsyncComponent(() => import('../Post.vue'))

const SHOW_DELAY = 350 // мс до показа, чтобы не мелькало при проходе мимо
const HIDE_DELAY = 250 // мс на переход курсора в попап
const WIDTH = 420
const ESTIMATED_HEIGHT = 360

const props = defineProps({
  postId: { type: Number, default: null }
})

const visible = ref(false)
const state = ref('idle') // idle | loading | ready | error
const post = ref(null)
const loadedId = ref(null)
let anchorEl = null
let rect = null
let showTimer = null
let hideTimer = null

// 💬 ссылки на ответивших посты — чтобы читать цепочку прямо в превью
const replyLinks = computed(() => (post.value ? getReplyLinksFor(post.value) : []))

const mediaOf = (kind) => {
  const media = post.value && post.value.media ? post.value.media : null

  return media && Array.isArray(media[kind]) ? media[kind] : []
}

const positionStyle = computed(() => {
  if (!rect) {
    return {}
  }

  const style = { width: `${WIDTH}px` }
  const viewportWidth = window.innerWidth
  const viewportHeight = window.innerHeight

  // горизонталь: не вылезаем за правый край
  let left = rect.left

  if (left + WIDTH > viewportWidth - 8) {
    left = Math.max(8, viewportWidth - WIDTH - 8)
  }

  style.left = `${left}px`

  // вертикаль: снизу якоря, а если не влезает — сверху
  const fitsBelow = rect.bottom + ESTIMATED_HEIGHT <= viewportHeight
  const fitsAbove = rect.top > ESTIMATED_HEIGHT

  if (!fitsBelow && fitsAbove) {
    style.bottom = `${viewportHeight - rect.top + 6}px`
  } else {
    style.top = `${rect.bottom + 6}px`
  }

  return style
})

const load = () => {
  const id = Number(props.postId)

  if (!id || (state.value === 'loading' && Number(loadedId.value) === id)) {
    return
  }

  state.value = 'loading'

  resolvePost(id).then(
    (result) => {
      if (Number(props.postId) !== id) {
        return
      }

      post.value = result.post
      loadedId.value = id
      state.value = 'ready'
    },
    () => {
      if (Number(props.postId) !== id) {
        return
      }

      state.value = 'error'
    }
  )
}

const show = (anchorEl_) => {
  if (!anchorEl_) {
    return
  }

  cancelHide()
  clearTimeout(showTimer)

  anchorEl = anchorEl_
  rect = anchorEl.getBoundingClientRect()

  // данные уже загружены для этого поста — показываем сразу
  if (state.value === 'ready' && Number(loadedId.value) === Number(props.postId)) {
    visible.value = true

    return
  }

  showTimer = setTimeout(() => {
    visible.value = true
    load()
  }, SHOW_DELAY)
}

const scheduleHide = () => {
  clearTimeout(showTimer)

  hideTimer = setTimeout(() => {
    visible.value = false
  }, HIDE_DELAY)
}

const cancelHide = () => {
  clearTimeout(hideTimer)
}

const onScrollOrResize = () => {
  if (anchorEl && visible.value) {
    rect = anchorEl.getBoundingClientRect()
  }
}

// родитель вызывает show/scheduleHide через template ref
defineExpose({ show, scheduleHide })

onMounted(() => {
  window.addEventListener('scroll', onScrollOrResize, true)
  window.addEventListener('resize', onScrollOrResize)
})

onBeforeUnmount(() => {
  clearTimeout(showTimer)
  clearTimeout(hideTimer)
  window.removeEventListener('scroll', onScrollOrResize, true)
  window.removeEventListener('resize', onScrollOrResize)
})
</script>

<style scoped>
.reply-map {
  position: fixed;
  z-index: 9999;
  max-height: 70vh;
  overflow-y: auto;
}

.reply-map-status {
  opacity: 0.75;
  font-family: var(--font-diary);
  text-align: center;
  padding: 8px;
}
</style>
