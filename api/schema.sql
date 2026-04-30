-- ============================================================
--  WhatsApp CRM — MySQL Schema
--  Run this in Hostinger hPanel → phpMyAdmin on database: u602484543_wcrm
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+05:30';

-- Users (replaces Supabase auth.users)
CREATE TABLE IF NOT EXISTS users (
  id            VARCHAR(64)  PRIMARY KEY,
  email         VARCHAR(255) NOT NULL UNIQUE,
  display_name  VARCHAR(255),
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('super_admin','admin','manager','sales','support') NOT NULL DEFAULT 'support',
  avatar_url    TEXT,
  phone         VARCHAR(30),
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Labels
CREATE TABLE IF NOT EXISTS labels (
  id         VARCHAR(64)  PRIMARY KEY,
  name       VARCHAR(100) NOT NULL UNIQUE,
  color      VARCHAR(20)  NOT NULL DEFAULT '#25D366',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Customers
CREATE TABLE IF NOT EXISTS customers (
  wa_user_id    VARCHAR(64)  PRIMARY KEY,
  phone         VARCHAR(30),
  name          VARCHAR(255),
  profile_pic_url TEXT,
  notes         TEXT,
  label_id      VARCHAR(64),
  assigned_to   VARCHAR(64),
  ai_enabled    TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (label_id)   REFERENCES labels(id)   ON DELETE SET NULL,
  FOREIGN KEY (assigned_to) REFERENCES users(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_customers_phone ON customers(phone);

-- Conversations
CREATE TABLE IF NOT EXISTS conversations (
  id                    VARCHAR(64)  PRIMARY KEY,
  customer_id           VARCHAR(64)  NOT NULL UNIQUE,
  last_message_at       DATETIME,
  last_message_preview  VARCHAR(200),
  unread_count          INT          NOT NULL DEFAULT 0,
  ai_enabled            TINYINT(1)   NOT NULL DEFAULT 1,
  human_handoff         TINYINT(1)   NOT NULL DEFAULT 0,
  created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(wa_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_conv_last_msg ON conversations(last_message_at DESC);

-- Messages
CREATE TABLE IF NOT EXISTS messages (
  id               VARCHAR(64)  PRIMARY KEY,
  conversation_id  VARCHAR(64)  NOT NULL,
  customer_id      VARCHAR(64)  NOT NULL,
  meta_message_id  VARCHAR(100) UNIQUE,
  direction        ENUM('inbound','outbound') NOT NULL,
  type             VARCHAR(30)  NOT NULL DEFAULT 'text',
  body             TEXT,
  payload          JSON,
  status           ENUM('queued','sent','delivered','read','failed') NOT NULL DEFAULT 'queued',
  sent_by          VARCHAR(64),
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  FOREIGN KEY (customer_id)     REFERENCES customers(wa_user_id) ON DELETE CASCADE,
  FOREIGN KEY (sent_by)         REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_msg_conv ON messages(conversation_id, created_at);

-- Templates
CREATE TABLE IF NOT EXISTS templates (
  id          VARCHAR(64)  PRIMARY KEY,
  name        VARCHAR(255) NOT NULL UNIQUE,
  language    VARCHAR(10)  NOT NULL DEFAULT 'en',
  category    VARCHAR(50)  NOT NULL DEFAULT 'MARKETING',
  body        TEXT         NOT NULL,
  variables   JSON,
  status      VARCHAR(20)  NOT NULL DEFAULT 'draft',
  created_by  VARCHAR(64),
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Products
CREATE TABLE IF NOT EXISTS products (
  id          VARCHAR(64)    PRIMARY KEY,
  sku         VARCHAR(100)   NOT NULL UNIQUE,
  name        VARCHAR(255)   NOT NULL,
  description TEXT,
  price       DECIMAL(10,2)  NOT NULL DEFAULT 0,
  currency    VARCHAR(10)    NOT NULL DEFAULT 'INR',
  image_url   TEXT,
  stock       INT            NOT NULL DEFAULT 0,
  active      TINYINT(1)     NOT NULL DEFAULT 1,
  created_at  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Orders
CREATE TABLE IF NOT EXISTS orders (
  id           VARCHAR(64)   PRIMARY KEY,
  order_number VARCHAR(50)   NOT NULL UNIQUE,
  customer_id  VARCHAR(64)   NOT NULL,
  items        JSON          NOT NULL,
  total        DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency     VARCHAR(10)   NOT NULL DEFAULT 'INR',
  status       ENUM('new','confirmed','shipped','delivered','cancelled') NOT NULL DEFAULT 'new',
  notes        TEXT,
  created_by   VARCHAR(64),
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(wa_user_id) ON DELETE CASCADE,
  FOREIGN KEY (created_by)  REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_orders_customer ON orders(customer_id);
CREATE INDEX idx_orders_status   ON orders(status);

-- Bot Flows
CREATE TABLE IF NOT EXISTS bot_flows (
  id            VARCHAR(64)  PRIMARY KEY,
  name          VARCHAR(255) NOT NULL,
  trigger_type  ENUM('keyword','button_click','list_reply','order_id','payment_pending','default') NOT NULL DEFAULT 'keyword',
  trigger_value VARCHAR(255),
  response      JSON         NOT NULL,
  enabled       TINYINT(1)   NOT NULL DEFAULT 1,
  priority      INT          NOT NULL DEFAULT 100,
  created_by    VARCHAR(64),
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Webhook Logs
CREATE TABLE IF NOT EXISTS webhook_logs (
  id              VARCHAR(64) PRIMARY KEY,
  event_type      VARCHAR(100),
  payload         LONGTEXT    NOT NULL,
  signature_valid TINYINT(1),
  processed       TINYINT(1)  NOT NULL DEFAULT 0,
  error           TEXT,
  received_at     DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- WhatsApp Settings (single row)
CREATE TABLE IF NOT EXISTS whatsapp_settings (
  id                       INT PRIMARY KEY DEFAULT 1,
  meta_app_id              VARCHAR(100),
  waba_id                  VARCHAR(100),
  phone_number_id          VARCHAR(100),
  display_phone_number     VARCHAR(30),
  business_name            VARCHAR(255),
  meta_access_token        TEXT COMMENT 'stored plaintext for API calls',
  access_token_hash        VARCHAR(255),
  access_token_set         TINYINT(1) NOT NULL DEFAULT 0,
  app_secret_hash          VARCHAR(255),
  app_secret_set           TINYINT(1) NOT NULL DEFAULT 0,
  webhook_verify_token     VARCHAR(255),
  webhook_verify_token_set TINYINT(1) NOT NULL DEFAULT 0,
  updated_at               DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by               VARCHAR(64),
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO whatsapp_settings (id) VALUES (1);
