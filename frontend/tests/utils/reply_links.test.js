import { test } from 'node:test'
import assert from 'node:assert/strict'

import { buildReplyLinks } from '../../src/utils/reply_links.js'

test('buildReplyLinks: пустой вход', () => {
  assert.deepEqual(buildReplyLinks([]), {})
  assert.deepEqual(buildReplyLinks(null), {})
})

test('buildReplyLinks: прямые ответы по parent_id', () => {
  const posts = [
    { id: 1, message: 'OP', parent_id: null },
    { id: 2, message: 'reply', parent_id: 1 },
    { id: 3, message: 'reply', parent_id: 1 }
  ]

  assert.deepEqual(buildReplyLinks(posts), { 1: [2, 3] })
})

test('buildReplyLinks: ссылки >>N в сообщении (экранированный HTML)', () => {
  const posts = [
    { id: 1, message: 'OP', parent_id: null },
    { id: 5, message: '&gt;&gt;1<br>текст', parent_id: 1 }
  ]

  assert.deepEqual(buildReplyLinks(posts), { 1: [5] })
})

test('buildReplyLinks: неэкранированные >>N тоже находятся', () => {
  const posts = [
    { id: 10, message: '>>3 look here', parent_id: null },
    { id: 3, message: 'old post', parent_id: null }
  ]

  assert.deepEqual(buildReplyLinks(posts), { 3: [10] })
})

test('buildReplyLinks: дубликаты убираются, сортировка по возрастанию', () => {
  const posts = [
    { id: 7, message: '&gt;&gt;1 &gt;&gt;1', parent_id: null },
    { id: 2, message: 'x', parent_id: 1 },
    { id: 9, message: '&gt;&gt;1', parent_id: null }
  ]

  assert.deepEqual(buildReplyLinks(posts), { 1: [2, 7, 9] })
})

test('buildReplyLinks: пост без полей не ломает анализ', () => {
  const posts = [null, {}, { id: 4, message: '', parent_id: null }]

  assert.deepEqual(buildReplyLinks(posts), {})
})
