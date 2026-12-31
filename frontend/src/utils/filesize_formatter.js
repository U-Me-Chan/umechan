export function convertBytesToMegabytes(value) {
  return value / 1024 / 1024
}

export function formatBytes(bytes) {
  if (bytes < 1024) {
    return `${bytes} Б`
  }

  if (bytes < 1024 * 1024) {
    return `${(bytes / 1024).toFixed(1)} КБ`
  }

  if (bytes < 1024 * 1024 * 1024) {
    return `${(bytes / 1024 / 1024).toFixed(1)} МБ`
  }

  return `${(bytes / 1024 / 1024 / 1024).toFixed(1)} ГБ`
}
