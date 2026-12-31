<template>
  <div :id="id" :ref="id" class="thread">
    <Post
      :id="id"
      :poster="poster"
      :subject="subject"
      :datetime="datetime"
      :is-verify="isVerify"
      :parent-id="parentId"
      :message="message"
      :images="images"
      :youtubes="youtubes"
      :videos="videos"
      :replies-count="repliesCount"
      :is-sticky="isSticky"
      :is-blocked="isBlocked"
      :is-bump-limit="isBumpLimitReached"
      :board="board"
      :reply-links="linksFor(id)"
      :thread-id="id"
    />

    <div v-if="replies && replies.length" class="replies">
      <Post
        v-for="post in replies"
        :id="post.id"
        :key="post.id"
        :poster="post.poster"
        :subject="post.subject"
        :datetime="post.datetime"
        :is-verify="post.is_verify"
        :parent-id="id"
        :message="post.truncated_message"
        :images="post.media.images"
        :youtubes="post.media.youtubes"
        :videos="post.media.videos"
        :is-blocked="isBlocked"
        :reply-links="linksFor(post.id)"
        :thread-id="id"
      />
    </div>
  </div>
</template>

<script setup>
import Post from './Post.vue'

const props = defineProps({
  id: { type: Number, default: null },
  poster: { type: String, default: null },
  isVerify: { type: Boolean, default: false },
  subject: { type: String, default: '...' },
  parentId: { type: [Boolean, Number], default: false },
  datetime: { type: String, default: null },
  message: { type: String, default: null },
  images: { type: Array, default: () => [] },
  youtubes: { type: Array, default: () => [] },
  videos: { type: Array, default: () => [] },
  replies: { type: Array, default: () => [] },
  board: { type: Object, default: null },
  repliesCount: { type: Number, default: 0 },
  isBumpLimitReached: { type: Boolean, default: false },
  isSticky: { type: Boolean, default: false },
  isBlocked: { type: Boolean, default: false },
  // map: id поста -> [id ответивших постов] (строится анализом треда при загрузке)
  replyLinks: { type: Object, default: null }
})

const linksFor = (postId) => (props.replyLinks && props.replyLinks[postId]) || null
</script>

<style>
.post-body {
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
}

.thread {
  padding-top: 5px;
  padding-bottom: 5px;
}

.replies {
  border-left: 3px solid var(--color-reply-border);
  margin-left: 5px;
}
</style>
