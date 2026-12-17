# SpendWise: Student Budget & Expense Tracker

Final Assessment project for an Internet Programming course. Sector: Finance and Financial Literacy.

## What it is
A web app that helps students and beginner budgeters manage limited or irregular income. Users can:
- record income and expenses (never dated after today), and set up recurring payments that are added on their due dates
- keep money in several accounts (M-Pesa, Cash, Bank...) and transfer between them (transfers never count as spending)
- categorize transactions, with their own editable categories and one level of sub-categories
- set monthly spending limits (budgets) per category
- create savings goals
- view a dashboard with spending by category, expenses vs. budget, and monthly totals

## Stack (set by the approved concept note, do not swap)
- Frontend: HTML, CSS, plain JavaScript
- Backend: PHP
- Database: MySQL
- Local dev and testing: XAMPP (Apache + MySQL)

## Scope limits
- Manual entry only. No bank-account connections or external financial APIs.
- No professional financial advice in the app.
- Use only synthetic sample data, never real personal financial data.

## Working with AI on this project
The student uses AI for brainstorming, explanations, and debugging, and must review, test, and acknowledge AI-assisted work. So:
- Explain non-obvious code so the student can defend it in an assessment.
- Keep the code at a level a course submission expects. Avoid frameworks or tooling outside the stack above unless the student asks.
- Note in commits or docs where AI helped, if the student asks for an acknowledgement log.

## Assessment requirements (BIT221 / DIT142 final project, 60 marks)
The full guide is not in the repo. What it means for the build:
- **Every core feature above must work.** The demo and functionality criterion carries 10 marks, the most of any.
- **Each technology must be visible.** HTML structures the pages. CSS must be responsive. JavaScript handles interactivity and client-side form validation. PHP holds the server logic. MySQL holds the data. The rubric gives 5 marks each to HTML & CSS (together), JavaScript, PHP, and MySQL design & integration.
- **Full rubric (60):** concept note 5, problem definition 5, slides 5, demo & functionality 10, HTML & CSS 5, JavaScript 5, PHP 5, MySQL 5, GitHub & version control 5, code understanding & technical defense 5, Q&A 5.
- **Validation and error handling:** validate on the client in JS and again on the server in PHP. Handle errors so they don't crash the app.
- **Code quality:** organize files sensibly and write meaningful comments. The panel will ask the student to explain the structure.
- **GitHub history is graded as evidence of development.** Make small, frequent commits with clear messages. Don't squash everything into one commit.
- **Deliverables:** source code, the GitHub link, a MySQL `.sql` export (keep `database/spendwise.sql` current), and a 5–6 slide PowerPoint. The slides cover title, problem, objectives, technologies, features with screenshots, and conclusion with future work.
- **The demo must cover:** the project structure and workflow, how the database talks to the app, and the database design.
- **AI rules:** AI use is allowed, but the student must understand and defend every line and acknowledge significant AI use. Marks are lost in Technical Defense and Q&A if they can't. Prefer clear code over clever code.

## Working agreement (set by the student)
- **Simple, well-commented code.** Readability wins over cleverness every time.
- **Build without check-in questions** (changed 2026-12-14 at the student's request). Keep building feature by feature; explain briefly what was built. Defense practice comes later, as a separate session.
- **Small commits.** Commit after each meaningful step, with a clear message.
- **The UI must be outstanding.** Aim for polished, modern, distinctive design: strong typography, a consistent color system, good spacing, smooth micro-interactions, and a dashboard that looks great in a demo. No generic default look. Keep it in plain CSS and JS, no frameworks.
- **Slides at the end are made with Gamma** (via the Gamma connector, if the session has it) and must match the app's quality. Cover the 5–6 required slides with real app screenshots, and use the app's colors and fonts so the deck matches. The guide asks for a *Microsoft PowerPoint* presentation, so export the deck from Gamma as `.pptx` for submission.

## Design direction (chosen 2026-12-13)
Jacaranda palette on a fintech-dashboard layout (from a reference the student supplied). Mockup: `docs/design/dashboard-mockup.html` (+ `.png`). Build the real CSS from it.
- **Colors:** canvas `#F1EEF6`, tiles `#FFFFFF`, plum `#261A3B` (text, dark data), jacaranda `#6A4BC4` (accent, buttons), lilac `#CFC3EE` (light data), mist `#E8E2F3` (tracks, dividers), muted `#74698A`, rose `#C2335B` (over budget only), leaf `#2F8F5B` (money in only).
- **Type:** Instrument Serif for page titles and the savings number; Hanken Grotesk (300 for big KPI numbers, 400–600 elsewhere) for everything else; tabular numbers for money.
- **Layout:** left sidebar nav (becomes a top bar with a hamburger menu on phones); KPI tile row; cash-flow chart (money in up, money out down, current month emphasized) as the centerpiece; spending-vs-budget bars; transactions table; pill-shaped savings card with a progress ring.

## Status
- 2026-12-06: project context set up.
- 2026-12-13: database schema written (`database/spendwise.sql`).
- 2026-12-13: PDO connection (`includes/db.php`) works in the student's XAMPP on Windows (project cloned to `C:\xampp\htdocs\SpendWise`, schema imported via phpMyAdmin). No pages yet.
- 2026-12-13: added accounts + transfers to the schema; design direction chosen. The student's XAMPP still has the older schema: re-import `database/spendwise.sql` (it drops and recreates the database).
- 2026-12-14: sign-up works end to end (`register.php` + `assets/js/register.js`): server-side validation, password hashing, default categories + Cash account in one DB transaction, session login. `dashboard.php` is a placeholder; `login.php` does not exist yet.
- 2026-12-14: all core features built and tested in a headless browser (not yet in the student's XAMPP): log in/out, accounts + transfers, categories, transactions, budgets, savings goals, and the real dashboard. `database/spendwise.sql` now ends with synthetic demo data (log-in `demo@spendwise.test` / `demo1234`, dates relative to `CURDATE()`). README.md covers setup, structure, database design and an AI acknowledgement draft that the student must check. Still to do: the student tests in XAMPP, Gamma slides (`.pptx`), defense practice, merge the branch into `main` before submission.
- 2026-12-17: phone hamburger menu; cache-busting `asset()` links; no transaction or transfer can be dated after today (JS `max` + PHP check; timezone set to Africa/Nairobi); recurring payments (`recurring.php`, `recurring_transactions` table, `post_due_recurring()` adds due ones when a money page opens). The student's XAMPP needs `database/spendwise.sql` re-imported for the new table.
