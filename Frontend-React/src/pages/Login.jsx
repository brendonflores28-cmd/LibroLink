import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { HOME_BY_ROLE, useAuth } from '../lib/auth'
import ErrorBox from '../components/ErrorBox'
import FooterLinks from '../components/FooterLinks'
import Logo from '../components/Logo'

export default function Login() {
  const { login } = useAuth()
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  async function submit(e) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const me = await login(email, password)
      navigate(HOME_BY_ROLE[me.is_manager ? 'manager' : me.role] || '/', { replace: true })
    } catch (err) {
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="auth">
      <div className="auth-card">
        <Logo size={44} tag={false} />
        <h1 className="auth-title">Sign in</h1>
        <p className="muted">Research Knowledge Hub of Mindoro State University – Bongabong Campus</p>
        <form className="form" onSubmit={submit}>
          <ErrorBox error={error} />
          <label>E-mail<input type="email" name="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required /></label>
          <label>Password<input type="password" name="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required minLength={8} /></label>
          <button className="btn" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button>
        </form>
        <p className="small">New student? <Link to="/register">Create an account</Link></p>
        <FooterLinks />
      </div>
    </div>
  )
}
