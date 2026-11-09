import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import { api, setUnauthorizedHandler, tokenStore } from './api'
import { toast } from './notify'

const AuthContext = createContext(null)

/** Reads the abilities the API wrote into the JWT at login. */
function abilitiesFrom(token) {
  try {
    const payload = token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')
    return JSON.parse(atob(payload)).abilities || []
  } catch {
    return []
  }
}

/** Where each role lands after login. */
export const HOME_BY_ROLE = {
  manager: '/admin/users',
  librarian: '/records',
  faculty: '/my-records',
  user: '/search',
}

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [abilities, setAbilities] = useState([])
  const [questions, setQuestions] = useState(null)
  const [loading, setLoading] = useState(!!tokenStore.get())

  const clear = useCallback(() => {
    tokenStore.clear()
    setUser(null)
    setAbilities([])
  }, [])

  const loadMe = useCallback(async () => {
    const res = await api('GET', '/auth/me')
    setUser(res.data)
    setAbilities(abilitiesFrom(tokenStore.get() || ''))
    return res.data
  }, [])

  useEffect(() => {
    setUnauthorizedHandler(clear)
    if (tokenStore.get()) loadMe().catch(clear).finally(() => setLoading(false))
  }, [clear, loadMe])

  async function login(email, password) {
    const res = await api('POST', '/auth/login', { email, password })
    tokenStore.set(res.data.access_token)
    const me = await loadMe()
    toast(`Welcome back, ${me.name?.split(' ')[0] || 'there'}`)
    return me
  }

  async function register(form) {
    const res = await api('POST', '/auth/register', form)
    tokenStore.set(res.data.access_token)
    const me = await loadMe()
    toast('Your account is ready')
    return me
  }

  async function logout() {
    try { await api('POST', '/auth/logout') } catch { /* token may already be invalid */ }
    clear()
    toast('You have been signed out', 'info')
  }

  const can = (ability) => abilities.includes(ability)
  const role = user ? (user.is_manager ? 'manager' : user.role) : null

  /** Mirrors RecordPolicy so buttons only show when the API would allow the action. */
  const owns = (record) => Number(record?.relationships?.author?.data?.id) === Number(user?.id)
  const canEditRecord = (record) => can('record:update') || (can('record:own:update') && owns(record))
  const canDeleteRecord = (record) => can('record:delete') || (can('record:own:delete') && owns(record))
  const canRequestHold = (record) => can('hold:review') || (can('hold:request') && owns(record))

  return (
    <AuthContext.Provider value={{
      user, role, abilities, questions, setQuestions, loading, login, register, logout, reload: loadMe,
      can, owns, canEditRecord, canDeleteRecord, canRequestHold,
    }}>
      {children}
    </AuthContext.Provider>
  )
}

export const useAuth = () => useContext(AuthContext)
