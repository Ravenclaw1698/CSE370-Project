USE microfinance_system;

-- Demo password for ALL seeded accounts is: password
-- (bcrypt hash of "password" compatible with PHP password_verify)

-- =========================================================
-- 1. BRANCHES (4 Regional NGO Branches)
-- =========================================================
INSERT INTO BRANCH (BranchID, Branch_Name, District, AvailableFund) VALUES
(1, 'Mirpur Central Branch', 'Dhaka', 600000.00),
(2, 'Agrabad Community Branch', 'Chattogram', 420000.00),
(3, 'Zindabazar Outreach Branch', 'Sylhet', 310000.00),
(4, 'Shaheb Bazar Micro-Hub', 'Rajshahi', 340000.00);

-- =========================================================
-- 2. USERS (4 Admins, 5 Officers, 4 Employers, 13 Beneficiaries)
-- =========================================================
INSERT INTO `USER` (UserID, FirstName, LastName, Email, Password) VALUES
-- Core demo accounts (IDs 1-7 preserved for login quick-fill chips)
(1,  'Tariqul',  'Islam',    'admin@ngo.org',         '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2,  'Nusrat',   'Jahan',    'officer@ngo.org',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(3,  'Rahima',   'Begum',    'rahima@mail.com',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(4,  'Karim',    'Uddin',    'karim@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(5,  'Salma',    'Akter',    'salma@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(6,  'Jamal',    'Hossain',  'jamal@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(7,  'Farhan',   'Ahmed',    'hr@deshtextiles.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),

-- Additional Branch Admins (Branches 2, 3, 4)
(8,  'Mahmudul', 'Hasan',    'admin.ctg@ngo.org',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(9,  'Shabnam',  'Chowdhury','admin.syl@ngo.org',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(10, 'Rezaul',   'Karim',    'admin.raj@ngo.org',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),

-- Additional Field Officers
(11, 'Mehedi',   'Hasan',    'officer2@ngo.org',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(12, 'Farzana',  'Yasmin',   'officer.ctg@ngo.org',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(13, 'Imran',    'Kabir',    'officer.syl@ngo.org',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(14, 'Sadia',    'Afrin',    'officer.raj@ngo.org',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),

-- Additional Employers
(15, 'Tanvir',   'Rahman',   'hr@banglagrid.com',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(16, 'Nabila',   'Haque',    'hr@padmaagro.com',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(17, 'Ashraf',   'Ali',      'hr@bengalcraft.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),

-- Additional Beneficiaries (Branch 1 & Branch 2)
(18, 'Rafiqul',  'Islam',    'rafiqul@mail.com',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(19, 'Amena',    'Khatun',   'amena@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(20, 'Sohel',    'Rana',     'sohel@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(21, 'Taslima',  'Begum',    'taslima@mail.com',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(22, 'Monir',    'Hossain',  'monir@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(23, 'Nasrin',   'Sultana',  'nasrin@mail.com',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(24, 'Belal',    'Mia',      'belal@mail.com',        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(25, 'Rina',     'Das',      'rina@mail.com',         '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(26, 'Kamrul',   'Hasan',    'kamrul@mail.com',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- =========================================================
-- 3. USER PHONES (Includes multi-phone entries)
-- =========================================================
INSERT INTO USER_PHONE (UserID, Phone) VALUES
(1,  '01711000001'), (1,  '01911000001'),
(2,  '01711000002'),
(3,  '01812000003'), (3,  '01712000003'),
(4,  '01812000004'),
(5,  '01913000005'),
(6,  '01913000006'),
(7,  '01614000007'),
(8,  '01711000008'),
(9,  '01711000009'),
(10, '01711000010'),
(11, '01711000011'),
(12, '01711000012'),
(13, '01711000013'),
(14, '01711000014'),
(15, '01614000015'),
(16, '01614000016'),
(17, '01614000017'),
(18, '01812000018'),
(19, '01812000019'),
(20, '01913000020'),
(21, '01913000021'),
(22, '01812000022'),
(23, '01913000023'),
(24, '01812000024'),
(25, '01812000025'),
(26, '01913000026');

-- =========================================================
-- 4. BRANCH ADMINS & FIELD OFFICERS
-- =========================================================
INSERT INTO BRANCH_ADMIN (UserID, BranchID, AdminCode, AppointedDate) VALUES
(1,  1, 'ADM-DHK-001', '2025-01-10'),
(8,  2, 'ADM-CTG-002', '2025-02-15'),
(9,  3, 'ADM-SYL-003', '2025-03-01'),
(10, 4, 'ADM-RAJ-004', '2025-04-05');

INSERT INTO FIELD_OFFICER (UserID, BranchID, OfficerCode, AssignedZone) VALUES
(2,  1, 'OFF-DHK-101', 'Mirpur Section 10-12'),
(11, 1, 'OFF-DHK-102', 'Pallabi & Kalshi'),
(12, 2, 'OFF-CTG-201', 'Agrabad Commercial Zone'),
(13, 3, 'OFF-SYL-301', 'Zindabazar & Amberkhana'),
(14, 4, 'OFF-RAJ-401', 'Shaheb Bazar & Boalia');

-- =========================================================
-- 5. LENDING GROUPS
-- =========================================================
INSERT INTO LENDING_GROUP (GroupID, BranchID, GroupName, FormedDate, Group_Status) VALUES
(1, 1, 'Mirpur Shakti Samity',     '2025-06-01', 'Active'),
(2, 1, 'Pallabi Unnayan Dal',      '2025-08-10', 'Active'),
(3, 2, 'Agrabad Taranga Group',    '2025-09-01', 'Active'),
(4, 3, 'Sylhet Surma Samity',      '2025-10-15', 'Active');

-- =========================================================
-- 6. BENEFICIARIES (11 Verified + 2 Pending KYC in Branch 1)
-- =========================================================
INSERT INTO BENEFICIARY (UserID, BranchID, GroupID, VerifiedBy_OfficerID, NID, DateOfBirth, Household_Income, KYC_Status, KYC_Verified_Date, JoinedDate) VALUES
-- Branch 1, Group 1 (5 Verified peers)
(3,  1, 1, 2,  '19951234567890001', '1995-04-12', 12000.00, 'Verified', '2025-07-01', '2025-06-15'),
(4,  1, 1, 2,  '19921234567890002', '1992-08-22', 15000.00, 'Verified', '2025-07-02', '2025-06-15'),
(5,  1, 1, 2,  '19981234567890003', '1998-11-05', 10500.00, 'Verified', '2025-07-03', '2025-06-20'),
(18, 1, 1, 2,  '19911234567890018', '1991-03-19', 13500.00, 'Verified', '2025-07-10', '2025-06-22'),
(19, 1, 1, 11, '19961234567890019', '1996-09-14', 11000.00, 'Verified', '2025-07-12', '2025-06-25'),

-- Branch 1, Group 2 (3 Verified peers)
(20, 1, 2, 11, '19941234567890020', '1994-01-28', 14000.00, 'Verified', '2025-08-18', '2025-08-12'),
(21, 1, 2, 11, '19971234567890021', '1997-06-07', 11500.00, 'Verified', '2025-08-19', '2025-08-12'),
(22, 1, 2, 2,  '19931234567890022', '1993-12-03', 13000.00, 'Verified', '2025-08-20', '2025-08-14'),

-- Branch 1, Pending KYC (ready for Field Officer demo!)
(6,  1, NULL, NULL, '19991234567890004', '1999-02-18',  9000.00, 'Pending', NULL, NULL),
(23, 1, NULL, NULL, '20001234567890023', '2000-05-11',  8500.00, 'Pending', NULL, NULL),

-- Branch 2, Group 3 (3 Verified peers)
(24, 2, 3, 12, '19901234567890024', '1990-07-25', 16000.00, 'Verified', '2025-09-10', '2025-09-02'),
(25, 2, 3, 12, '19951234567890025', '1995-10-30', 12500.00, 'Verified', '2025-09-11', '2025-09-02'),
(26, 2, 3, 12, '19941234567890026', '1994-04-09', 14200.00, 'Verified', '2025-09-12', '2025-09-03');

-- =========================================================
-- 7. EMPLOYERS (4 Partner Companies)
-- =========================================================
INSERT INTO EMPLOYER (UserID, CompanyName, Trade_License, IndustrySector, Company_Address) VALUES
(7,  'Desh Textiles & Garments Ltd.', 'TL-DHK-2024-8891', 'Garments & Apparel',     'Plot 42, Mirpur Industrial Area, Dhaka'),
(15, 'BanglaGrid Electrical Solutions','TL-DHK-2024-5520', 'Power & Renewable Tech', 'House 19, Tejgaon Link Road, Dhaka'),
(16, 'Padma Agro & Cold Storage',      'TL-CTG-2024-3104', 'Agro & Logistics',       'Sector 4, Agrabad Access Road, Chattogram'),
(17, 'Bengal Craft & Digital Studio',  'TL-DHK-2025-7741', 'Handicrafts & Retail',   'Road 7, Dhanmondi, Dhaka');

-- =========================================================
-- 8. BRANCH EXPENSES (Across All 4 Branches)
-- =========================================================
INSERT INTO BRANCH_EXPENSE (BranchID, RecordedBy_AdminID, Category, Amount, ExpenseDate, Description) VALUES
(1, 1,  'Office Rent',         18000.00, '2026-11-01', 'November branch office rent'),
(1, 1,  'Office Rent',         18000.00, '2026-12-01', 'December branch office rent'),
(1, 1,  'Field Transport',      4500.00, '2026-12-05', 'Officer zone visit allowance'),
(1, 1,  'Utilities',            3200.00, '2026-12-08', 'Electricity and fiber internet'),
(1, 1,  'Training & Supplies',  6500.00, '2026-12-12', 'Tailoring assessment kit & ledgers'),
(2, 8,  'Office Rent',         14000.00, '2026-12-01', 'December Agrabad office rent'),
(2, 8,  'Field Transport',      3800.00, '2026-12-06', 'Chattogram field collections'),
(3, 9,  'Office Rent',         11500.00, '2026-12-01', 'December Zindabazar office rent'),
(4, 10, 'Training & Supplies',  5000.00, '2026-12-04', 'Beneficiary orientation materials');

-- =========================================================
-- 9. SAVINGS ACCOUNTS & INITIAL DEPOSITS
-- =========================================================
INSERT INTO SAVINGS_ACCOUNT (AccountID, BeneficiaryUserID, Current_Balance, LockedAmount, OpenedDate) VALUES
(1,  3,  8000.00, 0.00, '2025-06-15'),
(2,  4,  9500.00, 0.00, '2025-06-15'),
(3,  5,  7500.00, 0.00, '2025-06-20'),
(4,  6,  1200.00, 0.00, '2026-11-10'),
(5,  18, 6000.00, 0.00, '2025-06-22'),
(6,  19, 5500.00, 0.00, '2025-06-25'),
(7,  20, 5000.00, 0.00, '2025-08-12'),
(8,  21, 6000.00, 0.00, '2025-08-12'),
(9,  22, 6500.00, 0.00, '2025-08-14'),
(10, 23, 1500.00, 0.00, '2026-12-01'),
(11, 24, 9000.00, 0.00, '2025-09-02'),
(12, 25, 7000.00, 0.00, '2025-09-02'),
(13, 26, 7000.00, 0.00, '2025-09-03');

INSERT INTO SAVINGS_TRANSACTION (AccountID, TXN_No, TXN_Type, Amount) VALUES
(1,  1, 'Deposit', 5000.00), (1,  2, 'Deposit', 3000.00),
(2,  1, 'Deposit', 6500.00), (2,  2, 'Deposit', 3000.00),
(3,  1, 'Deposit', 4500.00), (3,  2, 'Deposit', 3000.00),
(4,  1, 'Deposit', 1200.00),
(5,  1, 'Deposit', 6000.00),
(6,  1, 'Deposit', 5500.00),
(7,  1, 'Deposit', 5000.00),
(8,  1, 'Deposit', 6000.00),
(9,  1, 'Deposit', 6500.00),
(10, 1, 'Deposit', 1500.00),
(11, 1, 'Deposit', 9000.00),
(12, 1, 'Deposit', 7000.00),
(13, 1, 'Deposit', 7000.00);

-- =========================================================
-- 10. LOANS, CO-GUARANTORS & INSTALLMENTS
--     (Covers Disbursed, Completed, Pending w/ 2 guarantors, Pending w/ 1 guarantor)
-- =========================================================

-- Loan 1: Rahima (#3, Group 1, Branch 1) — Disbursed with Paid + Partial installments
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(1, 3, 1, 20000.00, 10.00, 10, 'Purchase industrial sewing machine', 'Pending', '2026-11-10');

INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(1, 4),
(1, 5);

CALL sp_approve_and_disburse_loan(1, 1);

-- Loan 2: Rafiqul (#18, Group 1, Branch 1) — Disbursed (will get an Overdue fine below)
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(2, 18, 1, 15000.00, 8.00, 8, 'Expand small electrical repair shop', 'Pending', '2026-11-15');

INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(2, 3),
(2, 19);

CALL sp_approve_and_disburse_loan(2, 1);

-- Loan 3: Amena (#19, Group 1, Branch 1) — Pending with 2 Guarantors (ready for Admin 1-click approval!)
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(3, 19, 1, 12000.00, 10.00, 6, 'Buy handloom embroidery frames & yarn', 'Pending', '2026-12-18');

INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(3, 4),
(3, 5);

-- Loan 4: Sohel (#20, Group 2, Branch 1) — Disbursed & Fully Paid -> Auto-Completed & Unlocks Savings!
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(4, 20, 1, 10000.00, 8.00, 4, 'Computer training & home printing setup', 'Pending', '2026-10-01');

INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(4, 21),
(4, 22);

CALL sp_approve_and_disburse_loan(4, 1);
CALL sp_record_installment_payment(4, 1, 11, 2700.00);
CALL sp_record_installment_payment(4, 2, 11, 2700.00);
CALL sp_record_installment_payment(4, 3, 11, 2700.00);
CALL sp_record_installment_payment(4, 4, 11, 2700.00);

-- Loan 5: Taslima (#21, Group 2, Branch 1) — Pending with only 1 Guarantor (demonstrates 2-guarantor requirement!)
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(5, 21, 1, 18000.00, 10.00, 12, 'Home bakery oven & ingredients', 'Pending', '2026-12-22');

INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(5, 22);

-- Loan 6: Belal (#24, Group 3, Branch 2 Agrabad) — Disbursed in Branch 2
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(6, 24, 2, 25000.00, 9.00, 10, 'Solar panel toolkit & transport van repair', 'Pending', '2026-11-20');

INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(6, 25),
(6, 26);

CALL sp_approve_and_disburse_loan(6, 8);

-- Record partial & full payments on Loan 1 (Rahima)
CALL sp_record_installment_payment(1, 1, 2, 2200.00);
CALL sp_record_installment_payment(1, 2, 2, 2200.00);
CALL sp_record_installment_payment(1, 3, 2, 1000.00); -- Partial (1200 remaining — will be cleared by payroll!)

-- Create 1 realistic overdue installment on Loan 2 (Rafiqul) and run sp_apply_late_fines
UPDATE INSTALLMENT
SET DueDate = DATE_SUB(CURDATE(), INTERVAL 10 DAY)
WHERE LoanID = 2 AND InstallmentNo = 1;

CALL sp_apply_late_fines(5.00);

-- =========================================================
-- 11. SKILLS & BENEFICIARY SKILLS (Verified + Pending Queue)
-- =========================================================
INSERT INTO SKILL (SkillID, SkillName, Category) VALUES
(1,  'Industrial Tailoring',    'Garments'),
(2,  'Quality Inspection',      'Garments'),
(3,  'Electrical Wiring',       'Technical'),
(4,  'Computer Basics',         'IT & Office'),
(5,  'Pattern Cutting',         'Garments'),
(6,  'Solar Panel Maintenance', 'Technical'),
(7,  'Data Entry & Excel',      'IT & Office'),
(8,  'Welding & Fabrication',   'Technical'),
(9,  'Commercial Baking',       'Food & Catering'),
(10, 'Handloom Embroidery',     'Handicrafts');

INSERT INTO BENEFICIARY_SKILL (BeneficiaryUserID, SkillID, AssessedBy_OfficerID, Proficiency_Level, VerificationStatus, AssessedDate) VALUES
-- Rahima (#3)
(3,  1,  2,    'Advanced',     'Verified', '2026-08-10'),
(3,  2,  2,    'Intermediate', 'Verified', '2026-08-10'),
(3,  5,  2,    'Intermediate', 'Verified', '2026-08-14'),
-- Karim (#4)
(4,  3,  2,    'Advanced',     'Verified', '2026-09-01'),
(4,  6,  2,    'Intermediate', 'Verified', '2026-09-05'),
-- Salma (#5) — has 1 Pending skill for officer demo
(5,  1,  2,    'Intermediate', 'Verified', '2026-09-15'),
(5,  5,  2,    'Beginner',     'Verified', '2026-09-18'),
(5,  4,  NULL, 'Beginner',     'Pending',  NULL),
-- Rafiqul (#18)
(18, 3,  2,    'Intermediate', 'Verified', '2026-09-20'),
(18, 8,  NULL, 'Intermediate', 'Pending',  NULL),
-- Amena (#19)
(19, 1,  11,   'Intermediate', 'Verified', '2026-10-02'),
(19, 2,  11,   'Beginner',     'Verified', '2026-10-02'),
(19, 10, 11,   'Advanced',     'Verified', '2026-10-05'),
-- Sohel (#20)
(20, 4,  11,   'Advanced',     'Verified', '2026-10-10'),
(20, 7,  11,   'Intermediate', 'Verified', '2026-10-10'),
-- Taslima (#21) — has 1 Pending skill for officer demo
(21, 9,  11,   'Advanced',     'Verified', '2026-10-15'),
(21, 10, NULL, 'Intermediate', 'Pending',  NULL),
-- Monir (#22)
(22, 8,  2,    'Intermediate', 'Verified', '2026-10-20'),
(22, 3,  NULL, 'Beginner',     'Pending',  NULL),
-- Branch 2 (Agrabad) Beneficiaries
(24, 3,  12,   'Advanced',     'Verified', '2026-10-01'),
(24, 6,  12,   'Intermediate', 'Verified', '2026-10-01'),
(25, 4,  12,   'Intermediate', 'Verified', '2026-10-05'),
(25, 7,  12,   'Beginner',     'Verified', '2026-10-05'),
(26, 8,  12,   'Advanced',     'Verified', '2026-10-08');

-- =========================================================
-- 12. JOB POSTINGS & REQUIRED SKILLS (7 Jobs Across 4 Employers)
-- =========================================================
INSERT INTO JOB_POSTING (JobID, EmployerUserID, Title, Salary, Vacancies, HiredCount, Location, Status, PostedDate) VALUES
(1, 7,  'Senior Sewing Machine Operator', 16000.00, 2, 0, 'Mirpur, Dhaka',         'Open', '2026-11-25'),
(2, 7,  'Junior Maintenance Electrician', 18000.00, 1, 0, 'Mirpur, Dhaka',         'Open', '2026-11-26'),
(3, 7,  'Pattern Cutting Assistant',      14500.00, 2, 0, 'Mirpur, Dhaka',         'Open', '2026-12-02'),
(4, 15, 'Solar Field Technician',         21000.00, 2, 0, 'Tejgaon, Dhaka',        'Open', '2026-12-03'),
(5, 15, 'Industrial Welder',              19500.00, 2, 0, 'Tejgaon, Dhaka',        'Open', '2026-12-05'),
(6, 16, 'Data & Inventory Clerk',         15000.00, 2, 0, 'Agrabad, Chattogram',   'Open', '2026-12-06'),
(7, 17, 'Master Embroidery Artisan',      14000.00, 3, 0, 'Dhanmondi, Dhaka',      'Open', '2026-12-08');

INSERT INTO JOB_SKILL (JobID, SkillID, Min_Proficiency) VALUES
(1, 1,  'Intermediate'),
(1, 2,  'Beginner'),
(2, 3,  'Intermediate'),
(3, 5,  'Beginner'),
(4, 3,  'Intermediate'),
(4, 6,  'Beginner'),
(5, 8,  'Intermediate'),
(6, 4,  'Intermediate'),
(6, 7,  'Beginner'),
(7, 10, 'Intermediate');

-- =========================================================
-- 13. JOB APPLICATIONS & HIRING PIPELINE
--     (Populates Applied, Shortlisted, Interviewed, Hired, Rejected)
-- =========================================================
INSERT INTO APPLICATION (BeneficiaryUserID, JobID, AppliedDate, StageStatus, Interview_Time, Interview_Score) VALUES
(3,  1, '2026-11-27', 'Interviewed', '2026-11-29 10:00:00', 92.50),
(19, 1, '2026-12-04', 'Interviewed', '2026-12-20 11:00:00', 86.00),
(4,  2, '2026-11-28', 'Interviewed', '2026-11-30 14:00:00', 90.00),
(5,  3, '2026-12-05', 'Shortlisted', '2026-12-28 10:30:00', NULL),
(24, 4, '2026-12-05', 'Interviewed', '2026-12-08 15:00:00', 94.00),
(22, 5, '2026-12-07', 'Rejected',    '2026-12-10 11:30:00', 54.00),
(20, 6, '2026-12-09', 'Applied',     NULL,                  NULL),
(25, 6, '2026-12-10', 'Shortlisted', '2026-12-29 09:30:00', NULL),
(19, 7, '2026-12-11', 'Applied',     NULL,                  NULL);

-- Hire 3 candidates via UPDATE so trg_auto_close_job_on_hire fires automatically!
--   Job 1: 1/2 filled (remains Open)
--   Job 2: 1/1 filled (AUTO-CLOSES via trigger!)
--   Job 4: 1/2 filled (remains Open)
UPDATE APPLICATION SET StageStatus = 'Hired' WHERE BeneficiaryUserID = 3  AND JobID = 1;
UPDATE APPLICATION SET StageStatus = 'Hired' WHERE BeneficiaryUserID = 4  AND JobID = 2;
UPDATE APPLICATION SET StageStatus = 'Hired' WHERE BeneficiaryUserID = 24 AND JobID = 4;

-- =========================================================
-- 14. SALARY-LINKED PAYROLL DISBURSEMENTS (Stored Procedure)
-- =========================================================
-- Rahima (#3): auto-clears remaining 1200.00 on Loan 1 Installment #3 + adds 1600.00 savings
CALL sp_disburse_payroll(7,  3,  '2026-11', 16000.00, 10.00);

-- Karim (#4): no active loan -> 0 loan deduction + 1800.00 savings credit
CALL sp_disburse_payroll(7,  4,  '2026-11', 18000.00, 10.00);

-- Belal (#24, Branch 2): auto-pays Loan 6 Installment #1 + adds 2100.00 savings
CALL sp_disburse_payroll(15, 24, '2026-11', 21000.00, 10.00);

-- Add 1 partial payment on Rahima's Installment #4 so Admin Reports shows both Partial & Overdue
CALL sp_record_installment_payment(1, 4, 2, 800.00);
