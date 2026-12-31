import axios from 'axios'

import { filestoreUrl } from '../config'

export const getFiles = (params) => {
  return axios.get(`${filestoreUrl}/files`, { params })
}

export const getTagsList = (params) => {
  return axios.get(`${filestoreUrl}/tags`, { params })
}

export const searchFiles = (params) => {
  return axios.get(`${filestoreUrl}/files/search`, { params })
}

export const deleteFile = (name, params) => {
  return axios.delete(`${filestoreUrl}/files/${name}`, params)
}

export const uploadFile = (uploadData) => {
  return axios.post(filestoreUrl, uploadData, {
    headers: { 'Content-Type': 'multipart/form-data' }
  })
}

export const getSupportedMimetypes = () => {
  return axios.get(`${filestoreUrl}/mimetypes`)
}

export const addFileTag = (name, tag) => {
  return axios.post(`${filestoreUrl}/files/${name}/tags`, { tag })
}

export const removeFileTag = (name, params) => {
  return axios.delete(`${filestoreUrl}/files/${name}/tags`, params)
}
