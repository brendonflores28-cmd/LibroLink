import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import { api, csrfCookie, sessionHint, setUnauthorizedHandler } from './api'
import { toast } from './notify'
import { applyPrefs, resetPrefs } from './prefs'

const AuthContext = createContext(null)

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
  const [loading, setLoading] = useState(sessionHint.get())

  const clear = useCallback(() => {
    sessionHint.clear()
    resetPrefs()
    setUser(null)
    setAbilities([])
  }, [])

  const loadMe = useCallback(async () => {
    const res = await api('GET', '/auth/me')
    setUser(res.data)
    setAbilities(res.data.abilities || [])
    // the user's theme and list size (Settings page); a failure here must never block signing in
    api('GET', '/settings').then((s) => applyPrefs(s.data?.mine)).catch(() => {})
    return res.data
  }, [])

  useEffect(() => {
    setUnauthorizedHandler(clear)
    if (sessionHint.get()) loadMe().catch(clear).finally(() => setLoading(false))
  }, [clear, loadMe])

  async function login(email, password) {
    await csrfCookie()
    await api('POST', '/auth/login', { email, password })
    sessionHint.set()
    const me = await loadMe()
    toast(`Welcome back, ${me.name?.split(' ')[0] || 'there'}`)
    return me
  }

  async function register(form) {
    await csrfCookie()
    await api('POST', '/auth/register', form)
    sessionHint.set()
    const me = await loadMe()
    toast('Your account is ready')
    return me
  }

  async function logout() {
    try { await api('POST', '/auth/logout') } catch { /* the session may already be over */ }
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
