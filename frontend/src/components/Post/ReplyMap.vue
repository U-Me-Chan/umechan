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
      :is-preview="true"
      :id="Number(post.id)"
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

<script>
import { resolvePost, getReplyLinksFor } from '../../stores/post_registry'

const SHOW_DELAY = 350 // мс до показа, чтобы не мелькало при проходе мимо
const HIDE_DELAY = 250 // мс на переход курсора в попап
const WIDTH = 420
const ESTIMATED_HEIGHT = 360

export default {
  name: 'ReplyMap',
  components: {
    // ленивый импорт разрывает циклическую зависимость Post <-> ReplyMap
    Post: () => import('../Post.vue')
  },
  props: {
    postId: Number
  },
  data: function () {
    return {
      visible: false,
      state: 'idle', // idle | loading | ready | error
      post: null,
      loadedId: null,
      anchorEl: null,
      rect: null,
      showTimer: null,
      hideTimer: null
    }
  },
  computed: {
    // 💬 ссылки на ответивших посты — чтобы читать цепочку прямо в превью
    replyLinks: function () {
      return this.post ? getReplyLinksFor(this.post) : []
    },
    positionStyle: function () {
      if (!this.rect) {
        return {}
      }

      const style = { width: WIDTH + 'px' }
      const viewportWidth = window.innerWidth
      const viewportHeight = window.innerHeight

      // горизонталь: не вылезаем за правый край
      let left = this.rect.left

      if (left + WIDTH > viewportWidth - 8) {
        left = Math.max(8, viewportWidth - WIDTH - 8)
      }

      style.left = left + 'px'

      // вертикаль: снизу якоря, а если не влезает — сверху
      const fitsBelow = this.rect.bottom + ESTIMATED_HEIGHT <= viewportHeight
      const fitsAbove = this.rect.top > ESTIMATED_HEIGHT

      if (!fitsBelow && fitsAbove) {
        style.bottom = viewportHeight - this.rect.top + 6 + 'px'
      } else {
        style.top = this.rect.bottom + 6 + 'px'
      }

      return style
    }
  },
  methods: {
    mediaOf: function (kind) {
      const media = this.post && this.post.media ? this.post.media : null

      return media && Array.isArray(media[kind]) ? media[kind] : []
    },
    show: function (anchorEl) {
      if (!anchorEl) {
        return
      }

      this.cancelHide()
      clearTimeout(this.showTimer)

      this.anchorEl = anchorEl
      this.rect = anchorEl.getBoundingClientRect()

      // данные уже загружены для этого поста — показываем сразу
      if (this.state === 'ready' && Number(this.loadedId) === Number(this.postId)) {
        this.visible = true

        return
      }

      const self = this

      this.showTimer = setTimeout(function () {
        self.visible = true
        self.load()
      }, SHOW_DELAY)
    },
    load: function () {
      const id = Number(this.postId)

      if (!id || (this.state === 'loading' && Number(this.loadedId) === id)) {
        return
      }

      this.state = 'loading'
      const self = this

      resolvePost(id).then(
        function (result) {
          if (Number(self.postId) !== id) {
            return
          }

          self.post = result.post
          self.loadedId = id
          self.state = 'ready'
        },
        function () {
          if (Number(self.postId) !== id) {
            return
          }

          self.state = 'error'
        }
      )
    },
    scheduleHide: function () {
      clearTimeout(this.showTimer)

      const self = this

      this.hideTimer = setTimeout(function () {
        self.visible = false
      }, HIDE_DELAY)
    },
    cancelHide: function () {
      clearTimeout(this.hideTimer)
    },
    onScrollOrResize: function () {
      if (this.anchorEl && this.visible) {
        this.rect = this.anchorEl.getBoundingClientRect()
      }
    }
  },
  mounted: function () {
    window.addEventListener('scroll', this.onScrollOrResize, true)
    window.addEventListener('resize', this.onScrollOrResize)
  },
  beforeDestroy: function () {
    clearTimeout(this.showTimer)
    clearTimeout(this.hideTimer)
    window.removeEventListener('scroll', this.onScrollOrResize, true)
    window.removeEventListener('resize', this.onScrollOrResize)
  }
}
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
