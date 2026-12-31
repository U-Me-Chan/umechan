<template>
  <div class="post-message" @mouseover="onReplyLinkOver" @mouseout="onReplyLinkOut">
    <div v-html="formattedMessage"></div>
    <!-- 🗺️ превью поста по наведению на >>-ссылку (работает и внутри превью) -->
    <ReplyMap ref="replyMap" :post-id="hoveredPostId" />
  </div>
</template>

<script setup>
import { computed, useTemplateRef } from 'vue'

import { parse } from '../../utils/post_parser'
import ReplyMap from './ReplyMap.vue'
import { useReplyLinkPreview } from '../../composables/use_reply_link_preview'

const props = defineProps({
  message: { type: String, default: null }
})

const replyMap = useTemplateRef('replyMap')
const { hoveredPostId, onReplyLinkOver, onReplyLinkOut } = useReplyLinkPreview(replyMap)

const formattedMessage = computed(() => parse(props.message))
</script>
