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
    />
  <div class="post-body">
    <Media :images="images" :youtubes="youtubes" :videos="videos"
           @media:open="onMediaOpen"/>
    <Message :message="message"/>
  </div>

  <b-modal v-model="isPlayerVisible">
    <MediaPlayer v-if="isPlayerVisible"
                 :postFiles="playerFiles"
                 :startFileIndex="playerStartIndex"/>
  </b-modal>

  <span v-if="id" class="note-doodle" aria-hidden="true">{{ doodles[id % doodles.length] }}</span>
</div>
</template>

<script>
import Message from './Post/Message.vue'
import Meta from './Post/Meta.vue'
import Media from './Post/Media.vue'
import MediaPlayer from '../pages/MediaPlayer.vue'

export default {
  name: 'Post',
  components: {
    Message, Meta, Media, MediaPlayer
  },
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
      const images = (this.images || []).map((image) => ({ type: 'image', link: image.link }));
      const videos = (this.videos || []).map((video) => ({ type: 'video', link: video.link }));

      return [...images, ...videos];
    }
  },
  methods: {
    onMediaOpen: function (payload) {
      if (!this.playerFiles.length) {
        return;
      }

      const offset = payload.type === 'video' ? (this.images || []).length : 0;

      this.playerStartIndex = Math.min(offset + payload.index, this.playerFiles.length - 1);
      this.isPlayerVisible = true;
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
</style>
