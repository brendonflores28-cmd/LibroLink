import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { HOME_BY_ROLE, useAuth } from './lib/auth'
import Layout from './components/Layout'
import Landing from './pages/Landing'
import Login from './pages/Login'
import Register from './pages/Register'
import Home from './pages/Home'
import Search from './pages/Search'
import Records from './pages/Records'
import RecordDetail from './pages/RecordDetail'
import RecordForm from './pages/RecordForm'
import Authors from './pages/Authors'
import AuthorDetail from './pages/AuthorDetail'
import Viewer from './pages/Viewer'
import MyChats from './pages/MyChats'
import MyRecords from './pages/MyRecords'
import Holds from './pages/Holds'
import Account from './pages/Account'
import Settings from './pages/Settings'
import Users from './pages/admin/Users'
import Audit from './pages/admin/Audit'
import Sessions from './pages/admin/Sessions'
import { Cookies, Privacy, Terms } from './pages/Legal'
import NotFound from './pages/NotFound'
import CookieNotice from './components/CookieNotice'

function Protected({ children }) {
  const { user, loading } = useAuth()
  const { pathname } = useLocation()
  if (loading) return <div className="boot">Loading LibroLink…</div>
  // The front page is public: a visitor who is not signed in sees the landing page at /, and the sign-in form everywhere else.
  if (!user) return pathname === '/' ? <Landing /> : <Navigate to="/login" replace />
  return children
}

/** Sends users who lack the ability back to their own landing page. */
function Needs({ ability, alt, role: only, children }) {
  const { can, role } = useAuth()
  const allowed = (!ability || can(ability) || (alt && can(alt))) && (!only || role === only)
  return allowed ? children : <Navigate to={HOME_BY_ROLE[role] || '/'} replace />
}

export default function App() {
  const { user, role } = useAuth()
  const landing = HOME_BY_ROLE[role] || '/'
  return (
    <>
    <Routes>
      <Route path="/privacy" element={<Privacy />} />
      <Route path="/terms" element={<Terms />} />
      <Route path="/cookies" element={<Cookies />} />
      <Route path="/login" element={user ? <Navigate to={landing} replace /> : <Login />} />
      <Route path="/register" element={user ? <Navigate to={landing} replace /> : <Register />} />
      <Route element={<Protected><Layout /></Protected>}>
        <Route path="/" element={<Home />} />
        <Route path="/search" element={<Search />} />
        <Route path="/records" element={<Records />} />
        <Route path="/records/new" element={<Needs ability="record:create" alt="record:own:create"><RecordForm /></Needs>} />
        <Route path="/records/:id" element={<RecordDetail />} />
        <Route path="/records/:id/edit" element={<RecordForm />} />
        <Route path="/records/:id/view" element={<Viewer />} />
        <Route path="/authors" element={<Authors />} />
        <Route path="/authors/:id" element={<AuthorDetail />} />
        <Route path="/chats" element={<MyChats />} />
        <Route path="/my-records" element={<Needs ability="record:own:create"><MyRecords /></Needs>} />
        <Route path="/holds" element={<Needs ability="hold:review" alt="hold:request"><Holds /></Needs>} />
        <Route path="/account" element={<Account />} />
        <Route path="/settings" element={<Settings />} />
        <Route path="/admin/users" element={<Needs role="manager"><Users /></Needs>} />
        <Route path="/admin/audit" element={<Needs role="manager"><Audit /></Needs>} />
        <Route path="/admin/sessions" element={<Needs role="manager"><Sessions /></Needs>} />
      </Route>
      <Route path="*" element={<NotFound />} />
    </Routes>
    <CookieNotice />
    </>
  )
}
