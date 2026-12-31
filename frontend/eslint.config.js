import js from '@eslint/js'
import vue from 'eslint-plugin-vue'
import prettierConfig from 'eslint-config-prettier'

export default [
  {
    ignores: ['dist/**', 'node_modules/**']
  },
  js.configs.recommended,
  ...vue.configs['flat/recommended'],
  {
    languageOptions: {
      globals: {
        // браузерные глобалы, используемые в проекте
        localStorage: 'readonly',
        window: 'readonly',
        document: 'readonly',
        navigator: 'readonly',
        File: 'readonly',
        FormData: 'readonly',
        setTimeout: 'readonly',
        clearTimeout: 'readonly',
        setInterval: 'readonly',
        clearInterval: 'readonly',
        confirm: 'readonly',
        prompt: 'readonly',
        console: 'readonly'
      }
    }
  },
  {
    // тесты запускаются node --test
    files: ['tests/**/*.js'],
    languageOptions: {
      globals: {
        describe: 'readonly',
        it: 'readonly',
        test: 'readonly'
      }
    }
  },
  {
    // односоставные имена компонентов — принятая в проекте конвенция
    // (Post.vue, Thread.vue, Radio.vue и т.д.)
    rules: {
      'vue/multi-word-component-names': 'off'
    }
  },
  prettierConfig
]
