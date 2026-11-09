import { Link } from 'react-router-dom'
import { useAuth } from '../lib/auth'
import FooterLinks from '../components/FooterLinks'
import Logo from '../components/Logo'

const UPDATED = '10 November 2026'

function Shell({ title, children }) {
  const { user } = useAuth()
  return (
    <div className="legal-wrap">
      <header className="legal-top">
        <Link to={user ? '/' : '/login'} aria-label="LibroLink home"><Logo size={34} tag={false} /></Link>
        <Link to={user ? '/' : '/login'} className="btn-link small">← Back to LibroLink</Link>
      </header>
      <main className="legal">
        <h1>{title}</h1>
        <p className="muted">Last updated: {UPDATED}</p>
        {children}
      </main>
      <footer className="footer">
        <FooterLinks />
        <p>LibroLink · Mindoro State University – Bongabong Campus</p>
      </footer>
    </div>
  )
}

export function Privacy() {
  return (
    <Shell title="Privacy Policy">
      <p>
        LibroLink is a research knowledge management system built as an ITC 311 project at Mindoro State University – Bongabong Campus.
        This page explains, in plain language, what personal data the system keeps, why, and what your rights are under the
        Data Privacy Act of 2012 (Republic Act No. 10173) of the Philippines.
      </p>

      <h2>What we collect</h2>
      <ul>
        <li><strong>Account data:</strong> your name, e-mail address and role (student, faculty, librarian or manager). Your password is stored only as a one-way hash, so nobody can read it.</li>
        <li><strong>Sign-in sessions:</strong> the time, IP address and browser/device description of each sign-in, so suspicious sign-ins can be spotted and ended.</li>
        <li><strong>Audit trail:</strong> a log of important actions (for example sign-in, adding a record, uploading a PDF, asking a question) with the date and IP address.</li>
        <li><strong>Your chats:</strong> the questions you ask about a paper and the answers you receive, kept per paper so you can read them again under "My Chats".</li>
        <li><strong>Research records:</strong> titles, abstracts, keywords, author names and PDF files added to the library.</li>
      </ul>

      <h2>Why we use it</h2>
      <ul>
        <li>To let you sign in and use the features your role allows.</li>
        <li>To keep the system secure and to investigate misuse (rate limiting, audit trail, session control).</li>
        <li>To show your question history and to apply the daily question limit.</li>
      </ul>
      <p>We do not use your data for advertising, profiling or analytics, and we never sell it.</p>

      <h2>The AI answer feature and Google Gemini</h2>
      <p>
        When you ask a question about a paper, your question and a few short passages from that paper are sent to Google's Gemini service,
        which writes the answer. Your name and e-mail address are not sent. Please do not type personal or sensitive information into the question box.
        If the AI service is unavailable, LibroLink answers by quoting passages from the paper itself.
      </p>

      <h2>Who can see your data</h2>
      <ul>
        <li>Other signed-in users can see your name and the records you authored. Your e-mail address, role and account status are visible only to you, the librarian and managers.</li>
        <li>Your chat history is visible to you. Managers can see the audit trail and sessions for security purposes.</li>
        <li>Visitors who are not signed in cannot browse records.</li>
      </ul>

      <h2>How long we keep it</h2>
      <p>
        Account data, chats and logs are kept while your account exists, because they are needed for security review.
        When a manager deletes an account, its sessions and chats are deleted with it. There is no automatic deletion schedule yet; you can ask a manager to remove your data at any time.
      </p>

      <h2>How we protect it</h2>
      <ul>
        <li>Role-based access: each role can only use the actions it needs, and the server checks this on every request.</li>
        <li>Hashed passwords, short-lived sign-in tokens and limits on repeated login attempts.</li>
        <li>Uploads are restricted to real PDF files, and responses carry security headers.</li>
        <li>For a public deployment, the site must be served over HTTPS (see the deployment guide).</li>
      </ul>

      <h2>Your rights</h2>
      <p>
        You may ask to see the data we hold about you, correct it, have it deleted, object to its processing, or receive a copy.
        Contact the LibroLink manager (system administrator) for any of these. If you are not satisfied, you may complain to the
        {' '}<a href="https://privacy.gov.ph" target="_blank" rel="noreferrer noopener">National Privacy Commission</a>.
      </p>

      <h2>Cookies</h2>
      <p>LibroLink does not set cookies. See <Link to="/cookies">Cookies &amp; Storage</Link>.</p>

      <h2>Changes</h2>
      <p>If this policy changes, the date at the top will change. Significant changes will be announced inside LibroLink.</p>
    </Shell>
  )
}

export function Terms() {
  return (
    <Shell title="Terms of Use">
      <p>By using LibroLink you agree to these terms. If you do not agree, please do not use the system.</p>

      <h2>1. Who it is for</h2>
      <p>LibroLink is for students, faculty and staff of Mindoro State University – Bongabong Campus and approved guests. It is a student-built academic project and is provided for study and research.</p>

      <h2>2. Your account</h2>
      <ul>
        <li>Keep your password private. You are responsible for what is done with your account.</li>
        <li>Use a strong password: at least 8 characters with upper-case and lower-case letters and a number.</li>
        <li>Tell a manager at once if you think someone else has used your account.</li>
      </ul>

      <h2>3. Research records and copyright</h2>
      <ul>
        <li>Each paper belongs to its authors or publisher. Many are open access under licences such as Creative Commons; others are shared for study within the campus.</li>
        <li>You may read, quote with proper citation, and use the citation tool. You may not copy, republish or sell full papers without permission from the rights holder.</li>
        <li>Plagiarism is not allowed. Always cite the work you use.</li>
        <li>If you are an author or publisher and want a record changed, restricted or removed, ask the librarian or a manager. Restricted records can be put on hold so that only the abstract and citation are shown.</li>
      </ul>

      <h2>4. AI answers</h2>
      <p>
        Answers are written by an AI from passages of the paper you are reading. They can be incomplete or wrong. They are a study aid, not a replacement for reading the paper.
        Always check the cited page before relying on an answer. Each user may ask up to 20 questions per day unless a manager sets a different limit.
      </p>

      <h2>5. Acceptable use</h2>
      <ul>
        <li>Do not try to break, overload or bypass the security of the system, or access another person's data.</li>
        <li>Do not upload files that are not genuine research documents, or that you have no right to share.</li>
        <li>Do not put personal or sensitive information in questions to the AI.</li>
      </ul>

      <h2>6. Suspension</h2>
      <p>A manager may suspend an account that breaks these terms or threatens the security of the system.</p>

      <h2>7. No warranty</h2>
      <p>LibroLink is provided "as is" without guarantees of availability or accuracy. The authors of the system are not liable for losses from its use, to the extent the law allows.</p>

      <h2>8. Privacy</h2>
      <p>How we handle personal data is described in the <Link to="/privacy">Privacy Policy</Link>.</p>
    </Shell>
  )
}

export function Cookies() {
  return (
    <Shell title="Cookies & Storage">
      <p><strong>LibroLink does not set any cookies</strong> and contains no advertising, tracking pixels or third-party analytics.</p>
      <p>To work, the site keeps a few small items in your browser's local storage. They never leave your device except the sign-in token, which is sent to the LibroLink server to prove who you are.</p>
      <table className="legal-table">
        <thead><tr><th>Name</th><th>Purpose</th><th>Type</th></tr></thead>
        <tbody>
          <tr><td><code>librolink_token</code></td><td>Keeps you signed in. Removed when you log out.</td><td>Essential</td></tr>
          <tr><td><code>librolink_tutorial_done</code></td><td>Remembers that you finished or skipped the welcome tour.</td><td>Preference</td></tr>
          <tr><td><code>librolink_notice_seen</code></td><td>Remembers that you read the privacy notice.</td><td>Preference</td></tr>
        </tbody>
      </table>
      <p>Because nothing is used for tracking, no consent choice is needed. You can clear these items at any time in your browser settings (this will sign you out and show the tour again).</p>
      <p>Read more in the <Link to="/privacy">Privacy Policy</Link>.</p>
    </Shell>
  )
}
