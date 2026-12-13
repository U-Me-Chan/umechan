/**
 * Превью-попап при наведении на >>-ссылки (a.reply-link[data-parent-id]).
 *
 * В шаблоне компонента, использующего миксин, должен быть:
 *   <ReplyMap ref="replyMap" :post-id="hoveredPostId" />
 */
export const replyLinkPreview = {
  data() {
    return {
      hoveredPostId: null,
      hoveredLinkEl: null
    }
  },
  methods: {
    onReplyLinkOver(event) {
      const link =
        event.target && event.target.closest ? event.target.closest('a.reply-link') : null

      // тот же якорь — не перезапускаем таймер показа
      if (!link || link === this.hoveredLinkEl) {
        return
      }

      this.hoveredLinkEl = link
      this.hoveredPostId = Number(link.dataset.parentId)

      const self = this

      this.$nextTick(() => {
        if (self.$refs.replyMap && self.hoveredLinkEl === link) {
          self.$refs.replyMap.show(link)
        }
      })
    },
    onReplyLinkOut(event) {
      const link = this.hoveredLinkEl

      if (!link) {
        return
      }

      // курсор перешёл на потомка ссылки — не прячем
      if (event.relatedTarget && link.contains(event.relatedTarget)) {
        return
      }

      this.hoveredLinkEl = null

      if (this.$refs.replyMap) {
        this.$refs.replyMap.scheduleHide()
      }
    }
  },
  beforeDestroy() {
    this.hoveredLinkEl = null
  }
}
