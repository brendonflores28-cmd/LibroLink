import RecordTable from '../components/RecordTable'
import { useAuth } from '../lib/auth'

/** Faculty publications (or a student's own records): everything the signed-in user owns. */
export default function MyRecords() {
  const { user, role } = useAuth()
  return <RecordTable endpoint={`/users/${user.id}/records`} title={role === 'faculty' ? 'My Publications' : 'My Records'} />
}
