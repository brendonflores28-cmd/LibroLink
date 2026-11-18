# LibroLink web (React + Vite)

React 18, React Router, Axios. The Bearer token is kept in `localStorage`; the token abilities
(returned by GET /auth/me) decide which buttons and pages a role sees.

```
npm install
cp .env.example .env      # VITE_API_URL=http://127.0.0.1:8000/api/v1
npm run dev               # http://127.0.0.1:5173
npm run build
```

Pages: login, register, home, smart search, records (filters, sort, pagination), record detail,
record form, authors, PDF viewer with ask-PDF chat, citations, access holds, my records,
manager users, audit trail, sessions.
