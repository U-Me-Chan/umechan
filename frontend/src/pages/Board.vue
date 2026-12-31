<template>
  <div class="board">
    <div class="board-header">
      <h1 class="y2k-heading">/{{ tag }}/</h1>
    </div>

    <div v-if="!isMetaBoard">
      <center>
        <b-button type="is-text" @click="isFormVisible = !isFormVisible">Создать тред</b-button>
      </center>
      <b-modal v-model="isFormVisible">
        <Form v-if="isFormVisible" :tag="tag" />
      </b-modal>
    </div>
    <hr v-if="isContentExist" />

    <b-pagination
      v-if="isContentExist"
      v-model="current"
      class="board-paginator"
      :total="count"
      :per-page="perPage"
      range-before="2"
      range-after="2"
      order="is-centered"
      size="is-small"
      @change="init"
    />

    <div class="board-threads">
      <section v-for="post in threads" :key="post.id" class="threads">
        <hr v-if="isContentExist" />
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
          :is-sticky="post.is_sticky"
          :is-blocked="post.is_blocked"
          :reply-links="replyLinks"
        />
      </section>
    </div>

    <hr v-if="isContentExist" />

    <b-pagination
      v-if="isContentExist"
      v-model="current"
      class="board-paginator"
      :total="count"
      :per-page="perPage"
      range-before="2"
      range-after="2"
      order="is-centered"
      size="is-small"
      @change="init"
    />

    <hr v-if="isContentExist" />
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import { useToast } from 'buefy'

import Thread from '../components/Thread.vue'
import Form from '../components/Form.vue'
import { getBoardData } from '../api/boards'
import { registerThread } from '../stores/post_registry'
import { buildReplyLinks } from '../utils/reply_links'
import { on, off, emit } from '../utils/event_bus'

const route = useRoute()
const toast = useToast()

const tag = ref(route.params.tag)
const threads = ref([])
const isFormVisible = ref(false)
const count = ref(0)
const current = ref(1)
const perPage = 20

const title = computed(() => `U III E : /${tag.value}`)
const isContentExist = computed(() => threads.value.length > 0)
const isMetaBoard = computed(() => tag.value.includes('+'))

// анализ загруженных тредов: map id поста -> [id ответивших постов]
const replyLinks = computed(() => {
  const posts = []

  for (const thread of threads.value) {
    posts.push(thread)

    if (Array.isArray(thread.replies)) {
      posts.push(...thread.replies)
    }
  }

  return buildReplyLinks(posts)
})

const onFormSuccess = () => {
  isFormVisible.value = false
  init(0, true)
}

const onBoardUpdated = () => {
  init()
}

// аргумент страницы передаётся b-pagination, но пагинация идёт по current
const init = async (_page, noCache = false) => {
  threads.value = []
  const offset = (current.value - 1) * perPage

  emit('app.loader', [true])

  const params = {
    offset,
    limit: perPage,
    no_board_list: true
  }

  if (noCache) {
    params.no_cache = true
  }

  try {
    const response = await getBoardData(tag.value, params)

    count.value = response.data.payload.count
    threads.value = response.data.payload.posts

    // треды с ответами уже загружены — «карта ответов» по ним не дёргает сервер
    for (const thread of threads.value || []) {
      registerThread(thread)
    }

    tag.value = route.params.tag
    document.title = title.value

    emit('app.loader', [false])
  } catch {
    toast.open('Произошла ошибка при запросе данных с сервера')
    emit('app.loader', [false])
  }
}

watch(
  () => route.path,
  (to, from) => {
    if (to !== from) {
      tag.value = route.params.tag
      current.value = 1
      init()
    }
  }
)

onMounted(() => {
  init()

  on('form:success', onFormSuccess)
  on('board:updated', onBoardUpdated)
})

onBeforeUnmount(() => {
  off('form:success', onFormSuccess)
  off('board:updated', onBoardUpdated)
})
</script>

<style scoped>
.board-header {
  text-align: center;
  margin-top: 10px;
}

.board-header h1 {
  font-size: clamp(28px, 5vw, 44px);
  transform: rotate(-1deg);
}

hr {
  margin: 1rem;
}

.pagination-list li {
  background-color: var(--color-pagination-bg);
}

.media-box {
  margin: 5px;
  display: flex;
  flex-wrap: wrap;
}

.card {
  margin: 5px;
  padding: 10px;
  background-color: var(--color-card-bg);
}

.board-threads {
  overflow-wrap: anywhere;
}

.board-paginator {
  margin-bottom: unset;
}
</style>
