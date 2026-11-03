import SessionList from '../../components/SessionList'

export default function Sessions() {
  return (
    <div>
      <h1>Sessions</h1>
      <p className="muted">Everyone who is signed in. End a session to sign that device out at once.</p>
      <SessionList all />
    </div>
  )
}
