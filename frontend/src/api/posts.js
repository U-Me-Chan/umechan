import axios from 'axios'

import { chanUrl } from '../config'

export const getThreadData = (id) => {
  return axios.get(`${chanUrl}/v2/post/${id}/?no_board_list=true`)
}

export const createReply = (outputData, threadId) => {
  return axios.put(`${chanUrl}/v2/post/${threadId}`, outputData)
}

export const createThread = (outputData) => {
  return axios.post(`${chanUrl}/v2/post`, outputData)
}

export const deletePost = (id, password) => {
  return axios.delete(`${chanUrl}/v2/post/${id}`, { data: { password } })
}

export const erasePost = (id, reason, adminKey) => {
  return axios.post(
    `${chanUrl}/_/v2/post/${id}`,
    { reason },
    {
      headers: {
        Key: adminKey,
        'Content-type': 'application/json;charset=utf-8',
        Accept: 'application/json;charset=utf-8'
      }
    }
  )
}
