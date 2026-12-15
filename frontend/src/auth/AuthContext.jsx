import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import api, { TOKEN_KEY } from '../api/client'

const AuthContext = createContext(null)

export function dashboardPathFor(user) {
  if (!user) return '/patient/login'
  if (user.role === 'doctor') return '/doctor/dashboard'
  if (user.role === 'admin') return '/admin'
  return '/patient/dashboard'
}

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(() => Boolean(localStorage.getItem(TOKEN_KEY)))

  const clearSession = useCallback(() => {
    localStorage.removeItem(TOKEN_KEY)
    setUser(null)
  }, [])

  const saveSession = useCallback((data) => {
    localStorage.setItem(TOKEN_KEY, data.token)
    setUser(data.user)
    return data.user
  }, [])

  // Page refresh par token se session wapas lao.
  useEffect(() => {
    const token = localStorage.getItem(TOKEN_KEY)
    if (!token) return
    api.get('/me')
      .then((response) => setUser(response.data.data))
      .catch(() => clearSession())
      .finally(() => setLoading(false))
  }, [clearSession])

  const login = useCallback(async (email, password) => {
    const response = await api.post('/auth/login', { email, password })
    return saveSession(response.data.data)
  }, [saveSession])

  const registerPatient = useCallback(async (payload) => {
    const response = await api.post('/auth/register-user', payload)
    return saveSession(response.data.data)
  }, [saveSession])

  const registerDoctor = useCallback(async (payload) => {
    const response = await api.post('/auth/register-doctor', payload)
    return saveSession(response.data.data)
  }, [saveSession])

  const logout = useCallback(async () => {
    try {
      await api.post('/auth/logout')
    } catch {
      // Token pehle hi khatam ho to bhi local session saaf kar do.
    }
    clearSession()
  }, [clearSession])

  const deleteAccount = useCallback(async (currentPassword) => {
    await api.delete('/me', { data: { current_password: currentPassword } })
    clearSession()
  }, [clearSession])

  const value = useMemo(() => ({
    user, setUser, loading, login, registerPatient, registerDoctor, logout, deleteAccount,
  }), [user, loading, login, registerPatient, registerDoctor, logout, deleteAccount])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) throw new Error('useAuth must be used inside AuthProvider')
  return context
}
