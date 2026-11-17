import { STATUSES } from '../lib/api'
import { useAuth } from '../lib/auth'

/** Words, never letters. Only librarians and managers see statuses; everyone else sees just "On hold". */
export default function StatusBadge({ status }) {
  const { can } = useAuth()
  if (!status) return null
  if (!can('record:update') && status !== 'H') return null
  return <span className={`status status-${status}`}>{STATUSES[status] || status}</span>
}
