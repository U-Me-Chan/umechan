/**
 * Минималистичный event bus для межкомпонентной коммуникации.
 *
 * Замена `new Vue()`-шинаму из Vue 2: чистый модуль без зависимостей.
 * Не является менеджером состояния — только доставка событий.
 */

const handlers = new Map()

export function on(event, handler) {
  if (!handlers.has(event)) {
    handlers.set(event, new Set())
  }

  handlers.get(event).add(handler)
}

export function off(event, handler) {
  const eventHandlers = handlers.get(event)

  if (!eventHandlers) {
    return
  }

  eventHandlers.delete(handler)

  if (eventHandlers.size === 0) {
    handlers.delete(event)
  }
}

export function emit(event, payload) {
  const eventHandlers = handlers.get(event)

  if (!eventHandlers) {
    return
  }

  for (const handler of [...eventHandlers]) {
    handler(payload)
  }
}
