# AI and Third-Party Usage Report (DRAFT – complete and sign before submission)

## 1. Acknowledgement statement
"We acknowledge using **[list every tool the group used, e.g. ChatGPT, Gemini, Claude]** for **[purposes]**, as listed in this report. We reviewed, tested and modified all AI output and take full responsibility for this work."

| Member | Matric no. | Signature | Date |
|---|---|---|---|
| Mcmannement Essau Backhem Anak Putra Ganti | 102677 | | |
| Nur Nasira Binti Naser | 105685 | | |
| Mirza Syahmina Binti Mustafar | 102686 | | |
| Mohammad Armin Bin Eramlee | 105054 | | |
| Ell Ezzra binti Tazrin | 103954 | | |
| Muhammad Asyraf bin Ismawi | 102726 | | |
| Mohamad Irman bin Bally | 105019 | | |

## 2. AI usage log
| Tool | Member | Date | Purpose | Files affected | Main prompts |
|---|---|---|---|---|---|
| Claude (Anthropic) | Mirza Syahmina | 22 Dec 2026 | Review the group's code against the brief and Rubric A, fix the gaps listed in `docs/CHANGES.md`, write tests and docs | `common.php`, `db.php`, `login.php`, `register.php`, `profile.php`, `checkout.php`, `orders.php`, `admin.php`, `app.js`, `style.css`, `krafborneo.sql`, `api/stats.php`, `api/admin.php`; new: `rules.php`, `mailer.php`, `admin_lib.php`, `admin-manage.php`, `product.php`, `validate.js`, `.htaccess`, `tests/run_tests.php`, `docs/*` | "this is our latest code, so fix and add anything that is not yet meet the requirement but do not fully change the original work" |
| *(add every other AI use by any member)* | | | | | |

## 3. Verification
- Ran `tests/run_tests.php`: 16 end-to-end tests, all passing (`docs/test-results.md`).
- *(Add: who reviewed which file, what you changed, and manual testing on the live site and on phones.)*

## 4. Third-party list
| Item | Version / source | Licence | Used for |
|---|---|---|---|
| Chart.js | 4.4.7, `assets/chart.umd.min.js` | MIT | Dashboard charts |
| Google Fonts (Playfair Display, Work Sans) | fonts.googleapis.com | SIL Open Font License | Shop typography |
| Mermaid | 11.4.1 (used offline only to draw `docs/erd.png` and `docs/architecture.png`) | MIT | Diagrams |
| Product photos | `images/*.jpg` | *(group to state source/licence)* | Product images |
| DuitNow QR image | `assets/duitnow-qr.png` | *(group to state source)* | Mock payment |
