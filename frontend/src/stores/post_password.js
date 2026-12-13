export default {
  get(id) {
    return localStorage.getItem(id)
  },
  set(id, password) {
    localStorage.setItem(id, password)
  },
  isExist(id) {
    return this.get(id) == null ? false : true
  }
}
