import { getThreadData } from '../api/posts'
import { extractReferenceTargets } from '../utils/reply_links'

/**
 * Реестр постов для превью при наведении (>>-ссылки и ссылки-ответы под постами).
 *
 * Минимум запросов на сервер:
 *  - все посты, уже отрисованные на странице (борда, тред), регистрируются через registerThread();
 *    наведение на них не даёт вообще никаких запросов;
 *  - для незнакомых постов запрос идёт один раз на уникальный id и кешируется на TTL;
 *  - параллельные запросы одного и того же id дедуплицируются (одно promise на id);
 *  - при загрузке треда регистрируются все его ответы, поэтому последующие наведения
 *    на другие посты этого треда тоже бесплатны.
 */

const TTL = 60 * 1000

// id поста -> объект поста
const postsById = new Map()
// id поста -> время регистрации/загрузки
const timestamps = new Map()
// id поста -> незавершённый запрос (дедупликация)
const pending = new Map()
// индекс обратных ссылок: targetId -> Set[id постов, ответивших/сославшихся]
const referencedBy = new Map()

const isFresh = (id) => {
  const ts = timestamps.get(id)

  return ts !== undefined && Date.now() - ts < TTL
}

const put = (post, now) => {
  if (!post || !post.id) {
    return
  }

  const id = Number(post.id)

  postsById.set(id, post)
  timestamps.set(id, now)

  // индексируем, на что ссылается пост — для ссылок-ответов в превью
  for (const target of extractReferenceTargets(post)) {
    if (!referencedBy.has(target)) {
      referencedBy.set(target, new Set())
    }

    referencedBy.get(target).add(id)
  }
}

/**
 * Регистрирует тред и все его ответы как отдельные посты.
 */
export const registerThread = (threadData) => {
  if (!threadData || !threadData.id) {
    return
  }

  const now = Date.now()

  put(threadData, now)

  const replies = Array.isArray(threadData.replies) ? threadData.replies : []

  for (const reply of replies) {
    put(reply, now)
  }
}

async function fetchPost(id) {
  // GET /v2/post/{id} отдаёт сам пост: тред — если id треда, ответ — если id ответа.
  const response = await getThreadData(id)
  const data = response.data.payload.thread_data

  if (!data || !data.id) {
    throw new Error('Пустой ответ сервера')
  }

  // регистрируем сам пост и его прямые ответы (если пришли)
  registerThread(data)

  return { post: postsById.get(Number(data.id)) || data }
}

/**
 * Возвращает Promise<{post}> для конкретного поста.
 * Сначала ищет в уже загруженных данных и кеше, только потом идёт на сервер.
 */
export const resolvePost = (postId) => {
  const id = Number(postId)

  if (!id) {
    return Promise.reject(new Error('Некорректный id поста'))
  }

  const cached = postsById.get(id)

  if (cached && isFresh(id)) {
    return Promise.resolve({ post: cached })
  }

  let request = pending.get(id)

  if (!request) {
    request = fetchPost(id)
    pending.set(id, request)

    const clear = () => {
      if (pending.get(id) === request) {
        pending.delete(id)
      }
    }

    request.then(clear, clear)
  }

  return request
}

/**
 * Ссылки-ответы для поста в превью: кто сослался на него (индекс по всем
 * загруженным постам) + его прямые ответы из данных самого поста.
 */
export const getReplyLinksFor = (post) => {
  if (!post || !post.id) {
    return []
  }

  const ids = new Set(referencedBy.get(Number(post.id)) || [])
  const replies = Array.isArray(post.replies) ? post.replies : []

  for (const reply of replies) {
    if (reply && reply.id) {
      ids.add(Number(reply.id))
    }
  }

  return [...ids].sort((a, b) => a - b)
}
