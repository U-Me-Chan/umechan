<template>
  <div class="thread" v-if="post" ref="thread-top" id="thread-top">
    <h3 class="y2k-terminal thread-title">/{{ post.board.tag }}/:{{ post.subject ?? '...' }}</h3>

    <Thread
      :board="post.board"
      :id="post.id"
      :poster="post.poster"
      :isVerify="post.is_verify"
      :subject="post.subject"
      :parentId="post.parent_id"
      :datetime="post.datetime"
      :message="post.truncated_message"
      :images="post.media.images"
      :youtubes="post.media.youtubes"
      :videos="post.media.videos"
      :replies="post.replies"
      :repliesCount="post.replies_count"
      :isBumpLimitReached="post.bump_limit_reached"
      :isSticky="post.is_sticky"
      :reply-links="replyLinks"
    />
  </div>
</template>

<script>
import { bus } from '../bus'
import { getThreadData } from '../api/posts'
import { registerThread } from '../stores/post_registry'
import { buildReplyLinks } from '../utils/reply_links'
import Thread from '../components/Thread.vue'

export default {
  name: 'ThreadPage',
  components: {
    Thread
  },
  methods: {
    onFormSuccess: function () {
      this.init()
    },
    onThreadUpdated: function () {
      this.init()
    },
    init: function () {
      var self = this

      bus.$emit('app.loader', [true])

      getThreadData(this.id)
        .then((response) => {
          self.post = response.data.payload.thread_data

          if (self.post.parent_id !== null) {
            self.$router.push('/thread/' + self.post.parent_id + '/#' + self.id)

            return
          }

          // посты треда уже загружены — превью по ним не дёргает сервер
          registerThread(self.post)

          // анализ треда: ссылки-ответы под каждым постом
          self.replyLinks = buildReplyLinks([self.post].concat(self.post.replies || []))

          bus.$emit('boards.update', [self.post.board.tag])
          bus.$emit('app.loader', [false])

          document.title = '/' + self.post.board.tag + '/' + self.post.subject + ':' + self.post.id
        })
        .catch((error) => {
          self.$buefy.toast.open(`Произошла ошибка при запросе данных треда: ${error}`)
          bus.$emit('app.loader', [false])
        })
    },
    scrollTo: function (section) {
      if (section === '') {
        return
      }

      var el = window.document.getElementById(section)

      if (el == null) {
        return
      }

      this.$nextTick(() => el.scrollIntoView())

      el.classList.add('post-active')
    }
  },
  created: function () {
    this.id = this.$route.params.id
    this.init()

    bus.$on('form:success', this.onFormSuccess)
    bus.$on('thread:updated', this.onThreadUpdated)
  },
  beforeDestroy: function () {
    bus.$off('form:success', this.onFormSuccess)
    bus.$off('thread:updated', this.onThreadUpdated)
  },
  updated: function () {
    var section = this.$router.currentRoute.hash.replace('#', '')

    this.scrollTo(section, 'post')
  },
  watch: {
    $route: function (to, from) {
      if (to !== from) {
        this.id = this.$route.params.id
        this.init()

        var section = this.$router.currentRoute.hash.replace('#', '')
        this.scrollTo(section, 'post')
      }
    }
  },
  data: function () {
    return {
      id: false,
      post: false,
      // map: id поста -> [id ответивших постов]
      replyLinks: {}
    }
  }
}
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
  /* background-color: var(--color-surface); */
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
