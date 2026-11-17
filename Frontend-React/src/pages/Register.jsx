import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { HOME_BY_ROLE, useAuth } from '../lib/auth'
import FieldError from '../components/FieldError'
import FooterLinks from '../components/FooterLinks'
import Logo from '../components/Logo'
import PasswordRules, { passwordOk } from '../components/PasswordRules'

export default function Register() {
  const { register } = useAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({ name: '', email: '', password: '', password_confirmation: '' })
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  async function submit(e) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const me = await register(form)
      navigate(HOME_BY_ROLE[me.role] || '/', { replace: true })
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
        <h1 className="auth-title">Create your account</h1>
        <p className="muted">For students of Mindoro State University – Bongabong Campus.</p>
        <form className="form" onSubmit={submit}>
          <label>Full name<input name="name" value={form.name} onChange={set('name')} required /><FieldError error={error} name="name" /></label>
          <label>E-mail<input type="email" name="email" value={form.email} onChange={set('email')} required /><FieldError error={error} name="email" /></label>
          <label>Password<input type="password" name="password" value={form.password} onChange={set('password')} required minLength={8} /><FieldError error={error} name="password" /></label>
          <PasswordRules password={form.password} />
          <label>Confirm password<input type="password" name="password_confirmation" value={form.password_confirmation} onChange={set('password_confirmation')} required /></label>
          {form.password_confirmation && <PasswordRules password={form.password_confirmation} match={form.password === form.password_confirmation} onlyMatch />}
          <button className="btn" disabled={busy || !passwordOk(form.password)}>{busy ? 'Creating…' : 'Create account'}</button>
        </form>
        <p className="small muted">By creating an account you agree to the <Link to="/terms">Terms of Use</Link> and the <Link to="/privacy">Privacy Policy</Link>.</p>
        <p className="small">Already registered? <Link to="/login">Sign in</Link></p>
        <FooterLinks />
      </div>
    </div>
  )
}
