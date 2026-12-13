<template>
  <div class="post card" :id="id" :ref="id">
    <Meta
      :id="id"
      :poster="poster"
      :subject="subject"
      :datetime="datetime"
      :isVerify="isVerify"
      :parentId="parentId"
      :isSticky="isSticky"
      :board="board"
      :repliesCount="repliesCount"
      :isBumpLimit="isBumpLimit"
      :isBlocked="isBlocked"
      :isShowButtons="!isPreview"
      :isPreview="isPreview"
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
        :postFiles="playerFiles"
        :startFileIndex="playerStartIndex"
      />
    </b-modal>

    <span v-if="id" class="note-doodle" aria-hidden="true">{{ doodles[id % doodles.length] }}</span>
  </div>
</template>

<script>
import Message from './Post/Message.vue'
import Meta from './Post/Meta.vue'
import Media from './Post/Media.vue'
import ReplyMap from './Post/ReplyMap.vue'
import MediaPlayer from '../pages/MediaPlayer.vue'
import { replyLinkPreview } from '../mixins/reply_link_preview'

export default {
  name: 'Post',
  components: {
    Message,
    Meta,
    Media,
    ReplyMap,
    MediaPlayer
  },
  mixins: [replyLinkPreview],
  data: function () {
    return {
      doodles: ['♡', '☆', '❀', '✧', '⋆˚', '🌸'],
      isPlayerVisible: false,
      playerStartIndex: 0
    }
  },
  computed: {
    // Файлы поста для плеера: сначала картинки, потом видео (порядок совпадает с Media.vue)
    playerFiles: function () {
      const images = (this.images || []).map((image) => ({ type: 'image', link: image.link }))
      const videos = (this.videos || []).map((video) => ({ type: 'video', link: video.link }))

      return [...images, ...videos]
    }
  },
  methods: {
    openReplyTarget: function (postId) {
      // в превью threadId неизвестен — ведём на сам пост, страница треда
      // сама редиректнет на корень с якорем
      if (!this.threadId) {
        this.$router.push('/thread/' + postId)

        return
      }

      this.$router.push('/thread/' + this.threadId + '/#' + postId)
    },
    onMediaOpen: function (payload) {
      // в режиме превью медиа только показываем, плеер не открываем
      if (this.isPreview || !this.playerFiles.length) {
        return
      }

      const offset = payload.type === 'video' ? (this.images || []).length : 0

      this.playerStartIndex = Math.min(offset + payload.index, this.playerFiles.length - 1)
      this.isPlayerVisible = true
    }
  },
  props: {
    id: Number,
    poster: String,
    subject: String,
    datetime: String,
    message: String,
    images: Array,
    youtubes: Array,
    videos: Array,
    isVerify: {
      type: Boolean,
      default: false
    },
    isSticky: {
      type: Boolean,
      default: false
    },
    isBlocked: {
      type: Boolean,
      default: false
    },
    isBumpLimit: {
      type: Boolean,
      default: false
    },
    repliesCount: {
      type: [Number, Boolean],
      default: false
    },
    parentId: {
      type: [Boolean, Number],
      default: false
    },
    board: Object,
    // id постов, ответивших на этот (строятся анализом треда при загрузке)
    replyLinks: {
      type: Array,
      default: null
    },
    // корневой тред — для перехода по ссылке-ответу
    threadId: {
      type: Number,
      default: 0
    },
    // режим превью: без кнопок действий и вложенных превью
    isPreview: {
      type: Boolean,
      default: false
    }
  }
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
