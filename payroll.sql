-- payroll.sql — run this once in your MySQL DB
CREATE TABLE IF NOT EXISTS payroll (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_name VARCHAR(120) NOT NULL,
  role VARCHAR(120) DEFAULT NULL,
  month_year DATE NOT NULL,            -- store as any day within the month (we'll show as MMM YYYY)
  basic_pay DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  allowances DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  deductions DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  net_pay DECIMAL(10,2) NOT NULL DEFAULT 0.00,  -- computed when inserting/updating
  status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
  paid_on DATETIME NULL DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Optional helper index
CREATE INDEX IF NOT EXISTS idx_payroll_month ON payroll (month_year);
