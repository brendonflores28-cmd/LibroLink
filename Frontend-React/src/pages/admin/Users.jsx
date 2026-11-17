import { useCallback, useEffect, useState } from 'react'
import { api, qs, ROLE_LABELS } from '../../lib/api'
import { ask, toast } from '../../lib/notify'
import ErrorBox from '../../components/ErrorBox'
import FieldError from '../../components/FieldError'
import Modal from '../../components/Modal'
import PasswordRules from '../../components/PasswordRules'
import Pagination from '../../components/Pagination'

const EMPTY = { name: '', email: '', password: '', role: 'user', isManager: false, isActive: true }

/** Manager: list, create, edit and delete users (role, active flag, manager flag). */
export default function Users() {
  const [name, setName] = useState('')
  const [applied, setApplied] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState(null)
  const [error, setError] = useState(null)
  const [editing, setEditing] = useState(null) // null | 'new' | user resource

  const load = useCallback(() => {
    api('GET', '/users' + qs({ name: applied ? `*${applied}*` : '', sort: 'name', page, perPage: 15 })).then(setResult).catch(setError)
  }, [applied, page])
  useEffect(load, [load])

  async function remove(u) {
    if (!(await ask({ title: `Delete ${u.attributes.name}?`, text: 'Their records and chats are deleted too. This cannot be undone.', confirmText: 'Delete user', danger: true }))) return
    setError(null)
    try {
      await api('DELETE', `/users/${u.id}`)
      toast('User deleted')
      load()
    } catch (e) {
      setError(e)
    }
  }

  return (
    <div>
      <div className="page-head">
        <h1>Users</h1>
        <button className="btn" onClick={() => setEditing('new')}>New user</button>
      </div>
      <form className="toolbar" onSubmit={(e) => { e.preventDefault(); setPage(1); setApplied(name.trim()) }}>
        <input value={name} onChange={(e) => setName(e.target.value)} placeholder="Search by name" aria-label="Search users" />
        <button className="btn-ghost">Search</button>
      </form>
      <ErrorBox error={error} />
      <div className="table-wrap">
        <table className="table">
          <thead><tr><th>Name</th><th>E-mail</th><th>Role</th><th>Active</th><th><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>
            {result?.data.map((u) => {
              const a = u.attributes
              return (
                <tr key={u.id}>
                  <td>{a.name}</td>
                  <td>{a.email}</td>
                  <td>{a.isManager ? 'Manager' : ROLE_LABELS[a.role] || a.role}</td>
                  <td>{a.isActive ? 'Yes' : 'No'}</td>
                  <td className="row-actions">
                    <button className="btn-small btn-ghost" onClick={() => setEditing(u)}>Edit</button>
                    <button className="btn-small btn-danger" onClick={() => remove(u)}>Delete</button>
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      <Pagination meta={result?.meta} onPage={setPage} />
      {editing && (
        <UserModal
          user={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={(msg) => { setEditing(null); toast(msg); load() }}
        />
      )}
    </div>
  )
}

function UserModal({ user, onClose, onSaved }) {
  const a = user?.attributes
  const [form, setForm] = useState(user
    ? { name: a.name, email: a.email, password: '', role: a.role, isManager: a.isManager, isActive: a.isActive }
    : EMPTY)
  const [error, setError] = useState(null)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })

  async function submit(e) {
    e.preventDefault()
    setError(null)
    const attributes = { name: form.name, email: form.email, role: form.role, isManager: form.isManager, isActive: form.isActive }
    if (form.password) attributes.password = form.password
    try {
      if (user) await api('PATCH', `/users/${user.id}`, { data: { attributes } })
      else await api('POST', '/users', { data: { attributes } })
      onSaved(user ? 'User updated.' : 'User created.')
    } catch (err) {
      setError(err)
    }
  }

  return (
    <Modal title={user ? 'Edit user' : 'New user'} onClose={onClose}>
      <form className="form" onSubmit={submit} noValidate>
        {error && !Object.keys(error.fields || {}).length && <ErrorBox error={error} />}
        <label>Name<input name="name" value={form.name} onChange={set('name')} /><FieldError error={error} name="name" /></label>
        <label>E-mail<input name="email" value={form.email} onChange={set('email')} /><FieldError error={error} name="email" /></label>
        <label>Password {user && <span className="muted small">(leave empty to keep)</span>}
          <input type="password" name="password" value={form.password} onChange={set('password')} /><FieldError error={error} name="password" />
        </label>
        {(!user || form.password) && <PasswordRules password={form.password} />}
        <label>Role
          <select name="role" value={form.role} onChange={set('role')}>
            <option value="user">Student</option>
            <option value="faculty">Faculty</option>
            <option value="librarian">Librarian</option>
          </select>
          <FieldError error={error} name="role" />
        </label>
        <label className="check"><input type="checkbox" name="isManager" checked={form.isManager} onChange={set('isManager')} /> Manager</label>
        <label className="check"><input type="checkbox" name="isActive" checked={form.isActive} onChange={set('isActive')} /> Active account</label>
        <button className="btn">{user ? 'Save changes' : 'Create user'}</button>
      </form>
    </Modal>
  )
}
