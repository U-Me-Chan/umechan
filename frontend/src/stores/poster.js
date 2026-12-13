const STORAGE_KEY = 'poster'
const config = require('../../config')

function getInitialState() {
  const poster = localStorage.getItem(STORAGE_KEY)

  return poster === 'undefined' || poster === null ? config.default_poster : poster
}

export default {
  state: {
    current: getInitialState()
  },
  set(poster) {
    this.state.current = poster
  },
  get() {
    return this.state.current
  },
  reset() {
    this.state.current = null
  }
}
