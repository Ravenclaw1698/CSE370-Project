# NGO-Microfinance & Skill-Based Employment Portal (CSE370 Project)

## Team Members & Requirement Distribution

| # | Member | Assigned Requirements | Primary Tables |
| :-: | :--- | :--- | :--- |
| 1 | **Shishir** | **1.** User Accounts & ID Verification<br>**6.** Officer-Verified Skills<br>**10.** Branch Financial & Job Placement Reports | `USER`, `USER_PHONE`, `BRANCH`, `BRANCH_ADMIN`, `FIELD_OFFICER`, `BENEFICIARY`, `EMPLOYER`, `BRANCH_EXPENSE`, `SKILL`, `BENEFICIARY_SKILL` |
| 2 | **Lagno** | **2.** Peer Lending Groups & Co-Guarantors<br>**3.** Loan Approval & Installment Schedule<br>**4.** Installment Payments & Late Fines<br>**5.** Mandatory Micro-Savings & Balance Locking | `LENDING_GROUP`, `LOAN`, `LOAN_GUARANTOR`, `INSTALLMENT`, `SAVINGS_ACCOUNT`, `SAVINGS_TRANSACTION` |
| 3 | **Jim** | **7.** Skill-Matched Jobs & Seat Limits<br>**8.** Interview & Hiring Pipeline<br>**9.** Salary-Linked Loan Repayment & Savings | `JOB_POSTING`, `JOB_SKILL`, `APPLICATION`, `PAYROLL_DISBURSEMENT` |

## Git Clone:
1. Drive C: --> xampp --> htdocs --> git clone https://github.com/Ravenclaw1698/CSE370-Project.git


## Database Setup (XAMPP / phpMyAdmin)

1. Start **Apache** and **MySQL** in XAMPP Control Panel.
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Import the SQL files in this **exact order**:
   1. `schema.sql` — creates the `microfinance_system` database and all 20 tables.
   2. `02_logic.sql` — creates views, triggers, and stored procedures.
   3. `03_seed.sql` — inserts sample test data (demo password for all seeded users: `password`).
4. Whenever any `.sql` file is updated on GitHub, run `git pull` and re-import all 3 files in the same order.
