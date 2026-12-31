const STORAGE_KEY = 'admin_key'

export const setAdminKey = (key) => {
  localStorage.setItem(STORAGE_KEY, key)
}

export const getAdminKey = () => {
  return localStorage.getItem(STORAGE_KEY)
}

export const isAdminKeyExist = () => {
  return localStorage.getItem(STORAGE_KEY) !== null
}
