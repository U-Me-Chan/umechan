import { ref, nextTick, onBeforeUnmount } from 'vue'

/**
 * Превью-попап при наведении на >>-ссылки (a.reply-link[data-parent-id]).
 *
 * Composable вместо Vue 2 mixin. В шаблоне компонента, использующего его,
 * должен быть: <ReplyMap ref="replyMap" :post-id="hoveredPostId" />
 */
export function useReplyLinkPreview(replyMapRef) {
  const hoveredPostId = ref(null)
  let hoveredLinkEl = null

  const onReplyLinkOver = (event) => {
    const link = event.target && event.target.closest ? event.target.closest('a.reply-link') : null

    // тот же якорь — не перезапускаем таймер показа
    if (!link || link === hoveredLinkEl) {
      return
    }

    hoveredLinkEl = link
    hoveredPostId.value = Number(link.dataset.parentId)

    // ждём отрисовку ReplyMap по новому post-id
    nextTick(() => {
      if (replyMapRef.value && hoveredLinkEl === link) {
        replyMapRef.value.show(link)
      }
    })
  }

  const onReplyLinkOut = (event) => {
    const link = hoveredLinkEl

    if (!link) {
      return
    }

    // курсор перешёл на потомка ссылки — не прячем
    if (event.relatedTarget && link.contains(event.relatedTarget)) {
      return
    }

    hoveredLinkEl = null

    if (replyMapRef.value) {
      replyMapRef.value.scheduleHide()
    }
  }

  onBeforeUnmount(() => {
    hoveredLinkEl = null
  })

  return {
    hoveredPostId,
    onReplyLinkOver,
    onReplyLinkOut
  }
}
