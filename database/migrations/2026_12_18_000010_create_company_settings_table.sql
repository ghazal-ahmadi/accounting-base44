-- Per-tenant company profile and financial preferences.
CREATE TABLE IF NOT EXISTS company_settings (
    tenant_id BIGINT UNSIGNED NOT NULL,
    legal_name VARCHAR(190) NULL,
    phone VARCHAR(32) NULL,
    address VARCHAR(255) NULL,
    logo_path VARCHAR(255) NULL,
    currency_code VARCHAR(8) NOT NULL DEFAULT 'TOMAN',
    calendar VARCHAR(16) NOT NULL DEFAULT 'PERSIAN',
    timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Tehran',
    tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0,
    invoice_prefix VARCHAR(16) NOT NULL DEFAULT 'SL',
    invoice_footer VARCHAR(255) NULL,
    allow_negative_stock TINYINT(1) NOT NULL DEFAULT 0,
    registration_enabled TINYINT(1) NOT NULL DEFAULT 0,
    setup_completed TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
