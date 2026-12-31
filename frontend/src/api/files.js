import axios from 'axios'

import { filestoreUrl } from '../config'

export const getFiles = (params) => {
  return axios.get(`${filestoreUrl}/files`, { params })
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
