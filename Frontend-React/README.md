# LibroLink frontend (React + Vite)

```
npm install
npm run dev      # http://localhost:5173
```
The dev server forwards `/api` to Laravel at http://127.0.0.1:8000.

| Page | Path | Proposal |
|---|---|---|
| Smart Search with related PDFs, filters | `/` | FR-06, FR-07, Figure 6 |
| Record page: summary, keywords, related studies, hold request | `/records/:id` | FR-04, FR-13, FR-14 |
| Paper viewer with watermark + Ask about this paper | `/records/:id/view` | FR-08, FR-09, FR-10, Figure 7 |
| Citation generator (APA, MLA, ACM, IEEE) | Cite button | FR-12, Figure 8 |
| Faculty Publications and submissions | `/publications` | FR-11 |
| My Chats | `/chats` | FR-09 |
| Add/edit record, upload PDF, correct OCR text | `/records/new`, `/records/:id/edit` | FR-02, FR-03 |
| Manage records, verify submissions | `/admin/records` | FR-02, FR-11 |
| Access holds | `/admin/holds` | FR-14 |
| Users and question limits | `/admin/users` | FR-16 |
| Reports and activity logs | `/admin/reports` | FR-15 |
