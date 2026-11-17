/** Wraps every occurrence of the given words in <mark>. `words` come from the search API (matched terms). */
export default function Highlight({ text, words }) {
  if (!text) return null
  const list = [...new Set((words || []).map((w) => w.trim()).filter((w) => w.length > 1))]
  if (!list.length) return text
  const escaped = list.sort((a, b) => b.length - a.length).map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
  const pattern = new RegExp(`(${escaped.join('|')})`, 'gi')
  const lower = new Set(list.map((w) => w.toLowerCase()))
  return text.split(pattern).map((part, i) => (lower.has(part.toLowerCase()) ? <mark key={i}>{part}</mark> : part))
}
