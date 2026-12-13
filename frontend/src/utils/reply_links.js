/**
 * Анализ треда: кто на кого отвечает.
 *
 * Ответом поста X считается любой пост Y, у которого:
 *  - parent_id === X.id (прямой ответ), либо
 *  - в сообщении есть ссылка >>X.
 *
 * Сообщения приходят с экранированным HTML (`&gt;&gt;123`), поэтому ищем оба варианта.
 */

const REF_RE = /(?:&gt;&gt;|>>)(\d+)/g

/**
 * Цели, на которые ссылается пост: parent_id и все >>N из сообщения.
 */
export function extractReferenceTargets(post) {
  const targets = new Set()

  if (post.parent_id !== null && post.parent_id !== undefined) {
    targets.add(Number(post.parent_id))
  }

  const message = String(post.message || '')
  let match

  REF_RE.lastIndex = 0

  while ((match = REF_RE.exec(message)) !== null) {
    targets.add(Number(match[1]))
  }

  return targets
}

/**
 * @param {Array<Object>} posts посты треда (с полями id, message, parent_id)
 * @returns {Object} map: targetId -> [id постов, которые ответили/сослались]
 */
export function buildReplyLinks(posts) {
  const map = {}

  if (!Array.isArray(posts)) {
    return map
  }

  for (const post of posts) {
    if (!post || !post.id) {
      continue
    }

    for (const target of extractReferenceTargets(post)) {
      if (!map[target]) {
        map[target] = []
      }

      if (!map[target].includes(post.id)) {
        map[target].push(post.id)
      }
    }
  }

  for (const key of Object.keys(map)) {
    map[key].sort((a, b) => a - b)
  }

  return map
}
