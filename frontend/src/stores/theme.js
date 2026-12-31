import { ref } from 'vue'

const STORAGE_KEY = 'umechan-theme'

export const THEME = {
  LIGHT: 'light',
  DARK: 'dark'
}

const getInitialTheme = () => {
  const stored = localStorage.getItem(STORAGE_KEY)

  if (stored === THEME.DARK || stored === THEME.LIGHT) {
    return stored
  }

  if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
    return THEME.DARK
  }

  return THEME.LIGHT
}

// Реактивное состояние темы: единственный «стор», которому нужна реактивность
export const theme = ref(getInitialTheme())

const applyTheme = () => {
  document.documentElement.classList.remove('theme-light', 'theme-dark')
  document.documentElement.classList.add(`theme-${theme.value}`)
}

const save = () => {
  localStorage.setItem(STORAGE_KEY, theme.value)
}

export const initTheme = () => {
  applyTheme()
}

export const toggleTheme = () => {
  theme.value = theme.value === THEME.LIGHT ? THEME.DARK : THEME.LIGHT
  save()
  applyTheme()
}

export const setTheme = (value) => {
  if (value !== THEME.DARK && value !== THEME.LIGHT) {
    return
  }

  theme.value = value
  save()
  applyTheme()
}
