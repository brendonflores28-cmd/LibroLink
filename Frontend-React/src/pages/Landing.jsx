import { Link } from 'react-router-dom'
import Logo from '../components/Logo'
import FooterLinks from '../components/FooterLinks'

const FEATURES = [
  ['Search by meaning', 'Type an idea, not an exact title. LibroLink finds theses, capstones and faculty publications that mean the same thing, and shows the matching passage.'],
  ['Read the full copy', 'Open the PDF in the built-in viewer. Related studies and page labels help you jump to the right page.'],
  ['Ask the paper', 'Ask a question about the study you are reading. The answer comes from the paper itself and points to its page.'],
  ['Cite in one click', 'Copy a citation in APA, MLA, IEEE, Chicago or Harvard style.'],
]

/** Public front page. People who are not signed in see this first, not the sign-in form. */
export default function Landing() {
  return (
    <div className="landing">
      <header className="landing-bar">
        <Logo light size={40} tag={false} />
        <nav aria-label="Account">
          <Link className="btn-ghost" to="/login">Sign in</Link>
          <Link className="btn" to="/register">Create an account</Link>
        </nav>
      </header>

      <main>
        <section className="lp-hero">
          <div>
          <p className="eyebrow">Mindoro State University · Bongabong Campus</p>
          <h1 className="lp-hero-title">Every study of the campus, one library away.</h1>
          <p className="lp-hero-text">
            LibroLink is the research knowledge hub of the campus. Search theses, capstone projects and faculty
            publications by meaning, read the full copy, and ask questions about a paper with answers that point to the page.
          </p>
          <div className="lp-hero-actions">
            <Link className="btn" to="/login">Sign in</Link>
            <Link className="btn-ghost" to="/register">New student? Create an account</Link>
          </div>
          </div>
          <div className="book" aria-hidden="true">
            <div className="book-page"><span /><span /><span /><span /></div>
            <div className="book-page"><span /><span /><span /><span /></div>
          </div>
        </section>

        <section className="features" aria-label="What LibroLink does">
          {FEATURES.map(([title, text]) => (
            <article key={title} className="feature">
              <h2>{title}</h2>
              <p>{text}</p>
            </article>
          ))}
        </section>

        <section className="roles" aria-label="Who uses LibroLink">
          <h2>Made for the whole campus</h2>
          <ul>
            <li><strong>Students</strong> search, read, ask and cite.</li>
            <li><strong>Faculty</strong> submit published studies and protect them with an access hold.</li>
            <li><strong>Librarians</strong> upload and digitize full copies and keep the records in order.</li>
            <li><strong>Managers</strong> manage accounts, sessions and the audit trail.</li>
          </ul>
        </section>
      </main>

      <footer className="landing-foot">
        <p>LibroLink · Mindoro State University – Bongabong Campus · ITC 311 project</p>
        <FooterLinks />
      </footer>
    </div>
  )
}
