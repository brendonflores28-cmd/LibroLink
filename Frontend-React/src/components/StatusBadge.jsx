import { STATUSES } from '../lib/api'

export default function StatusBadge({ status }) {
  if (!status) return null
  return <span className={`status status-${status}`}>{STATUSES[status] || status}</span>
}
