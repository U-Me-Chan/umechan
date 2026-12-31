import { defaultPoster } from '../config'

const STORAGE_KEY = 'poster'

export const getPoster = () => {
  const poster = localStorage.getItem(STORAGE_KEY)

  return poster === 'undefined' || poster === null ? defaultPoster : poster
}

export const setPoster = (poster) => {
  localStorage.setItem(STORAGE_KEY, poster)
}

export const resetPoster = () => {
  localStorage.removeItem(STORAGE_KEY)
}
