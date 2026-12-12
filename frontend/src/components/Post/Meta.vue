<template>
<div class="post-meta media-box">
  <Poster :poster="poster" :isVerify="isVerify"/>
  <Subject v-if="subject" :subject="subject"/>

  <!-- ✿ дата — записка на скотче -->
  <span class="sticker sticker-date">
    <span class="tape" aria-hidden="true"></span>
    🕰️ {{ datetime }}
  </span>

  <!-- 🌸 борда -->
  <span v-if="board" class="sticker sticker-board">🌸 /{{ board.tag }}/</span>

  <!-- ✨ номер поста -->
  <span class="sticker sticker-id">#{{ id }}</span>

  <!-- наклейки-статусы -->
  <span v-if="isSticky" class="sticker sticker-status" title="Закреплён">📌</span>
  <span v-if="isBumpLimit" class="sticker sticker-status" title="Лимит бампов">🌙</span>
  <span v-if="repliesCount" class="sticker sticker-replies" title="Ответов">💬 {{ repliesCount }}</span>
  <span v-if="isBlocked" class="sticker sticker-blocked" title="Заблокирован">🔒</span>

  <!-- 👮 модерацонное меню -->
  <b-dropdown v-if="isAdminKeyExist && parentId">
    <template #trigger>
      <button class="doodle-btn doodle-admin" type="button" aria-label="Модерация">
        🎀
      </button>
    </template>
    <b-dropdown-item @click="erasePost(id, 'Неприлично! 😡')">Неприлично! 😡</b-dropdown-item>
    <b-dropdown-item @click="erasePost(id, 'Незаконно! 🚔')">Незаконно! 🚔</b-dropdown-item>
    <b-dropdown-item @click="erasePost(id, 'Оффтопик! 🙅')">Оффтопик! 🙅</b-dropdown-item>
  </b-dropdown>

  <!-- 💌 ссылка на тред -->
  <a v-if="isShowButtons && !parentId" :href="'/thread/' + id" @click="selectThread(id, $event)">
    <span class="doodle-btn doodle-thread" title="В тред">💌</span>
  </a>

  <!-- ✂️ удалить свой пост -->
  <button v-if="isPostPasswordExist" class="doodle-btn doodle-delete" type="button" @click="deletePost(id)" title="Удалить">
    ✂️
  </button>

  <!-- 🖊️ ответить -->
  <button v-if="isShowButtons && !isBlocked" class="doodle-btn doodle-reply" type="button" @click="isFormVisible = !isFormVisible" title="Ответить">
    🖊️
  </button>

  <b-modal v-model="isFormVisible">
    <Form v-if="isFormVisible"
          :parent_id="!parentId ? id : parentId"
          :message="`>>${id}\n`"/>
  </b-modal>
</div>
</template>

<script>
import { deletePost } from '../../api/posts'
import { bus } from '../../bus'
import Poster from './Poster.vue'
import Subject from './Subject.vue'
import Form from '../Form.vue'
import { erasePost } from '../../api/posts'
import { getPostPassword, getAdminKey } from '../../utils/storage'

export default {
  name: 'Meta',
  components: {
    Poster, Subject, Form
  },
  props: {
    id: {
      type: Number,
      default: 0
    },
    poster: String,
    subject: String,
    datetime: String,
    isVerify: Boolean,
    isSticky: Boolean,
    isBumpLimit: Boolean,
    repliesCount: {
      type: [Number, Boolean],
      default: false
    },
    parentId: {
      type: [Number, Boolean],
      default: false
    },
    board: Object,
    isShowButtons: {
      type: Boolean,
      default: true
    },
    isBlocked: {
      type: Boolean,
      default: false
    }
  },
  methods: {
    selectThread: function (id, event) {
      event.preventDefault();

      this.$router.push('/thread/' + id);
    },
    deletePost: function (id) {
      if (!confirm('Точно удалить?')) {
        return
      }
      
      const password = localStorage.getItem(id)

      var self = this

      deletePost(id, password).then(() => {
        bus.$emit('thread:updated')
        bus.$emit('board:updated')
      }).catch((error) => {
        self.$buefy.toast.open('Ошибка при удалении')
        console.error(error)
      })
    },
    erasePost: function (id, reason) {
      var key = ''

      if (!this.isAdminKeyExist) {
        key = prompt('Admin key', [''])
      } else {
        key = getAdminKey();
      }

      var self = this

      erasePost(id, reason, key).then(() => {
        bus.$emit('thread:updated')
        bus.$emit('board:updated')
      }).catch((error) => {
        self.$buefy.toast.open('Ошибка при удалении')
        console.error(error)
      })
    }
  },
  computed: {
    isAdminKeyExist: function () {
      return getAdminKey() !== null ? true : false;
    },
    isPostPasswordExist: function () {
      return getPostPassword(this.id) !== null ? true : false;
    }
  },
  data: function () {
    return {
      isFormVisible: false
    }
  },
  mounted: function () {
    bus.$on('form:success', () => this.isFormVisible = false);
  }
}
</script>

<style scoped>
.post-meta {
  align-items: center;
  gap: 6px;
}

/* ===== наклейки-стикеры в стиле альбомчика ===== */
.sticker {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 2px 10px;
  border-radius: 999px;
  font-family: var(--font-diary);
  font-size: 12px;
  line-height: 1.4;
  color: var(--color-diary-text);
  background-color: var(--color-diary-tab-a);
  border: 1.5px dashed var(--color-diary-border);
  box-shadow: 2px 2px 0 var(--color-diary-shadow);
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
  top: -7px;
  left: 50%;
  width: 34px;
  height: 12px;
  transform: translateX(-50%) rotate(2deg);
  background-image: repeating-linear-gradient(
    90deg,
    var(--color-diary-tape-a) 0 8px,
    var(--color-diary-tape-b) 8px 16px
  );
  border-radius: 2px;
  pointer-events: none;
}

/* борда — мятная */
.sticker-board {
  background-color: var(--color-tos-sticky-4-bg);
  color: var(--color-tos-sticky-4-ink);
  transform: rotate(1deg);
}

/* номер поста — сиреневая, чуть криво */
.sticker-id {
  background-color: var(--color-diary-tab-b);
  border-color: var(--color-accent);
  transform: rotate(-2deg);
}

/* ответы — голубые */
.sticker-replies {
  background-color: var(--color-tos-sticky-3-bg);
  color: var(--color-tos-sticky-3-ink);
  border-style: solid;
  border-color: transparent;
}

/* статусы 📌🌙 — просто эмодзи-наклейки */
.sticker-status {
  padding: 2px 6px;
  background-color: var(--color-diary-badge-bg);
  border-style: none;
  box-shadow: none;
  font-size: 14px;
}

/* 🔒 — розовая тревожная */
.sticker-blocked {
  padding: 2px 6px;
  background-color: var(--color-tos-sticky-2-bg);
  color: var(--color-tos-sticky-2-ink);
  border-style: none;
  box-shadow: none;
  font-size: 14px;
}

/* ===== кнопки-наклейки ===== */
.doodle-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  padding: 0;
  border-radius: 50%;
  font-size: 15px;
  line-height: 1;
  cursor: pointer;
  background-color: var(--color-diary-tab-c);
  border: 1.5px dashed var(--color-diary-border);
  box-shadow: 2px 2px 0 var(--color-diary-shadow);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.doodle-btn:hover {
  transform: rotate(-6deg) scale(1.12);
  box-shadow: 3px 3px 0 var(--color-diary-shadow);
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