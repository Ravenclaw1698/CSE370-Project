USE microfinance_system;

-- Demo password for ALL seeded accounts is: password
-- (bcrypt hash of "password" compatible with PHP password_verify)

-- 1. Branches
INSERT INTO BRANCH (BranchID, Branch_Name, District, AvailableFund) VALUES
(1, 'Mirpur Central Branch', 'Dhaka', 500000.00),
(2, 'Agrabad Community Branch', 'Chattogram', 350000.00);

-- 2. Users (1 Admin, 1 Field Officer, 4 Beneficiaries, 1 Employer)
INSERT INTO `USER` (UserID, FirstName, LastName, Email, Password) VALUES
(1, 'Tariqul', 'Islam', 'admin@ngo.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2, 'Nusrat', 'Jahan', 'officer@ngo.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(3, 'Rahima', 'Begum', 'rahima@mail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(4, 'Karim', 'Uddin', 'karim@mail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(5, 'Salma', 'Akter', 'salma@mail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(6, 'Jamal', 'Hossain', 'jamal@mail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(7, 'Farhan', 'Ahmed', 'hr@deshtextiles.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- 3. User Phones
INSERT INTO USER_PHONE (UserID, Phone) VALUES
(1, '01711000001'),
(2, '01711000002'),
(3, '01812000003'),
(4, '01812000004'),
(5, '01913000005'),
(6, '01913000006'),
(7, '01614000007');

-- 4. Branch Admin & Field Officer
INSERT INTO BRANCH_ADMIN (UserID, BranchID, AdminCode, AppointedDate) VALUES
(1, 1, 'ADM-DHK-001', '2025-01-10');

INSERT INTO FIELD_OFFICER (UserID, BranchID, OfficerCode, AssignedZone) VALUES
(2, 1, 'OFF-DHK-101', 'Mirpur Section 10-12');

-- 5. Lending Group
INSERT INTO LENDING_GROUP (GroupID, BranchID, GroupName, FormedDate, Group_Status) VALUES
(1, 1, 'Mirpur Shakti Samity', '2025-06-01', 'Active');

-- 6. Beneficiaries (3 Verified in Group 1, 1 Pending KYC)
INSERT INTO BENEFICIARY (UserID, BranchID, GroupID, VerifiedBy_OfficerID, NID, DateOfBirth, Household_Income, KYC_Status, KYC_Verified_Date, JoinedDate) VALUES
(3, 1, 1, 2, '19951234567890001', '1995-04-12', 12000.00, 'Verified', '2025-07-01', '2025-06-15'),
(4, 1, 1, 2, '19921234567890002', '1992-08-22', 15000.00, 'Verified', '2025-07-02', '2025-06-15'),
(5, 1, 1, 2, '19981234567890003', '1998-11-05', 10500.00, 'Verified', '2025-07-03', '2025-06-20'),
(6, 1, NULL, NULL, '19991234567890004', '1999-02-18', 9000.00, 'Pending', NULL, NULL);

-- 7. Employer
INSERT INTO EMPLOYER (UserID, CompanyName, Trade_License, IndustrySector, Company_Address) VALUES
(7, 'Desh Textiles & Garments Ltd.', 'TL-DHK-2024-8891', 'Garments & Apparel', 'Plot 42, Mirpur Industrial Area, Dhaka');

-- 8. Branch Expense
INSERT INTO BRANCH_EXPENSE (BranchID, RecordedBy_AdminID, Category, Amount, ExpenseDate, Description) VALUES
(1, 1, 'Office Rent', 18000.00, '2026-12-01', 'December branch office rent'),
(1, 1, 'Field Transport', 4500.00, '2026-12-05', 'Officer zone visit allowance');

-- 9. Savings Accounts & Initial Deposits
INSERT INTO SAVINGS_ACCOUNT (AccountID, BeneficiaryUserID, Current_Balance, LockedAmount, OpenedDate) VALUES
(1, 3, 5000.00, 0.00, '2025-06-15'),
(2, 4, 6500.00, 0.00, '2025-06-15'),
(3, 5, 4500.00, 0.00, '2025-06-20'),
(4, 6, 1000.00, 0.00, '2026-11-10');

INSERT INTO SAVINGS_TRANSACTION (AccountID, TXN_No, TXN_Type, Amount) VALUES
(1, 1, 'Deposit', 5000.00),
(2, 1, 'Deposit', 6500.00),
(3, 1, 'Deposit', 4500.00),
(4, 1, 'Deposit', 1000.00);

-- 10. Sample Loan for Rahima (User 3), guaranteed by Karim (User 4) & Salma (User 5)
INSERT INTO LOAN (LoanID, BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, Purpose, LoanStatus, AppliedDate) VALUES
(1, 3, 1, 20000.00, 10.00, 10, 'Purchase industrial sewing machine', 'Pending', '2026-12-10');

-- Triggers automatically validate group & lock 10% (2000.00) in each guarantor's savings
INSERT INTO LOAN_GUARANTOR (LoanID, Guarantor_BeneficiaryID) VALUES
(1, 4),
(1, 5);

-- Approve & disburse Loan 1 using stored procedure (deducts branch fund & creates 10 weekly installments)
CALL sp_approve_and_disburse_loan(1, 1);

-- 11. Skills & Verified Beneficiary Skills
INSERT INTO SKILL (SkillID, SkillName, Category) VALUES
(1, 'Industrial Tailoring', 'Garments'),
(2, 'Quality Inspection', 'Garments'),
(3, 'Electrical Wiring', 'Technical'),
(4, 'Computer Basics', 'IT & Office');

INSERT INTO BENEFICIARY_SKILL (BeneficiaryUserID, SkillID, AssessedBy_OfficerID, Proficiency_Level, VerificationStatus, AssessedDate) VALUES
(3, 1, 2, 'Advanced', 'Verified', '2026-08-10'),
(3, 2, 2, 'Intermediate', 'Verified', '2026-08-10'),
(4, 3, 2, 'Intermediate', 'Verified', '2026-09-01'),
(5, 1, 2, 'Intermediate', 'Verified', '2026-09-15'),
(5, 4, NULL, 'Beginner', 'Pending', NULL);

-- 12. Job Postings & Required Skills
INSERT INTO JOB_POSTING (JobID, EmployerUserID, Title, Salary, Vacancies, HiredCount, Location, Status, PostedDate) VALUES
(1, 7, 'Senior Sewing Machine Operator', 16000.00, 2, 0, 'Mirpur, Dhaka', 'Open', '2026-12-01'),
(2, 7, 'Junior Maintenance Electrician', 18000.00, 1, 0, 'Mirpur, Dhaka', 'Open', '2026-12-03');

INSERT INTO JOB_SKILL (JobID, SkillID, Min_Proficiency) VALUES
(1, 1, 'Intermediate'),
(1, 2, 'Beginner'),
(2, 3, 'Intermediate');

-- 13. Sample Job Application (Rahima applies for Job 1)
INSERT INTO APPLICATION (BeneficiaryUserID, JobID, AppliedDate, StageStatus, Interview_Time, Interview_Score) VALUES
(3, 1, '2026-12-05', 'Shortlisted', '2026-12-20 10:30:00', NULL);
