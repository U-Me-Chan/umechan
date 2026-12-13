<template>
  <div class="post-message" @mouseover="onReplyLinkOver" @mouseout="onReplyLinkOut">
    <div v-html="formattedMessage"></div>
    <!-- 🗺️ превью поста по наведению на >>-ссылку (работает и внутри превью) -->
    <ReplyMap ref="replyMap" :post-id="hoveredPostId" />
  </div>
</template>

<script>
import { parse } from '../../utils/post_parser'
import ReplyMap from './ReplyMap.vue'
import { replyLinkPreview } from '../../mixins/reply_link_preview'

export default {
  name: 'Message',
  components: {
    ReplyMap
  },
  mixins: [replyLinkPreview],
  props: {
    message: String
  },
  computed: {
    formattedMessage: function () {
      return parse(this.message)
    }
  }
}
</script>
