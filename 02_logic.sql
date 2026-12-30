USE microfinance_system;

-- =========================================================
-- VIEWS (Derived Attributes, Skill Matching & Live Reports)
-- =========================================================

-- 1. Savings Overview with Derived Available_Balance
DROP VIEW IF EXISTS v_savings_overview;
CREATE VIEW v_savings_overview AS
SELECT
    sa.AccountID,
    sa.BeneficiaryUserID,
    CONCAT(u.FirstName, ' ', u.LastName) AS BeneficiaryName,
    b.BranchID,
    sa.Current_Balance,
    sa.LockedAmount,
    (sa.Current_Balance - sa.LockedAmount) AS Available_Balance,
    sa.OpenedDate
FROM SAVINGS_ACCOUNT sa
JOIN BENEFICIARY b ON sa.BeneficiaryUserID = b.UserID
JOIN `USER` u ON b.UserID = u.UserID;

-- 2. Skill-Matched Open Jobs for Verified Beneficiaries (Feature 7)
DROP VIEW IF EXISTS v_skill_matched_jobs;
CREATE VIEW v_skill_matched_jobs AS
SELECT
    b.UserID AS BeneficiaryUserID,
    CONCAT(u.FirstName, ' ', u.LastName) AS BeneficiaryName,
    jp.JobID,
    jp.Title,
    e.CompanyName,
    jp.Salary,
    jp.Location,
    (jp.Vacancies - jp.HiredCount) AS OpenSeats
FROM BENEFICIARY b
JOIN `USER` u ON b.UserID = u.UserID
JOIN JOB_POSTING jp ON jp.Status = 'Open' AND jp.HiredCount < jp.Vacancies
JOIN EMPLOYER e ON jp.EmployerUserID = e.UserID
WHERE b.KYC_Status = 'Verified'
  AND NOT EXISTS (
      SELECT 1
      FROM JOB_SKILL js
      WHERE js.JobID = jp.JobID
        AND NOT EXISTS (
            SELECT 1
            FROM BENEFICIARY_SKILL bs
            WHERE bs.BeneficiaryUserID = b.UserID
              AND bs.SkillID = js.SkillID
              AND bs.VerificationStatus = 'Verified'
              AND FIELD(bs.Proficiency_Level, 'Beginner', 'Intermediate', 'Advanced')
                  >= FIELD(js.Min_Proficiency, 'Beginner', 'Intermediate', 'Advanced')
        )
  );

-- 3. Branch Financial & Job Placement Report (Feature 10)
DROP VIEW IF EXISTS v_branch_report;
CREATE VIEW v_branch_report AS
SELECT
    br.BranchID,
    br.Branch_Name,
    br.District,
    br.AvailableFund,
    COALESCE((
        SELECT SUM(be.Amount)
        FROM BRANCH_EXPENSE be
        WHERE be.BranchID = br.BranchID
    ), 0.00) AS TotalExpenses,
    COALESCE((
        SELECT COUNT(*)
        FROM LOAN l
        WHERE l.BranchID = br.BranchID
          AND l.LoanStatus IN ('Disbursed', 'Defaulted')
    ), 0) AS ActiveLoans,
    COALESCE((
        SELECT COUNT(DISTINCT l.LoanID)
        FROM LOAN l
        JOIN INSTALLMENT i ON l.LoanID = i.LoanID
        WHERE l.BranchID = br.BranchID
          AND i.Payment_Status = 'Overdue'
    ), 0) AS OverdueLoans,
    COALESCE((
        SELECT ROUND(
            100.0 * SUM(CASE WHEN i.Payment_Status = 'Overdue' THEN 1 ELSE 0 END)
            / NULLIF(COUNT(*), 0),
            2
        )
        FROM LOAN l
        JOIN INSTALLMENT i ON l.LoanID = i.LoanID
        WHERE l.BranchID = br.BranchID
    ), 0.00) AS OverdueInstallmentRatePct,
    COALESCE((
        SELECT COUNT(DISTINCT a.BeneficiaryUserID)
        FROM APPLICATION a
        JOIN BENEFICIARY b ON a.BeneficiaryUserID = b.UserID
        WHERE b.BranchID = br.BranchID
          AND a.StageStatus = 'Hired'
    ), 0) AS HiredBeneficiaries
FROM BRANCH br;

-- =========================================================
-- TRIGGERS (KYC Gates, Guarantors, Seat Auto-Closing)
-- =========================================================

DELIMITER //

-- Feature 1: Block loan application if Beneficiary NID/KYC is not Verified
DROP TRIGGER IF EXISTS trg_check_kyc_before_loan //
CREATE TRIGGER trg_check_kyc_before_loan
BEFORE INSERT ON LOAN
FOR EACH ROW
BEGIN
    DECLARE v_kyc VARCHAR(20);
    SELECT KYC_Status INTO v_kyc
    FROM BENEFICIARY
    WHERE UserID = NEW.BeneficiaryUserID;

    IF v_kyc IS NULL OR v_kyc <> 'Verified' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Beneficiary NID must be Verified before applying for a loan.';
    END IF;
END //

-- Feature 1 & 7: Block job application if KYC not Verified or job is Closed
DROP TRIGGER IF EXISTS trg_check_kyc_before_application //
CREATE TRIGGER trg_check_kyc_before_application
BEFORE INSERT ON APPLICATION
FOR EACH ROW
BEGIN
    DECLARE v_kyc VARCHAR(20);
    DECLARE v_job_status VARCHAR(20);
    DECLARE v_vacancies INT;
    DECLARE v_hired INT;

    SELECT KYC_Status INTO v_kyc
    FROM BENEFICIARY
    WHERE UserID = NEW.BeneficiaryUserID;

    IF v_kyc IS NULL OR v_kyc <> 'Verified' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Beneficiary NID must be Verified before applying for a job.';
    END IF;

    SELECT Status, Vacancies, HiredCount
    INTO v_job_status, v_vacancies, v_hired
    FROM JOB_POSTING
    WHERE JobID = NEW.JobID;

    IF v_job_status <> 'Open' OR v_hired >= v_vacancies THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'This job posting is closed or all seats are filled.';
    END IF;
END //

-- Feature 2 & 5: Validate co-guarantor (same active group, no overdue payments) & lock savings
DROP TRIGGER IF EXISTS trg_validate_guarantor_and_lock //
CREATE TRIGGER trg_validate_guarantor_and_lock
BEFORE INSERT ON LOAN_GUARANTOR
FOR EACH ROW
BEGIN
    DECLARE v_borrower_id INT;
    DECLARE v_principal DECIMAL(12,2);
    DECLARE v_borrower_group INT;
    DECLARE v_guarantor_group INT;
    DECLARE v_group_status VARCHAR(20);
    DECLARE v_overdue_count INT;
    DECLARE v_lock_amount DECIMAL(12,2);
    DECLARE v_account_id INT;
    DECLARE v_available DECIMAL(12,2);
    DECLARE v_next_txn INT;

    SELECT BeneficiaryUserID, PrincipalAmount
    INTO v_borrower_id, v_principal
    FROM LOAN
    WHERE LoanID = NEW.LoanID;

    IF NEW.Guarantor_BeneficiaryID = v_borrower_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A beneficiary cannot guarantee their own loan.';
    END IF;

    SELECT GroupID INTO v_borrower_group
    FROM BENEFICIARY
    WHERE UserID = v_borrower_id;

    SELECT GroupID INTO v_guarantor_group
    FROM BENEFICIARY
    WHERE UserID = NEW.Guarantor_BeneficiaryID;

    IF v_borrower_group IS NULL OR v_guarantor_group IS NULL OR v_borrower_group <> v_guarantor_group THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Guarantor must belong to the same lending group as the borrower.';
    END IF;

    SELECT Group_Status INTO v_group_status
    FROM LENDING_GROUP
    WHERE GroupID = v_borrower_group;

    IF v_group_status <> 'Active' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Lending group must be Active.';
    END IF;

    SELECT COUNT(*) INTO v_overdue_count
    FROM INSTALLMENT i
    JOIN LOAN l ON i.LoanID = l.LoanID
    WHERE l.BeneficiaryUserID = NEW.Guarantor_BeneficiaryID
      AND i.Payment_Status = 'Overdue';

    IF v_overdue_count > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Guarantor cannot have any overdue loan installments.';
    END IF;

    SET v_lock_amount = ROUND(v_principal * 0.10, 2);

    SELECT AccountID, (Current_Balance - LockedAmount)
    INTO v_account_id, v_available
    FROM SAVINGS_ACCOUNT
    WHERE BeneficiaryUserID = NEW.Guarantor_BeneficiaryID;

    IF v_account_id IS NULL OR v_available < v_lock_amount THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Guarantor does not have enough available savings balance to lock (10% of loan).';
    END IF;

    UPDATE SAVINGS_ACCOUNT
    SET LockedAmount = LockedAmount + v_lock_amount
    WHERE AccountID = v_account_id;

    SELECT COALESCE(MAX(TXN_No), 0) + 1 INTO v_next_txn
    FROM SAVINGS_TRANSACTION
    WHERE AccountID = v_account_id;

    INSERT INTO SAVINGS_TRANSACTION (AccountID, TXN_No, TXN_Type, Amount)
    VALUES (v_account_id, v_next_txn, 'Loan_Lock', v_lock_amount);
END //

-- Feature 7 & 8: Auto-increment HiredCount and close job when Vacancies are filled
DROP TRIGGER IF EXISTS trg_auto_close_job_on_hire //
CREATE TRIGGER trg_auto_close_job_on_hire
AFTER UPDATE ON APPLICATION
FOR EACH ROW
BEGIN
    IF OLD.StageStatus <> 'Hired' AND NEW.StageStatus = 'Hired' THEN
        UPDATE JOB_POSTING
        SET HiredCount = HiredCount + 1,
            Status = CASE WHEN (HiredCount + 1) >= Vacancies THEN 'Closed' ELSE Status END
        WHERE JobID = NEW.JobID;
    END IF;
END //

-- =========================================================
-- STORED PROCEDURES (Transactions & Automated Workflows)
-- =========================================================

-- Feature 2, 3 & 5: Approve & Disburse Loan + Generate Weekly Installments
DROP PROCEDURE IF EXISTS sp_approve_and_disburse_loan //
CREATE PROCEDURE sp_approve_and_disburse_loan(
    IN p_LoanID INT,
    IN p_AdminID INT
)
BEGIN
    DECLARE v_borrower_id INT;
    DECLARE v_branch_id INT;
    DECLARE v_principal DECIMAL(12,2);
    DECLARE v_rate DECIMAL(5,2);
    DECLARE v_tenure INT;
    DECLARE v_status VARCHAR(20);
    DECLARE v_guarantors INT;
    DECLARE v_savings DECIMAL(12,2);
    DECLARE v_branch_fund DECIMAL(14,2);
    DECLARE v_total_interest DECIMAL(12,2);
    DECLARE v_principal_part DECIMAL(12,2);
    DECLARE v_interest_part DECIMAL(12,2);
    DECLARE v_i INT DEFAULT 1;

    DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT BeneficiaryUserID, BranchID, PrincipalAmount, InterestRate, Tenure_Weeks, LoanStatus
    INTO v_borrower_id, v_branch_id, v_principal, v_rate, v_tenure, v_status
    FROM LOAN
    WHERE LoanID = p_LoanID
    FOR UPDATE;

    IF v_status <> 'Pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only Pending loans can be approved and disbursed.';
    END IF;

    SELECT COUNT(*) INTO v_guarantors
    FROM LOAN_GUARANTOR
    WHERE LoanID = p_LoanID;

    IF v_guarantors < 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Loan requires at least 2 active co-guarantors.';
    END IF;

    SELECT Current_Balance INTO v_savings
    FROM SAVINGS_ACCOUNT
    WHERE BeneficiaryUserID = v_borrower_id;

    IF v_savings IS NULL OR v_savings < ROUND(v_principal * 0.10, 2) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Borrower must hold at least 10% of requested loan in savings.';
    END IF;

    SELECT AvailableFund INTO v_branch_fund
    FROM BRANCH
    WHERE BranchID = v_branch_id
    FOR UPDATE;

    IF v_branch_fund < v_principal THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Insufficient branch available fund.';
    END IF;

    UPDATE BRANCH
    SET AvailableFund = AvailableFund - v_principal
    WHERE BranchID = v_branch_id;

    UPDATE LOAN
    SET ApprovedBy_AdminID = p_AdminID,
        LoanStatus = 'Disbursed',
        DisbursedDate = CURDATE()
    WHERE LoanID = p_LoanID;

    SET v_total_interest = ROUND(v_principal * (v_rate / 100.0), 2);
    SET v_principal_part = ROUND(v_principal / v_tenure, 2);
    SET v_interest_part = ROUND(v_total_interest / v_tenure, 2);

    WHILE v_i <= v_tenure DO
        INSERT INTO INSTALLMENT (
            LoanID, InstallmentNo, DueDate, PrincipalDue, InterestDue, AmountPaid, LatePenalty, Payment_Status
        )
        VALUES (
            p_LoanID,
            v_i,
            DATE_ADD(CURDATE(), INTERVAL (v_i * 7) DAY),
            v_principal_part,
            v_interest_part,
            0.00,
            0.00,
            'Pending'
        );
        SET v_i = v_i + 1;
    END WHILE;

    COMMIT;
END //

-- Feature 4: Record Full or Partial Installment Payment & Auto-Complete Loan
DROP PROCEDURE IF EXISTS sp_record_installment_payment //
CREATE PROCEDURE sp_record_installment_payment(
    IN p_LoanID INT,
    IN p_InstallmentNo INT,
    IN p_OfficerID INT,
    IN p_Amount DECIMAL(12,2)
)
BEGIN
    DECLARE v_due_total DECIMAL(12,2);
    DECLARE v_new_paid DECIMAL(12,2);
    DECLARE v_branch_id INT;
    DECLARE v_principal DECIMAL(12,2);
    DECLARE v_remaining_unpaid INT;
    DECLARE v_lock_amount DECIMAL(12,2);

    DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_Amount <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment amount must be positive.';
    END IF;

    START TRANSACTION;

    SELECT (PrincipalDue + InterestDue + LatePenalty), (AmountPaid + p_Amount)
    INTO v_due_total, v_new_paid
    FROM INSTALLMENT
    WHERE LoanID = p_LoanID AND InstallmentNo = p_InstallmentNo
    FOR UPDATE;

    SELECT BranchID, PrincipalAmount
    INTO v_branch_id, v_principal
    FROM LOAN
    WHERE LoanID = p_LoanID;

    UPDATE INSTALLMENT
    SET AmountPaid = v_new_paid,
        CollectedBy_OfficerID = p_OfficerID,
        Payment_Status = CASE WHEN v_new_paid >= v_due_total THEN 'Paid' ELSE 'Partial' END,
        PaidDate = CASE WHEN v_new_paid >= v_due_total THEN CURDATE() ELSE PaidDate END
    WHERE LoanID = p_LoanID AND InstallmentNo = p_InstallmentNo;

    UPDATE BRANCH
    SET AvailableFund = AvailableFund + p_Amount
    WHERE BranchID = v_branch_id;

    SELECT COUNT(*) INTO v_remaining_unpaid
    FROM INSTALLMENT
    WHERE LoanID = p_LoanID AND Payment_Status <> 'Paid';

    IF v_remaining_unpaid = 0 THEN
        UPDATE LOAN
        SET LoanStatus = 'Completed'
        WHERE LoanID = p_LoanID;

        SET v_lock_amount = ROUND(v_principal * 0.10, 2);

        UPDATE SAVINGS_ACCOUNT sa
        JOIN LOAN_GUARANTOR lg ON sa.BeneficiaryUserID = lg.Guarantor_BeneficiaryID
        SET sa.LockedAmount = GREATEST(0.00, sa.LockedAmount - v_lock_amount)
        WHERE lg.LoanID = p_LoanID;
    END IF;

    COMMIT;
END //

-- Feature 4: Apply Late Fines to Missed Due Dates
DROP PROCEDURE IF EXISTS sp_apply_late_fines //
CREATE PROCEDURE sp_apply_late_fines(
    IN p_FineRatePct DECIMAL(5,2)
)
BEGIN
    UPDATE INSTALLMENT
    SET Payment_Status = 'Overdue',
        LatePenalty = ROUND((PrincipalDue + InterestDue - AmountPaid) * (p_FineRatePct / 100.0), 2)
    WHERE Payment_Status IN ('Pending', 'Partial')
      AND DueDate < CURDATE();
END //

-- Feature 9: Salary-Linked Automatic Loan Repayment & Savings Deposit
DROP PROCEDURE IF EXISTS sp_disburse_payroll //
CREATE PROCEDURE sp_disburse_payroll(
    IN p_EmployerID INT,
    IN p_BeneficiaryID INT,
    IN p_PayMonth VARCHAR(7),
    IN p_GrossSalary DECIMAL(12,2),
    IN p_SavingsPct DECIMAL(5,2)
)
BEGIN
    DECLARE v_loan_id INT DEFAULT NULL;
    DECLARE v_inst_no INT DEFAULT NULL;
    DECLARE v_branch_id INT DEFAULT NULL;
    DECLARE v_due_left DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_loan_deduction DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_savings_deduction DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_net_paid DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_account_id INT DEFAULT NULL;
    DECLARE v_next_txn INT DEFAULT 1;

    DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    -- Find earliest unpaid installment of any active Disbursed loan
    SELECT l.LoanID, l.BranchID, i.InstallmentNo,
           GREATEST(0.00, (i.PrincipalDue + i.InterestDue + i.LatePenalty) - i.AmountPaid)
    INTO v_loan_id, v_branch_id, v_inst_no, v_due_left
    FROM LOAN l
    JOIN INSTALLMENT i ON l.LoanID = i.LoanID
    WHERE l.BeneficiaryUserID = p_BeneficiaryID
      AND l.LoanStatus = 'Disbursed'
      AND i.Payment_Status IN ('Overdue', 'Partial', 'Pending')
    ORDER BY i.DueDate ASC
    LIMIT 1;

    IF v_loan_id IS NOT NULL AND v_due_left > 0 THEN
        SET v_loan_deduction = LEAST(v_due_left, ROUND(p_GrossSalary * 0.30, 2));
    END IF;

    SET v_savings_deduction = ROUND(p_GrossSalary * (p_SavingsPct / 100.0), 2);
    SET v_net_paid = p_GrossSalary - v_loan_deduction - v_savings_deduction;

    INSERT INTO PAYROLL_DISBURSEMENT (
        EmployerUserID, BeneficiaryUserID, LoanID, Pay_Month,
        Gross_Salary, Loan_Deduction, Savings_Deduction, Net_Paid, DisbursedDate
    )
    VALUES (
        p_EmployerID, p_BeneficiaryID, v_loan_id, p_PayMonth,
        p_GrossSalary, v_loan_deduction, v_savings_deduction, v_net_paid, CURDATE()
    );

    -- Apply automatic loan installment repayment
    IF v_loan_id IS NOT NULL AND v_loan_deduction > 0 THEN
        UPDATE INSTALLMENT
        SET AmountPaid = AmountPaid + v_loan_deduction,
            Payment_Status = CASE
                WHEN (AmountPaid + v_loan_deduction) >= (PrincipalDue + InterestDue + LatePenalty) THEN 'Paid'
                ELSE 'Partial'
            END,
            PaidDate = CASE
                WHEN (AmountPaid + v_loan_deduction) >= (PrincipalDue + InterestDue + LatePenalty) THEN CURDATE()
                ELSE PaidDate
            END
        WHERE LoanID = v_loan_id AND InstallmentNo = v_inst_no;

        UPDATE BRANCH
        SET AvailableFund = AvailableFund + v_loan_deduction
        WHERE BranchID = v_branch_id;
    END IF;

    -- Credit savings account & log transaction
    IF v_savings_deduction > 0 THEN
        SELECT AccountID INTO v_account_id
        FROM SAVINGS_ACCOUNT
        WHERE BeneficiaryUserID = p_BeneficiaryID;

        IF v_account_id IS NOT NULL THEN
            UPDATE SAVINGS_ACCOUNT
            SET Current_Balance = Current_Balance + v_savings_deduction
            WHERE AccountID = v_account_id;

            SELECT COALESCE(MAX(TXN_No), 0) + 1 INTO v_next_txn
            FROM SAVINGS_TRANSACTION
            WHERE AccountID = v_account_id;

            INSERT INTO SAVINGS_TRANSACTION (AccountID, TXN_No, TXN_Type, Amount)
            VALUES (v_account_id, v_next_txn, 'Salary_Credit', v_savings_deduction);
        END IF;
    END IF;

    COMMIT;
END //

DELIMITER ;
