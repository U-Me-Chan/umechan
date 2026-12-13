<template>
  <div id="app">
    <div class="layout-wrap">
      <aside class="diary-sidebar">
        <nav class="diary-tabs" aria-label="Доски">
          <span class="diary-tape" aria-hidden="true"></span>
          <a
            :href="`/board/${board.tag}`"
            class="diary-tab"
            v-for="board in boards"
            @click="selectBoard(board.tag, $event)"
            :key="board.id"
            v-bind:class="{ active: tag === board.tag }"
            :title="board.name"
          >
            <span class="diary-tab-icon" aria-hidden="true">{{ board.icon || '📋' }}</span>
            <span class="diary-tab-name">{{ board.name }}</span>
            <span class="diary-tab-count" v-if="board.new_posts_count"
              >+{{ board.new_posts_count }}</span
            >
          </a>

          <a
            href="#"
            class="diary-tab diary-theme-toggle"
            @click.prevent="toggleTheme"
            :title="isDark ? 'Включить светлую тему' : 'Включить тёмную тему'"
          >
            <span class="diary-tab-icon" aria-hidden="true">{{ isDark ? '☀️' : '🌙' }}</span>
            <span class="diary-tab-name">
              {{ isDark ? 'Светлая тема' : 'Тёмная тема' }}
            </span>
          </a>
        </nav>
      </aside>

      <div class="page-column">
        <main class="columns-wrap">
          <div class="main-content">
            <b-loading :can-cancel="true" v-model="isLoading" :isFullPage="true"></b-loading>
            <router-view />
          </div>

          <div class="side-content-fixed">
            <div class="radios-panel-wrap">
              <Radio class="radio-content" />
            </div>
          </div>
        </main>
      </div>
    </div>

    <footer class="footer-wrap">
      <div class="footer-content has-text-centered">
        <p><strong>U III E</strong> 2011-2077</p>
      </div>
    </footer>
  </div>
</template>

<script>
import { bus } from '../bus'
import Radio from '../components/Radio/Radio.vue'
import { getBoardList } from '../api/boards'
import themeStore from '../stores/theme'

export default {
  name: 'App',
  components: {
    Radio
  },
  data: function () {
    return {
      boards: [],
      tag: '',
      isLoading: false,
      title: 'U III E',
      isDark: themeStore.state.current === 'light',
      refreshInterval: null
    }
  },
  created: function () {
    this.updateData()
    document.title = this.title

    this.refreshInterval = setInterval(() => this.updateData(), 30000)
  },
  mounted: function () {
    bus.$on('boards.update', this.onBoardsUpdate)
    bus.$on('app.loader', this.onAppLoader)
  },
  beforeDestroy: function () {
    clearInterval(this.refreshInterval)

    bus.$off('boards.update', this.onBoardsUpdate)
    bus.$off('app.loader', this.onAppLoader)
  },
  methods: {
    onBoardsUpdate: function (params) {
      this.tag = params[0]
    },
    onAppLoader: function (args) {
      this.isLoading = args[0]
    },
    toggleTheme: function () {
      this.isDark = !this.isDark
    },
    selectBoard: function (tag, event) {
      event.preventDefault()
      this.tag = tag
      this.$router.push('/board/' + tag)
    },
    updateData: function () {
      var self = this

      getBoardList()
        .then((response) => {
          self.boards = response.data.payload.boards
        })
        .catch(() => {
          self.$buefy.toast.open('Произошла ошибка при запросе данных с сервера')
        })
    }
  },
  watch: {
    isDark() {
      themeStore.toggle()
    }
  }
}
</script>

<style>
html {
  background-color: var(--color-bg) !important;
  background-repeat: repeat;
}
#app {
  font-family: 'Segoe Script', 'Bradley Hand', 'Comic Sans MS', 'Comic Neue', cursive;
  -webkit-font-smoothing: antialiased;
  -moz-osx-font-smoothing: grayscale;
}

p {
  margin: 10px;
}

/* ===== Layout: diary sidebar on the left ===== */
.layout-wrap {
  display: flex;
  align-items: flex-start;
  gap: 0 14px;
}

.page-column {
  flex: 1 1 auto;
  min-width: 0;
}

.diary-sidebar {
  position: sticky;
  top: 12px;
  flex: 0 0 auto;
  width: 224px;
  padding: 8px 6px 8px 8px;
  z-index: 30;
}

/* ===== Girl diary tabs ===== */
.diary-tabs {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 9px;
  padding: 22px 12px 16px 24px;
  background-color: var(--color-diary-bg);
  border: 2px solid var(--color-diary-border);
  border-radius: 6px 20px 20px 6px;
  box-shadow: 3px 4px 0 var(--color-diary-shadow);
  font-family: var(--font-diary);
}

/* notebook spine holes */
.diary-tabs::before {
  content: '';
  position: absolute;
  left: 8px;
  top: 16px;
  bottom: 16px;
  width: 6px;
  background-image: radial-gradient(
    circle at 3px 3px,
    var(--color-diary-hole) 2.5px,
    transparent 3px
  );
  background-size: 6px 17px;
  background-repeat: repeat-y;
}

/* washi tape on top */
.diary-tape {
  position: absolute;
  top: -9px;
  left: 50%;
  transform: translateX(-50%) rotate(-3deg);
  width: 86px;
  height: 20px;
  background: repeating-linear-gradient(
    45deg,
    var(--color-diary-tape-a) 0 8px,
    var(--color-diary-tape-b) 8px 16px
  );
  border-radius: 2px;
  box-shadow: 0 1px 3px var(--color-shadow);
}

.diary-tab {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  padding: 7px 14px 7px 12px;
  color: var(--color-diary-text);
  background-color: var(--color-diary-tab-a);
  border: 1.5px dashed var(--color-diary-border);
  border-radius: 999px 12px 12px 999px;
  font-weight: 700;
  letter-spacing: 0.02em;
  text-decoration: none;
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}

.diary-tab:nth-of-type(3n + 2) {
  background-color: var(--color-diary-tab-b);
}

.diary-tab:nth-of-type(3n) {
  background-color: var(--color-diary-tab-c);
}

.diary-tab:hover {
  transform: translateX(5px);
  border-color: var(--color-tos-card-hover-border);
  box-shadow: 2px 3px 8px var(--color-shadow);
  color: var(--color-diary-text);
}

.diary-tab.active,
.diary-tab.active:hover {
  background-image: linear-gradient(
    100deg,
    var(--color-tos-title-a) 0%,
    var(--color-tos-title-b) 50%,
    var(--color-tos-title-c) 100%
  );
  border-color: transparent;
  color: #fff;
  text-shadow: 1px 1px 0 var(--color-tos-title-outline);
  transform: translateX(7px);
  box-shadow: 2px 3px 8px var(--color-shadow);
}

.diary-tab-icon {
  flex: 0 0 auto;
  margin-right: 6px;
  font-size: 1.1em;
  line-height: 1;
}

.diary-tab-name {
  overflow-wrap: anywhere;
}

.diary-tab-count {
  flex: 0 0 auto;
  font-size: 0.75em;
  padding: 1px 8px;
  background-color: var(--color-diary-badge-bg);
  color: var(--color-diary-text);
  border-radius: 999px;
}

.diary-tab.active .diary-tab-count {
  background-color: rgba(255, 255, 255, 0.85);
  color: #a3477c;
}

.columns-wrap {
  margin-block: 10px;
}

.main-content,
.footer-content {
  max-width: 1280px;
  margin-inline: 10px 350px;
  box-sizing: border-box;
}

.main-content {
  margin-block: 10px;
  box-sizing: border-box;
}

.side-content-fixed {
  position: fixed;
  display: flex;
  flex-direction: column-reverse;
  bottom: 200px;
  right: 0px;
  gap: 30px;
  width: 300px;
}

.footer-wrap {
  padding-block: 45px 90px;
}

.footer-content strong {
  display: inline-block;
  font-size: 22px;
  letter-spacing: 0.1em;
  background-image: linear-gradient(
    100deg,
    var(--color-tos-title-a) 0%,
    var(--color-tos-title-b) 45%,
    var(--color-tos-title-c) 100%
  );
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  filter: drop-shadow(1px 1px 0 var(--color-tos-title-outline));
}

@media (prefers-reduced-motion: reduce) {
  .diary-tab {
    transition: none;
  }

  .diary-tab:hover,
  .diary-tab.active,
  .diary-tab.active:hover {
    transform: none;
  }
}

@media (max-width: 1300px) {
  .main-content {
    margin-inline: 5px;
  }

  .side-content-fixed {
    display: none;
    visibility: hidden;
  }

  .footer-content {
    margin-inline: unset;
  }
}

/* ===== Mobile: diary becomes a horizontal tab strip on top ===== */
@media (max-width: 768px) {
  .layout-wrap {
    flex-direction: column;
    gap: 0;
  }

  .diary-sidebar {
    position: static;
    width: 100%;
    max-width: 100%;
    padding: 14px 8px 6px;
  }

  .diary-tabs {
    flex-direction: row;
    flex-wrap: wrap;
    gap: 8px;
    padding: 16px 12px 12px;
    border-radius: 16px;
    max-width: 100%;
  }

  .diary-tabs::before {
    display: none;
  }

  .diary-tape {
    top: -8px;
    left: 26px;
    width: 64px;
    transform: rotate(-3deg);
  }

  .diary-tab {
    flex: 0 1 auto;
    min-width: 0;
    max-width: 100%;
    border-radius: 999px;
    padding: 6px 12px;
    white-space: normal;
  }

  .diary-tab:hover,
  .diary-tab.active,
  .diary-tab.active:hover {
    transform: translateY(-2px);
  }

  /* adaptive header: show only icons instead of section names */
  .diary-tab-name {
    display: none;
  }
}

/* ===== Theme selector styled as a hair clip (barrette) ===== */
.diary-theme-toggle {
  position: relative;
  cursor: pointer;
  padding-left: 28px;
  border-style: solid;
  background-image: linear-gradient(
      180deg,
      rgba(255, 255, 255, 0.75) 0%,
      rgba(255, 255, 255, 0) 48%
    ),
    linear-gradient(105deg, #ffd9e8 0%, #ffb3d1 45%, #ff8fb8 100%);
  box-shadow: inset 0 2px 3px rgba(255, 255, 255, 0.7), inset 0 -2px 3px rgba(0, 0, 0, 0.1),
    2px 3px 6px var(--color-shadow);
}

/* hinge of the clip */
.diary-theme-toggle::before {
  content: '';
  position: absolute;
  left: 9px;
  top: 50%;
  transform: translateY(-50%);
  width: 8px;
  height: 8px;
  margin-right: 0;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, #fff, var(--color-diary-border));
  opacity: 1;
}

/* clasp on the other end */
.diary-theme-toggle::after {
  content: '';
  position: absolute;
  right: 9px;
  top: 50%;
  transform: translateY(-50%);
  width: 12px;
  height: 4px;
  border-radius: 2px;
  background-color: rgba(255, 255, 255, 0.85);
  box-shadow: 0 1px 1px rgba(0, 0, 0, 0.15);
}

.diary-theme-toggle .diary-tab-name {
  color: #7c2d52;
  text-shadow: 0 1px 0 rgba(255, 255, 255, 0.6);
}
</style>
