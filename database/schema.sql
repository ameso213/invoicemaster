CREATE DATABASE IF NOT EXISTS codecash CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE codecash;

CREATE TABLE companies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  address VARCHAR(255),
  phone VARCHAR(30),
  email VARCHAR(150),
  logo_path VARCHAR(255),
  currency VARCHAR(10) DEFAULT 'UGX',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','admin','staff') DEFAULT 'staff',
  reset_token VARCHAR(64) NULL,
  reset_token_expires DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
);


CREATE TABLE invitations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  email VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'member',
  token VARCHAR(64) NOT NULL,
  invited_by INT NOT NULL,
  created_at DATETIME NOT NULL,
  accepted_at DATETIME NULL
);


CREATE TABLE receipts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  number VARCHAR(40) NOT NULL,
  client_name VARCHAR(150) NOT NULL,
  client_contact VARCHAR(100),
  description VARCHAR(255),
  amount DECIMAL(14,2) NOT NULL,
  payment_method ENUM('cash','mtn_momo','airtel_money','bank') DEFAULT 'cash',
  issued_date DATE NOT NULL,
  created_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
);

CREATE TABLE invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  number VARCHAR(40) NOT NULL,
  client_name VARCHAR(150) NOT NULL,
  client_contact VARCHAR(100),
  status ENUM('draft','proforma','sent','paid','overdue') DEFAULT 'draft',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  grand_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  due_date DATE,
  issued_date DATE NOT NULL,
  created_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
);

CREATE TABLE invoice_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT NOT NULL,
  description VARCHAR(255) NOT NULL,
  quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
);

CREATE TABLE cashbooks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  number VARCHAR(40) NOT NULL,
  entry_date DATE NOT NULL,
  description VARCHAR(255) NOT NULL,
  type ENUM('in','out') NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  balance_after DECIMAL(14,2) NOT NULL,
  created_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
);