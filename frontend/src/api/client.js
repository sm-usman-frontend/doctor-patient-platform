import axios from 'axios'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api/v1',
  headers: { Accept: 'application/json' },
})

export const TOKEN_KEY = 'auth_token'

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY)
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

// Backend validation errors ko form ke liye saaf shape mein lao.
export function extractErrors(error, fallbackMessage) {
  const data = error?.response?.data
  if (data?.errors && Object.keys(data.errors).length > 0) {
    return { fields: data.errors, message: data.message || fallbackMessage }
  }
  return { fields: {}, message: data?.message || fallbackMessage }
}

export default api
