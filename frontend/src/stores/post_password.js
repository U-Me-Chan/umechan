// Ключ хранилища — id поста (сохранён для совместимости со старыми данными)
export const getPostPassword = (id) => {
  return localStorage.getItem(id)
}

export const setPostPassword = (id, password) => {
  localStorage.setItem(id, password)
}

export const isPostPasswordExist = (id) => {
  return getPostPassword(id) !== null
}
