import axios from 'axios'

import { baseUrl } from '../config'

export const putTrackToQueue = (trackId) => {
  return axios.put(`${baseUrl}/radio/queue`, { track_id: trackId })
}

export const getQueue = () => {
  return axios.get(`${baseUrl}/radio/queue`)
}

export const getTrackList = (offset, limit, artistSubstr, titleSubstr) => {
  return axios.get(`${baseUrl}/radio/tracks`, {
    params: {
      offset,
      limit,
      artist_substr: artistSubstr,
      title_substr: titleSubstr
    }
  })
}
