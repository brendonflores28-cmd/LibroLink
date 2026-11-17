import { Check, X } from 'lucide-react'

export const PASSWORD_RULES = [
  { key: 'length', label: 'At least 8 characters', test: (p) => p.length >= 8 },
  { key: 'upper', label: 'One uppercase letter (A-Z)', test: (p) => /[A-Z]/.test(p) },
  { key: 'lower', label: 'One lowercase letter (a-z)', test: (p) => /[a-z]/.test(p) },
  { key: 'number', label: 'One number (0-9)', test: (p) => /\d/.test(p) },
]

export const passwordOk = (p) => PASSWORD_RULES.every((r) => r.test(p || ''))

/**
 * Live checklist: grey circle before typing, red when a rule is still not met, green check when it is.
 * Mirrors the server rule (min 8, upper + lower case, a number). `match` adds a "passwords match" line.
 */
export default function PasswordRules({ password, match, onlyMatch = false }) {
  const p = password || ''
  const typed = p.length > 0
  const matchRule = { key: 'match', label: 'Passwords match', test: () => match }
  const rules = onlyMatch ? [matchRule] : match === undefined ? PASSWORD_RULES : [...PASSWORD_RULES, matchRule]
  return (
    <ul className="pw-rules" aria-label="Password requirements" data-testid="pw-rules">
      {rules.map((r) => {
        const ok = r.test(p)
        const state = !typed ? 'idle' : ok ? 'ok' : 'bad'
        return (
          <li key={r.key} className={`pw-rule pw-${state}`} data-state={state}>
            <span className="pw-icon" aria-hidden="true">{state === 'ok' ? <Check size={12} strokeWidth={3} /> : state === 'bad' ? <X size={12} strokeWidth={3} /> : null}</span>
            <span>{r.label}</span>
            <span className="sr-only">{state === 'ok' ? ' (met)' : ' (not met yet)'}</span>
          </li>
        )
      })}
    </ul>
  )
}
