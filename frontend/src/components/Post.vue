<template>
  <div :id="id" :ref="id" class="post card">
    <Meta
      :id="id"
      :poster="poster"
      :subject="subject"
      :datetime="datetime"
      :is-verify="isVerify"
      :parent-id="parentId"
      :is-sticky="isSticky"
      :board="board"
      :replies-count="repliesCount"
      :is-bump-limit="isBumpLimit"
      :is-blocked="isBlocked"
      :is-show-buttons="!isPreview"
      :is-preview="isPreview"
    />
    <div class="post-body">
      <Media :images="images" :youtubes="youtubes" :videos="videos" @media:open="onMediaOpen" />
      <Message :message="message" />
    </div>

    <!-- 💬 ссылки на посты, ответившие на этот (работают и внутри превью — для чтения цепочки) -->
    <div
      v-if="replyLinks && replyLinks.length"
      class="post-reply-links"
      @mouseover="onReplyLinkOver"
      @mouseout="onReplyLinkOut"
    >
      <span class="prl-label">💬 Ответы:</span>
      <a
        v-for="rid in replyLinks"
        :key="rid"
        class="reply-link prl-item"
        :data-parent-id="rid"
        @click.prevent="openReplyTarget(rid)"
        >>{{ rid }}</a
      >
    </div>

    <!-- 🗺️ превью поста по наведению на ссылку-ответ -->
    <ReplyMap ref="replyMap" :post-id="hoveredPostId" />

    <b-modal v-model="isPlayerVisible">
      <MediaPlayer
        v-if="isPlayerVisible"
        :post-files="playerFiles"
        :start-file-index="playerStartIndex"
      />
    </b-modal>

    <span v-if="id" class="note-doodle" aria-hidden="true">{{ doodles[id % doodles.length] }}</span>
  </div>
</template>

<script setup>
import { ref, computed, useTemplateRef } from 'vue'
import { useRouter } from 'vue-router'

import Message from './Post/Message.vue'
import Meta from './Post/Meta.vue'
import Media from './Post/Media.vue'
import ReplyMap from './Post/ReplyMap.vue'
import MediaPlayer from './MediaPlayer.vue'

import { useReplyLinkPreview } from '../composables/use_reply_link_preview'

const props = defineProps({
  id: { type: Number, default: null },
  poster: { type: String, default: null },
  subject: { type: String, default: null },
  datetime: { type: String, default: null },
  message: { type: String, default: null },
  images: { type: Array, default: () => [] },
  youtubes: { type: Array, default: () => [] },
  videos: { type: Array, default: () => [] },
  isVerify: { type: Boolean, default: false },
  isSticky: { type: Boolean, default: false },
  isBlocked: { type: Boolean, default: false },
  isBumpLimit: { type: Boolean, default: false },
  repliesCount: { type: [Number, Boolean], default: false },
  parentId: { type: [Boolean, Number], default: false },
  board: { type: Object, default: null },
  // id постов, ответивших на этот (строятся анализом треда при загрузке)
  replyLinks: { type: Array, default: null },
  // корневой тред — для перехода по ссылке-ответу
  threadId: { type: Number, default: 0 },
  // режим превью: без кнопок действий и вложенных превью
  isPreview: { type: Boolean, default: false }
})

const router = useRouter()
const replyMap = useTemplateRef('replyMap')

const doodles = ['♡', '☆', '❀', '✧', '⋆˚', '🌸']
const isPlayerVisible = ref(false)
const playerStartIndex = ref(0)

const { hoveredPostId, onReplyLinkOver, onReplyLinkOut } = useReplyLinkPreview(replyMap)

// Файлы поста для плеера: сначала картинки, потом видео (порядок совпадает с Media.vue)
const playerFiles = computed(() => {
  const images = props.images.map((image) => ({ type: 'image', link: image.link }))
  const videos = props.videos.map((video) => ({ type: 'video', link: video.link }))

  return [...images, ...videos]
})

const openReplyTarget = (postId) => {
  // в превью threadId неизвестен — ведём на сам пост, страница треда
  // сама редиректнет на корень с якорем
  if (!props.threadId) {
    router.push(`/thread/${postId}`)

    return
  }

  router.push(`/thread/${props.threadId}/#${postId}`)
}

const onMediaOpen = (payload) => {
  // в режиме превью медиа только показываем, плеер не открываем
  if (props.isPreview || !playerFiles.value.length) {
    return
  }

  const offset = payload.type === 'video' ? props.images.length : 0

  playerStartIndex.value = Math.min(offset + payload.index, playerFiles.value.length - 1)
  isPlayerVisible.value = true
}
</script>

<style scoped>
.card {
  position: relative;
  margin: 5px;
  padding: 10px;
  background-color: var(--color-card-bg);
}

.note-doodle {
  position: absolute;
  right: 10px;
  top: 26px;
  font-size: 20px;
  opacity: 0.7;
  transform: rotate(12deg);
}

.post-body {
  margin-top: 10px;
  display: flex;
  flex-direction: column;
}

.post-reply-links {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
  font-family: var(--font-diary);
  font-size: 10px;
}

.prl-label {
  opacity: 0.7;
}

.prl-item {
  cursor: pointer;
}
</style>
