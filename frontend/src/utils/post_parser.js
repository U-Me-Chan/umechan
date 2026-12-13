import { marked } from 'marked'

/**
 * Экранирует значения для вставки в HTML-атрибуты и текстовые узлы.
 * Символ '&' намеренно не трогается: бэкенд уже прогоняет текст через
 * htmlspecialchars, поэтому повторное экранирование '&amp;' дало бы '&amp;amp;'.
 */
function escapeAttr(value) {
  return String(value)
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
}

/**
 * Убирает пробелы и управляющие символы (табы, переводы строк), которыми
 * обфусцируют схемы URL (`java\tscript:`). Их браузер всё равно вырезает
 * при разборе URL, так что проверка схемы должна видеть то же самое.
 */
function normalizeUrl(url) {
  return String(url).replace(/\s+/g, '')
}

/** Ссылки с опасными схемами рендерим как обычный текст. */
function isDangerousLink(href) {
  return /^(javascript|vbscript|data):/i.test(normalizeUrl(href))
}

/** Для картинок разрешаем data:image/*, но блокируем javascript:/vbscript:. */
function isDangerousImageSrc(src) {
  const normalized = normalizeUrl(src)
  return /^(javascript|vbscript):/i.test(normalized) || /^data:(?!image\/)/i.test(normalized)
}

const extensions = [
  /**
   * Цитата: строки, начинающиеся с `&gt;` (бэкенд экранирует `>` через htmlspecialchars).
   * Строки `&gt;&gt;123` цитатой НЕ считаются — это ссылка на пост.
   * Каждая строка рендерится как <span class="blockquote">, строки разделяются <br>.
   * Внутри строк работает инлайн-разметка (жирный, ссылки на посты и т.д.).
   */
  {
    name: 'quote',
    level: 'block',
    tokenizer(src) {
      const rule = /^(?:[ \t]*&gt;(?!&gt;\d)[^\n]*(?:\n|$))+/
      const match = rule.exec(src)
      if (!match) return

      let block = match[0]
      if (block.endsWith('\n')) block = block.slice(0, -1)

      // Префикс-лексим каждый строку: инлайн-расширения (replier, hashtag и т.д.)
      // сработают внутри цитаты автоматически.
      const lines = block.split('\n').map((line) => ({ tokens: this.lexer.inlineTokens(line) }))

      return { type: 'quote', raw: match[0], lines }
    },
    renderer(token) {
      return token.lines
        .map(({ tokens }) => `<span class="blockquote">${this.parser.parseInline(tokens)}</span>`)
        .join('<br>')
    }
  },

  /**
   * Ссылка на пост: `>>123` (на входе — `&gt;&gt;123`).
   * Инлайн-уровень + хук start(), чтобы marked не «съедал» её текстовым токеном.
   */
  {
    name: 'replier',
    level: 'inline',
    start(src) {
      return src.indexOf('&')
    },
    tokenizer(src) {
      const rule = /^&gt;&gt;(\d+)/
      const match = rule.exec(src)
      if (!match) return

      // id — только цифры, безопасен для вставки в атрибуты.
      return { type: 'replier', raw: match[0], id: match[1] }
    },
    renderer(token) {
      return `<a class='reply-link' data-parent-id='${token.id}' href='/thread/${token.id}'>&gt;&gt;${token.id}</a>`
    }
  },

  /** Хештег: `#метка` (буквы/цифры/подчёркивание, включая юникод). */
  {
    name: 'hashtag',
    level: 'inline',
    start(src) {
      return src.indexOf('#')
    },
    tokenizer(src) {
      const rule = /^#([\p{L}\p{N}_]+)/u
      const match = rule.exec(src)
      if (!match) return

      // Содержимое — только буквы/цифры/_ , экранирование не требуется.
      return { type: 'hashtag', raw: match[0], text: match[0] }
    },
    renderer(token) {
      return `<a class="hashtag">${token.text}</a>`
    }
  },

  /**
   * Подчёркивание: `_текст_` → <u>, `*текст*` остаётся <em>.
   * Переопределяем рендер em-токенов: marked уже сам не даёт `_` работать
   * внутри слов (snake_case), поэтому `a_b_c` останется текстом.
   */
  {
    name: 'em',
    level: 'inline',
    renderer(token) {
      const inner = this.parser.parseInline(token.tokens)
      return token.raw && token.raw.startsWith('_') ? `<u>${inner}</u>` : `<em>${inner}</em>`
    }
  },

  /** Ссылка [текст](url): экранируем атрибуты, блокируем javascript:/vbscript:/data:. */
  {
    name: 'link',
    level: 'inline',
    renderer(token) {
      const href = token.href || ''
      if (isDangerousLink(href)) return escapeAttr(href)

      return `<a href='${escapeAttr(href)}' target='_blank' rel='noopener noreferrer'>${escapeAttr(
        href
      )}</a>`
    }
  },

  /** Картинка ![](): экранируем атрибуты, блокируем опасные схемы src. */
  {
    name: 'image',
    level: 'inline',
    renderer(token) {
      const src = token.href || ''
      if (isDangerousImageSrc(src)) return escapeAttr(token.text || '')

      const title = token.title ? ` title='${escapeAttr(token.title)}'` : ''
      return `<img src='${escapeAttr(src)}' alt='${escapeAttr(token.text || '')}'${title}>`
    }
  }
]

// Конфигурируем marked один раз при импорте модуля (раньше marked.use()
// вызывался на каждый parse(), что приводило к дублированию расширений).
marked.setOptions({ gfm: true, breaks: true })
marked.use({ extensions })

/**
 * Разбирает текст поста (после htmlspecialchars на бэкенде) в HTML.
 * Поддерживает: **жирный**, *курсив*, _подчёркивание_, ~~зачёркнутый~~,
 * цитаты (`&gt;`), ссылки на посты (`&gt;&gt;123`), хештеги, списки и таблицы.
 */
export function parse(message) {
  if (message === null || message === undefined) return ''

  // Строка-цитата должна начинать новый блок даже сразу после текста —
  // как блочная цитата в CommonMark (иначе paragraph «проглотит» её строку).
  // Последовательные строки цитат не разрываем.
  const normalized = String(message).replace(
    /([^\n]*)\n(?=[ \t]*&gt;(?!&gt;\d))/g,
    (match, prevLine) => (/^\s*&gt;(?!&gt;\d)/.test(prevLine) ? match : `${prevLine}\n\n`)
  )

  return marked.parse(normalized)
}
