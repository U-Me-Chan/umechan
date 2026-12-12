<template>
  <div class="tos">
    <header class="tos-header">
      <h1 class="y2k-heading tos-logo">
        <span class="spark spark-l" aria-hidden="true">✦</span>
        IIIИ304AН
        <span class="spark spark-r" aria-hidden="true">✦</span>
      </h1>
      <p class="y2k-terminal tos-tagline">// welcome 2 the board_ ♡</p>
    </header>

    <div class="sticky-board">
      <a
        v-for="(board, index) in boards"
        :key="board.id"
        :href="'/board/' + board.tag"
        class="sticky-note"
        :class="'note-color-' + (index % 4)"
        :style="{ '--tilt': tilts[index % tilts.length] }"
      >
        <span class="tape tape-left" aria-hidden="true"></span>
        <span class="tape tape-right" aria-hidden="true"></span>

        <h2 class="note-name">{{ board.name }}</h2>
        <span class="note-tag">/{{ board.tag }}/</span>

        <ul class="note-stats">
          <li><i aria-hidden="true">✿</i> new_posts/day: {{ board.new_posts_count }}</li>
          <li><i aria-hidden="true">✿</i> threads_total: {{ board.threads_count }}</li>
        </ul>

        <span class="note-doodle" aria-hidden="true">{{ doodles[index % doodles.length] }}</span>
      </a>

      <p v-if="!boards.length" class="y2k-terminal empty-note">
        loading stickers... ♡
      </p>
    </div>
  </div>
</template>

<script>
import axios from 'axios'
import { bus } from '../bus'

const config = require('../../config')

export default {
  data: function () {
    return {
      boards: [],
      tilts: ['-2.2deg', '1.6deg', '-1.1deg', '2.4deg', '-0.7deg', '1.2deg'],
      doodles: ['♡', '☆', '❀', '✧', '⋆˚', '🌸']
    }
  },
  created: function () {
    var self = this

    axios.get(config.chan_url + '/v2/board').then((response) => {
      self.boards = response.data.payload.boards
      bus.global.boards = response.data.payload.boards
    }).catch((error) => {
      console.log(error)
    })
  }
}
</script>

<style scoped>
.tos {
    position: relative;
    padding: 24px 16px 56px;
    overflow: hidden;
}

/* ===== header / logo ===== */
.tos-header {
    position: relative;
    text-align: center;
    margin-bottom: 36px;
}

.tos-logo {
    font-size: clamp(48px, 9vw, 88px);
    transform: rotate(-1.5deg);
}

.spark {
    font-size: 0.45em;
    vertical-align: super;
    background-image: linear-gradient(
        100deg,
        var(--color-tos-title-c),
        var(--color-tos-title-a)
    );
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.spark-l { margin-right: 0.3em; }
.spark-r { margin-left: 0.3em; }

.tos-tagline {
    margin: 4px 0 0;
}

/* ===== sticky board ===== */
.sticky-board {
    position: relative;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    gap: 30px 22px;
    padding: 28px 22px;
    background-color: var(--color-tos-board-bg);
    border: 2px dashed var(--color-tos-card-border);
    border-radius: 24px;
}

/* ===== sticky note ===== */
.sticky-note {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-height: 150px;
    padding: 26px 18px 18px;
    border-radius: 4px 4px 14px 4px;
    text-decoration: none;
    transform: rotate(var(--tilt, 0deg));
    box-shadow: 3px 5px 12px var(--color-shadow);
    font-family: 'Comic Sans MS', 'Segoe Print', 'Bradley Hand', cursive;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
}

/* curled corner */
.sticky-note::after {
    content: '';
    position: absolute;
    right: 0;
    bottom: 0;
    width: 0;
    height: 0;
    border-style: solid;
    border-width: 0 0 22px 22px;
    border-color: transparent transparent var(--color-shadow) transparent;
    opacity: 0.35;
    border-radius: 0 0 14px 0;
}

.sticky-note:hover {
    transform: rotate(0deg) translateY(-6px) scale(1.03);
    box-shadow: 6px 12px 22px var(--color-shadow);
    z-index: 2;
}

/* note colors */
.note-color-0 { background-color: var(--color-tos-sticky-1-bg); color: var(--color-tos-sticky-1-ink); }
.note-color-1 { background-color: var(--color-tos-sticky-2-bg); color: var(--color-tos-sticky-2-ink); }
.note-color-2 { background-color: var(--color-tos-sticky-3-bg); color: var(--color-tos-sticky-3-ink); }
.note-color-3 { background-color: var(--color-tos-sticky-4-bg); color: var(--color-tos-sticky-4-ink); }

/* tape strips */
.tape {
    position: absolute;
    top: -10px;
    width: 58px;
    height: 20px;
    background-color: var(--color-tos-tape);
    border-left: 1px dashed rgba(255, 255, 255, 0.4);
    border-right: 1px dashed rgba(255, 255, 255, 0.4);
    box-shadow: 0 1px 3px var(--color-shadow);
}

.tape-left {
    left: 12px;
    transform: rotate(-8deg);
}

.tape-right {
    right: 12px;
    transform: rotate(6deg);
}

.note-name {
    margin: 0;
    font-size: 21px;
    font-weight: 700;
    line-height: 1.2;
}

.note-tag {
    align-self: flex-start;
    padding: 1px 10px;
    border-radius: 999px;
    border: 1px dashed currentColor;
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    font-size: 12px;
    opacity: 0.85;
}

.note-stats {
    list-style: none;
    margin: auto 0 0;
    padding: 8px 0 0;
    border-top: 1px dashed currentColor;
    font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
    font-size: 12.5px;
    opacity: 0.9;
}

.note-stats li i {
    font-style: normal;
    margin-right: 4px;
}

.note-doodle {
    position: absolute;
    right: 10px;
    top: 26px;
    font-size: 20px;
    opacity: 0.7;
    transform: rotate(12deg);
}

.empty-note {
    grid-column: 1 / -1;
    text-align: center;
    padding: 24px 0;
}

/* ===== reduced motion ===== */
@media (prefers-reduced-motion: reduce) {
    .sticky-note {
        transition: none;
    }

    .sticky-note:hover {
        transform: rotate(var(--tilt, 0deg));
    }
}
</style>