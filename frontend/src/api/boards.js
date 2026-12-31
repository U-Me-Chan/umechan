import axios from 'axios'

import { chanUrl } from '../config'

export const getBoardList = () => {
  return axios.get(`${chanUrl}/v2/board`)
}

export const getBoardData = (tag, params) => {
  return axios.get(`${chanUrl}/v2/board/${tag}`, { params })
}
