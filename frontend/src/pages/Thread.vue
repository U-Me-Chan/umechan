<template>
  <div v-if="post" id="thread-top" ref="threadTop" class="thread">
    <h3 class="y2k-terminal thread-title">/{{ post.board.tag }}/:{{ post.subject ?? '...' }}</h3>

    <Thread
      :id="post.id"
      :board="post.board"
      :poster="post.poster"
      :is-verify="post.is_verify"
      :subject="post.subject"
      :parent-id="post.parent_id"
      :datetime="post.datetime"
      :message="post.truncated_message"
      :images="post.media.images"
      :youtubes="post.media.youtubes"
      :videos="post.media.videos"
      :replies="post.replies"
      :replies-count="post.replies_count"
      :is-bump-limit-reached="post.bump_limit_reached"
      :reply-links="replyLinks"
    />
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onUpdated, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'buefy'

import Thread from '../components/Thread.vue'
import { getThreadData } from '../api/posts'
import { registerThread } from '../stores/post_registry'
import { buildReplyLinks } from '../utils/reply_links'
import { on, off, emit } from '../utils/event_bus'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const threadTop = ref(null)

const id = ref(route.params.id)
const post = ref(null)
// map: id поста -> [id ответивших постов]
const replyLinks = ref({})

const onFormSuccess = () => {
  init()
}

const onThreadUpdated = () => {
  init()
}

const init = async () => {
  emit('app.loader', [true])

  try {
    const response = await getThreadData(id.value)
    const threadData = response.data.payload.thread_data

    if (threadData.parent_id !== null) {
      router.push(`/thread/${threadData.parent_id}/#${id.value}`)

      return
    }

    post.value = threadData

    // посты треда уже загружены — превью по ним не дёргает сервер
    registerThread(threadData)

    // анализ треда: ссылки-ответы под каждым постом
    replyLinks.value = buildReplyLinks([threadData].concat(threadData.replies || []))

    emit('boards.update', [threadData.board.tag])
    emit('app.loader', [false])

    document.title = `/${threadData.board.tag}/${threadData.subject}:${threadData.id}`
  } catch (error) {
    toast.open(`Произошла ошибка при запросе данных треда: ${error}`)
    emit('app.loader', [false])
  }
}

const scrollTo = (section) => {
  if (!section) {
    return
  }

  const el = document.getElementById(section)

  if (!el) {
    return
  }

  el.scrollIntoView()
  el.classList.add('post-active')
}

const scrollToHash = () => {
  scrollTo(route.hash.replace('#', ''))
}

watch(
  () => route.fullPath,
  () => {
    id.value = route.params.id
    init()
    scrollToHash()
  }
)

onUpdated(() => {
  scrollToHash()
})

onMounted(() => {
  init()

  on('form:success', onFormSuccess)
  on('thread:updated', onThreadUpdated)
})

onBeforeUnmount(() => {
  off('form:success', onFormSuccess)
  off('thread:updated', onThreadUpdated)
})
</script>

<style>
.toggle-form {
  cursor: pointer;
  font-weight: bold;
  padding: 5px;
  background-color: var(--color-toggle-form-bg);
  color: var(--color-toggle-form-text);
  text-align: center;
  width: 95%;
  border: 1px var(--color-toggle-form-border) solid;
}

.toggle-form:hover {
  color: var(--color-link-hover);
}

h3 {
  font-size: 20px;
  text-align: center;
  margin-top: 10px;
}

.thread-title {
  display: block;
}

.thread {
  margin-top: 0;
  overflow-wrap: anywhere;
  max-width: 1280px;
}

.post-reply {
  background-color: var(--color-card-bg);
}

.card {
  margin: 5px;
  padding: 10px;
  background-color: var(--color-card-bg);
}

.post-active {
  border: 3px dotted var(--color-tos-title-a);
}
</style>
