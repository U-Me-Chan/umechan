import { parse } from '../../src/utils/post_parser.js'
import { describe, it } from 'node:test'
import assert from 'node:assert'

describe('post_parser', () => {
  it('курсив и жирный', () => {
    assert.strictEqual(parse('*test*'), '<p><em>test</em></p>\n')
    assert.strictEqual(parse('**test**'), '<p><strong>test</strong></p>\n')
    assert.strictEqual(parse('__double__'), '<p><strong>double</strong></p>\n')
    assert.strictEqual(
      parse('**bold _under_ more**'),
      '<p><strong>bold <u>under</u> more</strong></p>\n'
    )
  })

  it('подчёркивание _текст_ → <u>, но snake_case не трогается', () => {
    assert.strictEqual(parse('_under_'), '<p><u>under</u></p>\n')
    assert.strictEqual(parse('a_b_c and snake_case_here'), '<p>a_b_c and snake_case_here</p>\n')
  })

  it('зачёркнутый текст', () => {
    assert.strictEqual(parse('~~old~~ new'), '<p><del>old</del> new</p>\n')
  })

  it('хештеги', () => {
    assert.strictEqual(parse('#test'), '<p><a class="hashtag">#test</a></p>\n')
    assert.strictEqual(parse('#test test'), '<p><a class="hashtag">#test</a> test</p>\n')
    assert.strictEqual(parse('#тест123 ok'), '<p><a class="hashtag">#тест123</a> ok</p>\n')
  })

  it('ссылки на посты >>123', () => {
    assert.strictEqual(
      parse('&gt;&gt;123'),
      "<p><a class='reply-link' data-parent-id='123' href='/thread/123'>&gt;&gt;123</a></p>\n"
    )
    assert.strictEqual(
      parse('test &gt;&gt;123'),
      "<p>test <a class='reply-link' data-parent-id='123' href='/thread/123'>&gt;&gt;123</a></p>\n"
    )
    // несколько ссылок в одной строке и инлайн-разметка рядом
    assert.strictEqual(
      parse('**bold** and &gt;&gt;123 same line'),
      "<p><strong>bold</strong> and <a class='reply-link' data-parent-id='123' href='/thread/123'>&gt;&gt;123</a> same line</p>\n"
    )
  })

  it('цитаты: строки с &gt; в начале', () => {
    assert.strictEqual(parse('&gt;test\n'), '<span class="blockquote">&gt;test</span>')
    assert.strictEqual(
      parse('&gt;line1\n&gt;line2'),
      '<span class="blockquote">&gt;line1</span><br><span class="blockquote">&gt;line2</span>'
    )
    // цитата сразу после текста начинает новый блок
    assert.strictEqual(
      parse('hello\n&gt;quoted line'),
      '<p>hello</p>\n<span class="blockquote">&gt;quoted line</span>'
    )
    // внутри цитаты работает инлайн-разметка и ссылки на посты
    assert.strictEqual(
      parse('&gt;**bold** in quote'),
      '<span class="blockquote">&gt;<strong>bold</strong> in quote</span>'
    )
    assert.strictEqual(
      parse('&gt;see &gt;&gt;123 here'),
      "<span class=\"blockquote\">&gt;see <a class='reply-link' data-parent-id='123' href='/thread/123'>&gt;&gt;123</a> here</span>"
    )
  })

  it('&gt; в середине строки — обычный текст, а не цитата', () => {
    assert.strictEqual(parse('test&gt;test\n'), '<p>test&gt;test</p>\n')
  })

  it('списки', () => {
    assert.strictEqual(
      parse('- one\n- two **bold**'),
      '<ul>\n<li>one</li>\n<li>two <strong>bold</strong></li>\n</ul>\n'
    )
    assert.strictEqual(parse('1. one\n2. two'), '<ol>\n<li>one</li>\n<li>two</li>\n</ol>\n')
  })

  it('таблицы с инлайн-разметкой внутри', () => {
    const html = parse('| a | b |\n|---|---|\n| **x** | &gt;&gt;9 |')
    assert.ok(html.includes('<table>'))
    assert.ok(html.includes('<th>a</th>'))
    assert.ok(html.includes('<td><strong>x</strong></td>'))
    assert.ok(
      html.includes(
        "<td><a class='reply-link' data-parent-id='9' href='/thread/9'>&gt;&gt;9</a></td>"
      )
    )
  })

  it('HTML из поста экранирован бэкендом и не исполняется', () => {
    assert.strictEqual(
      parse('&lt;script&gt;alert(1)&lt;/script&gt;'),
      '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>\n'
    )
    // сущности бэкенда не экранируются повторно
    assert.strictEqual(parse('Tom &amp; Jerry'), '<p>Tom &amp; Jerry</p>\n')
  })

  it('ссылки: опасные схемы блокируются, атрибуты экранируются', () => {
    // javascript: → просто текст, без <a>
    assert.strictEqual(parse('[x](javascript:alert(1))'), '<p>javascript:alert(1)</p>\n')
    // кавычки в URL не ломают атрибут
    const html = parse("[click](http://x.b'c)")
    assert.ok(html.includes("href='http://x.b&#39;c'"))
    assert.ok(!html.includes("href='http://x.b'c'"))
  })

  it('картинки: опасные src блокируются, alt экранируется', () => {
    assert.strictEqual(
      parse('![alt text](http://ok.png)'),
      "<p><img src='http://ok.png' alt='alt text'></p>\n"
    )
    assert.strictEqual(parse('![a](javascript:alert(1))'), '<p>a</p>\n')
    const html = parse('![a"onerror="b](http://ok.png)')
    assert.ok(html.includes("alt='a&quot;onerror=&quot;b'"))
  })

  it('перенос строки → <br> (breaks: true)', () => {
    assert.strictEqual(parse('line1\nline2'), '<p>line1<br>line2</p>\n')
  })

  it('код не форматируется', () => {
    assert.strictEqual(
      parse('use `**bold**` literally'),
      '<p>use <code>**bold**</code> literally</p>\n'
    )
    assert.strictEqual(
      parse('```\ncode **here**\n```'),
      '<pre><code>code **here**\n</code></pre>\n'
    )
  })

  it('parse(null/undefined) → пустая строка', () => {
    assert.strictEqual(parse(null), '')
    assert.strictEqual(parse(undefined), '')
  })
})
