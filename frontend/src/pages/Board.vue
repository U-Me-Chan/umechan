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
      class="board-paginator"
      v-if="isContentExist"
      :total="count"
      :current="current"
      :per-page="perPage"
      v-model="current"
      v-on:change="init"
      rangeBefore="2"
      rangeAfter="2"
      order="is-centered"
      size="is-small"
    >
    </b-pagination>

    <div class="board-threads">
      <section class="threads" v-for="post in threads" :key="post.id">
        <hr v-if="isContentExist" />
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
          :isBlocked="post.is_blocked"
          :reply-links="replyLinks"
        />
      </section>
    </div>

    <hr v-if="isContentExist" />

    <b-pagination
      class="board-paginator"
      v-if="isContentExist"
      :total="count"
      :current="current"
      :per-page="perPage"
      v-model="current"
      v-on:change="init"
      rangeBefore="2"
      rangeAfter="2"
      order="is-centered"
      size="is-small"
    >
    </b-pagination>

    <hr v-if="isContentExist" />
  </div>
</template>

<script>
import { bus } from '../bus'
import Thread from '../components/Thread.vue'
import Form from '../components/Form.vue'
import { getBoardData } from '../api/boards'
import { registerThread } from '../stores/post_registry'
import { buildReplyLinks } from '../utils/reply_links'

export default {
  name: 'Board',
  components: {
    Thread,
    Form
  },
  data: function () {
    return {
      tag: null,
      name: '',
      threads: [],
      isFormVisible: false,
      count: 0,
      current: 1,
      perPage: 20,
      tags: [],
      selectedTags: []
    }
  },
  mounted: function () {
    bus.$on('form:success', this.onFormSuccess)
  },
  created: function () {
    this.tag = this.$route.params.tag
    this.init()

    bus.$on('board:updated', this.onBoardUpdated)
  },
  beforeDestroy: function () {
    bus.$off('form:success', this.onFormSuccess)
    bus.$off('board:updated', this.onBoardUpdated)
  },
  computed: {
    title: function () {
      return 'U III E : /' + this.tag
    },
    isContentExist: function () {
      if (this.threads.length === 0) {
        return false
      }

      return true
    },
    isMetaBoard: function () {
      if (this.tag.search(/\+/) !== -1) {
        return true
      }

      return false
    },
    // анализ загруженных тредов: map id поста -> [id ответивших постов]
    replyLinks: function () {
      const posts = []

      for (const thread of this.threads) {
        posts.push(thread)

        if (Array.isArray(thread.replies)) {
          posts.push(...thread.replies)
        }
      }

      return buildReplyLinks(posts)
    }
  },
  methods: {
    onFormSuccess: function () {
      this.isFormVisible = false
      this.init(0, true)
    },
    onBoardUpdated: function () {
      this.init()
    },
    selectThread: function (id) {
      this.$router.push('/thread/' + id)
    },
    init: function (page, no_cache = false) {
      this.threads = []
      var self = this
      var offset = (this.current - 1) * this.perPage
      bus.$emit('app.loader', [true])

      const params = {
        offset: offset,
        limit: this.perPage,
        no_board_list: true
      }

      if (no_cache) {
        params.no_cache = true
      }

      getBoardData(this.tag, params)
        .then((response) => {
          self.count = response.data.payload.count
          self.threads = response.data.payload.posts

          // треды с ответами уже загружены — «карта ответов» по ним не дёргает сервер
          ;(self.threads || []).forEach((thread) => registerThread(thread))
          self.tag = self.$route.params.tag
          self.name = response.data.payload.name
          document.title = self.title
          bus.$emit('app.loader', [false])
        })
        .catch(() => {
          self.$buefy.toast.open('Произошла ошибка при запросе данных с сервера')
          bus.$emit('app.loader', [false])
        })
    }
  },
  watch: {
    $route: function (to, from) {
      if (to.path !== from.path) {
        this.tag = this.$route.params.tag
        this.current = 1
        this.init()
      }
    }
  }
}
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
