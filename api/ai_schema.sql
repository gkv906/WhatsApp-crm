-- AI Settings Table (Single row, ID=1)
CREATE TABLE IF NOT EXISTS ai_settings (
  id INT PRIMARY KEY DEFAULT 1,
  provider ENUM('gemini', 'openai', 'custom') DEFAULT 'gemini',
  gemini_api_key TEXT,
  gemini_model VARCHAR(100) DEFAULT 'gemini-2.5-flash',
  gemini_temp DECIMAL(3,2) DEFAULT 0.70,
  gemini_tokens INT DEFAULT 1024,
  
  openai_api_key TEXT,
  openai_model VARCHAR(100) DEFAULT 'gpt-4o',
  openai_temp DECIMAL(3,2) DEFAULT 0.70,
  openai_tokens INT DEFAULT 1024,
  
  google_vision_api_key TEXT,
  google_project_id VARCHAR(255),
  vision_search_location VARCHAR(100),
  product_set_id VARCHAR(100),
  image_matching TINYINT(1) DEFAULT 0,
  min_match_accuracy INT DEFAULT 85,
  
  enable_image_search TINYINT(1) DEFAULT 0,
  image_search_engine ENUM('google', 'gemini') DEFAULT 'gemini',
  manual_product_mapping TINYINT(1) DEFAULT 1,
  auto_reply_price TINYINT(1) DEFAULT 1,
  human_review_before_reply TINYINT(1) DEFAULT 0,
  
  high_confidence_threshold DECIMAL(3,2) DEFAULT 0.85,
  low_confidence_threshold DECIMAL(3,2) DEFAULT 0.70,
  auto_send TINYINT(1) DEFAULT 1,
  medium_confidence_confirmation TINYINT(1) DEFAULT 1,
  low_confidence_handover TINYINT(1) DEFAULT 1,
  
  auto_detect_language TINYINT(1) DEFAULT 1,
  default_language VARCHAR(50) DEFAULT 'en',
  reply_tone VARCHAR(100) DEFAULT 'Professional',
  short_reply_mode TINYINT(1) DEFAULT 0,
  sales_friendly_mode TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO ai_settings (id) VALUES (1);

-- Knowledge Base Tables
CREATE TABLE IF NOT EXISTS company_info (
  id INT PRIMARY KEY DEFAULT 1,
  company_name VARCHAR(255),
  brand_name VARCHAR(255),
  about_company TEXT,
  address TEXT,
  contact_number VARCHAR(50),
  whatsapp_number VARCHAR(50),
  email VARCHAR(255),
  website VARCHAR(255),
  instagram VARCHAR(255),
  facebook VARCHAR(255),
  business_hours TEXT,
  support_timing TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO company_info (id) VALUES (1);

CREATE TABLE IF NOT EXISTS faqs (
  id VARCHAR(64) PRIMARY KEY,
  question TEXT NOT NULL,
  answer TEXT NOT NULL,
  category VARCHAR(100),
  status TINYINT(1) DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shipping_charges (
  id INT PRIMARY KEY DEFAULT 1,
  prepaid_charge DECIMAL(10,2) DEFAULT 0.00,
  cod_charge DECIMAL(10,2) DEFAULT 0.00,
  state_wise_charge TEXT,
  min_order_charge DECIMAL(10,2) DEFAULT 0.00,
  free_shipping_rule TEXT,
  delivery_time VARCHAR(255),
  courier_partner VARCHAR(255)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO shipping_charges (id) VALUES (1);

CREATE TABLE IF NOT EXISTS return_policies (
  id INT PRIMARY KEY DEFAULT 1,
  return_allowed TINYINT(1) DEFAULT 1,
  return_days INT DEFAULT 7,
  return_conditions TEXT,
  damage_product_rule TEXT,
  video_opening_required TINYINT(1) DEFAULT 1,
  return_pickup_available TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO return_policies (id) VALUES (1);

CREATE TABLE IF NOT EXISTS refund_policies (
  id INT PRIMARY KEY DEFAULT 1,
  refund_available TINYINT(1) DEFAULT 1,
  refund_time VARCHAR(255),
  refund_method VARCHAR(255),
  refund_conditions TEXT,
  cancellation_refund_rule TEXT,
  failed_payment_refund_rule TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO refund_policies (id) VALUES (1);

CREATE TABLE IF NOT EXISTS product_info (
  id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  sku VARCHAR(100) UNIQUE NOT NULL,
  category VARCHAR(255),
  fabric VARCHAR(255),
  work VARCHAR(255),
  size VARCHAR(255),
  color VARCHAR(255),
  price DECIMAL(10,2) NOT NULL,
  stock INT DEFAULT 0,
  main_image TEXT,
  gallery_images TEXT,
  video TEXT,
  catalogue_pdf TEXT,
  description TEXT,
  google_drive_link TEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wholesaler_guides (
  id INT PRIMARY KEY DEFAULT 1,
  min_order_qty INT DEFAULT 1,
  wholesale_price_rule TEXT,
  payment_rule TEXT,
  dispatch_rule TEXT,
  packing_rule TEXT,
  gst_requirement TEXT,
  bulk_support TEXT,
  contact_person VARCHAR(255)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO wholesaler_guides (id) VALUES (1);

CREATE TABLE IF NOT EXISTS retailer_guides (
  id INT PRIMARY KEY DEFAULT 1,
  how_to_order TEXT,
  product_selection TEXT,
  payment_process TEXT,
  delivery_process TEXT,
  tracking_process TEXT,
  support_contact VARCHAR(255),
  return_conditions TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO retailer_guides (id) VALUES (1);

CREATE TABLE IF NOT EXISTS reseller_guides (
  id INT PRIMARY KEY DEFAULT 1,
  booking_format TEXT,
  customer_name TEXT,
  customer_mobile TEXT,
  address TEXT,
  product_sku TEXT,
  quantity TEXT,
  payment_screenshot TEXT,
  reseller_margin_rule TEXT,
  direct_customer_rule TEXT,
  cod_prepaid_rule TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO reseller_guides (id) VALUES (1);

CREATE TABLE IF NOT EXISTS payment_settings (
  id INT PRIMARY KEY DEFAULT 1,
  cod_available TINYINT(1) DEFAULT 1,
  prepaid_available TINYINT(1) DEFAULT 1,
  payment_methods TEXT,
  cod_extra_charge DECIMAL(10,2) DEFAULT 0.00,
  cod_rules TEXT,
  prepaid_discount TEXT,
  payment_details TEXT,
  payment_qr TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO payment_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS gst_settings (
  id INT PRIMARY KEY DEFAULT 1,
  gst_registered TINYINT(1) DEFAULT 0,
  gstin VARCHAR(20),
  gst_rate DECIMAL(5,2) DEFAULT 0.00,
  gst_invoice_available TINYINT(1) DEFAULT 0,
  gst_notes TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO gst_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS ai_logs (
  id VARCHAR(64) PRIMARY KEY,
  customer_id VARCHAR(64),
  customer_message TEXT,
  ai_reply TEXT,
  provider VARCHAR(50),
  model VARCHAR(100),
  confidence_score DECIMAL(3,2),
  tokens_used INT DEFAULT 0,
  response_time_ms INT DEFAULT 0,
  handover_status ENUM('none', 'requested', 'completed') DEFAULT 'none',
  error_message TEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
