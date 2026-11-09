/** LibroLink logo: an open book whose pages are joined by a link, in the campus navy and gold. */
export function LogoMark({ size = 36, title = 'LibroLink' }) {
  return (
    <svg width={size} height={size} viewBox="0 0 64 64" role="img" aria-label={title} xmlns="http://www.w3.org/2000/svg">
      <rect width="64" height="64" rx="14" fill="#16355c" />
      <path d="M32 19c-5-3.2-12-3.6-18-2v26c6-1.6 13-1.2 18 2 5-3.2 12-3.6 18-2V17c-6-1.6-13-1.2-18 2Z" fill="#fff" />
      <path d="M32 19v26" stroke="#16355c" strokeWidth="2" />
      <path d="M18.5 24.5c3-.7 6.2-.6 9 .6M18.5 30c3-.7 6.2-.6 9 .6" stroke="#9db4d3" strokeWidth="1.8" strokeLinecap="round" />
      <circle cx="43" cy="26" r="2.6" fill="#e3a72f" />
      <circle cx="48" cy="36" r="2.6" fill="#e3a72f" />
      <circle cx="38" cy="36.5" r="2.6" fill="#e3a72f" />
      <path d="M43 26l5 10M43 26l-5 10.5M38 36.5h10" stroke="#e3a72f" strokeWidth="1.5" strokeLinecap="round" />
    </svg>
  )
}

export default function Logo({ light = false, size = 36, tag = true }) {
  return (
    <span className={`logo${light ? ' logo-light' : ''}`}>
      <LogoMark size={size} />
      <span className="logo-text">
        <span className="logo-name">Libro<b>Link</b></span>
        {tag && <span className="logo-tag">MinSU Bongabong · Research Hub</span>}
      </span>
    </span>
  )
}
