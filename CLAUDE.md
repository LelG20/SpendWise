# SpendWise: Student Budget & Expense Tracker

Final Assessment project for an Internet Programming course. Sector: Finance and Financial Literacy.

## What it is
A web app that helps students and beginner budgeters manage limited or irregular income. Users can:
- record income and expenses
- categorize transactions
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
- **Each technology must be visible.** HTML structures the pages. CSS must be responsive. JavaScript handles interactivity and client-side form validation. PHP holds the server logic. MySQL holds the data. Each one is worth 5 marks.
- **Validation and error handling:** validate on the client in JS and again on the server in PHP. Handle errors so they don't crash the app.
- **Code quality:** organize files sensibly and write meaningful comments. The panel will ask the student to explain the structure.
- **GitHub history is graded as evidence of development.** Make small, frequent commits with clear messages. Don't squash everything into one commit.
- **Deliverables:** source code, the GitHub link, a MySQL `.sql` export (keep `database/spendwise.sql` current), and a 5–6 slide PowerPoint. The slides cover title, problem, objectives, technologies, features with screenshots, and conclusion with future work.
- **The demo must cover:** the project structure and workflow, how the database talks to the app, and the database design.
- **AI rules:** AI use is allowed, but the student must understand and defend every line and acknowledge significant AI use. Marks are lost in Technical Defense and Q&A if they can't. Prefer clear code over clever code.

## Status
Context set up on 2026-12-06. No code yet.
