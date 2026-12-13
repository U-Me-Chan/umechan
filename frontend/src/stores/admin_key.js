const STORAGE_KEY = 'admin_key'

export default {
  set(key) {
    localStorage.setItem(STORAGE_KEY, key)
  },
  get() {
    return localStorage.getItem(STORAGE_KEY)
  },
  isExist() {
    return localStorage.getItem(STORAGE_KEY) !== null
  }
}
