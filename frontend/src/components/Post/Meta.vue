<template>
  <div class="post-meta media-box">
    <Poster :poster="poster" :isVerify="isVerify" />
    <Subject v-if="subject" :subject="subject" />

    <!-- ✿ дата — записка на скотче -->
    <span class="sticker sticker-date"
      ><i class="tape" aria-hidden="true"></i>🕰️ {{ datetime }}</span
    >
    <!-- 🌸 борда -->
    <span v-if="board" class="sticker sticker-board">🌸 /{{ board.tag }}/</span>
    <!-- ✨ номер поста -->
    <span class="sticker sticker-id">#{{ id }}</span>

    <!-- наклейки-статусы: 📌 🌙 💬 🔒 -->
    <span v-for="s in statuses" :key="s.title" class="sticker" :class="s.cls" :title="s.title">
      {{ s.icon }}{{ s.text ? ' ' + s.text : '' }}
    </span>

    <!-- 👮 модерацонное меню -->
    <b-dropdown v-if="!isPreview && isAdminKeyExist && parentId">
      <template #trigger>
        <button class="doodle-btn doodle-admin" type="button" aria-label="Модерация">🎀</button>
      </template>
      <b-dropdown-item v-for="r in reasons" :key="r" @click="erasePost(id, r)">{{
        r
      }}</b-dropdown-item>
    </b-dropdown>

    <!-- 💌 ссылка на тред -->
    <a
      v-if="isShowButtons && !parentId"
      class="doodle-btn doodle-thread"
      title="В тред"
      :href="'/thread/' + id"
      @click="selectThread(id, $event)"
      >💌</a
    >

    <!-- ✂️ удалить свой пост -->
    <button
      v-if="!isPreview && isPostPasswordExist"
      class="doodle-btn doodle-delete"
      type="button"
      title="Удалить"
      @click="removePost"
    >
      ✂️
    </button>

    <!-- 🖊️ ответить -->
    <button
      v-if="isShowButtons && !isBlocked"
      class="doodle-btn doodle-reply"
      type="button"
      title="Ответить"
      @click="isFormVisible = !isFormVisible"
    >
      🖊️
    </button>

    <b-modal v-model="isFormVisible">
      <Form v-if="isFormVisible" :parent_id="!parentId ? id : parentId" :message="`>>${id}\n`" />
    </b-modal>
  </div>
</template>

<script>
import { deletePost, erasePost } from '../../api/posts'
import { bus } from '../../bus'
import Poster from './Poster.vue'
import Subject from './Subject.vue'
import Form from '../Form.vue'
import postPasswordStorage from '../../stores/post_password'
import adminKeyStorage from '../../stores/admin_key'

export default {
  name: 'Meta',
  components: { Poster, Subject, Form },
  props: {
    id: { type: Number, default: 0 },
    poster: String,
    subject: String,
    datetime: String,
    isVerify: Boolean,
    isSticky: Boolean,
    isBumpLimit: Boolean,
    repliesCount: { type: [Number, Boolean], default: false },
    parentId: { type: [Number, Boolean], default: false },
    board: Object,
    isShowButtons: { type: Boolean, default: true },
    // режим превью: без интерактивных элементов
    isPreview: { type: Boolean, default: false },
    isBlocked: { type: Boolean, default: false }
  },
  data: () => ({
    isFormVisible: false,
    reasons: ['Неприлично! 😡', 'Незаконно! 🚔', 'Оффтопик! 🙅']
  }),
  computed: {
    isAdminKeyExist: () => adminKeyStorage.isExist(),
    isPostPasswordExist() {
      return postPasswordStorage.isExist(this.id)
    },
    statuses() {
      const s = []

      if (this.isSticky) s.push({ icon: '📌', title: 'Закреплён', cls: 'sticker-status' })
      if (this.isBumpLimit) s.push({ icon: '🌙', title: 'Лимит бампов', cls: 'sticker-status' })
      if (this.repliesCount)
        s.push({ icon: '💬', text: this.repliesCount, title: 'Ответов', cls: 'sticker-replies' })
      if (this.isBlocked) s.push({ icon: '🔒', title: 'Заблокирован', cls: 'sticker-blocked' })

      return s
    }
  },
  methods: {
    onFormSuccess() {
      this.isFormVisible = false
    },
    selectThread(id, e) {
      e.preventDefault()
      this.$router.push('/thread/' + id)
    },
    removePost() {
      if (confirm('Точно удалить?')) {
        deletePost(this.id, postPasswordStorage.get(this.id)).then(this.updated).catch(this.failed)
      }
    },
    erasePost(id, reason) {
      const key = adminKeyStorage.isExist() ? adminKeyStorage.get() : prompt('Admin key', [''])

      erasePost(id, reason, key).then(this.updated).catch(this.failed)
    },
    updated() {
      bus.$emit('thread:updated')
      bus.$emit('board:updated')
    },
    failed() {
      this.$buefy.toast.open('Ошибка при удалении')
    }
  },
  mounted() {
    bus.$on('form:success', this.onFormSuccess)
  },
  beforeDestroy() {
    bus.$off('form:success', this.onFormSuccess)
  }
}
</script>

<style scoped>
.post-meta {
  align-items: center;
  gap: 4px;
  margin: 2px 5px;
}

/* ужимаем теги автора/сабъекта (buefy) */
.post-meta ::v-deep .tag {
  height: auto;
  padding: 0.1em 0.5em;
  font-size: 10px;
  line-height: 1.4;
}

/* ===== наклейки-стикеры в стиле альбомчика ===== */
.sticker {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 1px 7px;
  border-radius: 999px;
  font-family: var(--font-diary);
  font-size: 11px;
  line-height: 1.3;
  color: var(--color-diary-text);
  background-color: var(--color-diary-tab-a);
  border: 1px dashed var(--color-diary-border);
  box-shadow: 1px 1px 0 var(--color-diary-shadow);
  white-space: nowrap;
}

/* дата — как записка на скотче */
.sticker-date {
  position: relative;
  background-color: var(--color-tos-sticky-1-bg);
  color: var(--color-tos-sticky-1-ink);
  border-style: solid;
  border-color: transparent;
  transform: rotate(-1.5deg);
}

.tape {
  position: absolute;
  top: -5px;
  left: 50%;
  width: 26px;
  height: 9px;
  transform: translateX(-50%) rotate(2deg);
  background-image: repeating-linear-gradient(
    90deg,
    var(--color-diary-tape-a) 0 8px,
    var(--color-diary-tape-b) 8px 16px
  );
  border-radius: 2px;
  pointer-events: none;
}

.sticker-board {
  background-color: var(--color-tos-sticky-4-bg);
  color: var(--color-tos-sticky-4-ink);
  transform: rotate(1deg);
}
.sticker-id {
  background-color: var(--color-diary-tab-b);
  border-color: var(--color-accent);
  transform: rotate(-2deg);
}

/* компактные наклейки без рамки и тени */
.sticker-replies,
.sticker-status,
.sticker-blocked {
  padding: 0 5px;
  font-size: 12px;
  border-style: none;
  box-shadow: none;
}
.sticker-replies {
  background-color: var(--color-tos-sticky-3-bg);
  color: var(--color-tos-sticky-3-ink);
}
.sticker-status {
  background-color: var(--color-diary-badge-bg);
}
.sticker-blocked {
  background-color: var(--color-tos-sticky-2-bg);
  color: var(--color-tos-sticky-2-ink);
}

/* ===== кнопки-наклейки ===== */
.doodle-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  padding: 0;
  text-decoration: none;
  border-radius: 50%;
  font-size: 13px;
  line-height: 1;
  cursor: pointer;
  background-color: var(--color-diary-tab-c);
  border: 1px dashed var(--color-diary-border);
  box-shadow: 1px 1px 0 var(--color-diary-shadow);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.doodle-btn:hover {
  transform: rotate(-6deg) scale(1.12);
  box-shadow: 2px 2px 0 var(--color-diary-shadow);
}

.doodle-admin {
  background-color: var(--color-tos-sticky-2-bg);
}
.doodle-thread {
  background-color: var(--color-tos-sticky-4-bg);
}
.doodle-delete {
  background-color: var(--color-tos-sticky-1-bg);
}
.doodle-reply {
  background-color: var(--color-diary-tab-a);
}

/* dropdown-trigger от buefy оборачивает кнопку в div */
.dropdown .doodle-btn {
  margin-top: -2px;
}

@media (prefers-reduced-motion: reduce) {
  .doodle-btn {
    transition: none;
  }
  .doodle-btn:hover {
    transform: none;
  }
}
</style>
