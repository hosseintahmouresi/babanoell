<?php
declare(strict_types=1);
use Babanoell\Finance\Database\Migration;

/**
 * Public custom-amount payments (the WordPress "پرداخت دلخواه" page).
 *
 * One row per attempt, written before the gateway is contacted so a lost
 * response never loses the payment. `authority` is unique: the gateway returns
 * it once and the callback is verified against the stored value.
 */
return new class implements Migration {
    public function version(): string { return '202612070001'; }
    public function name(): string { return 'custom_payments'; }
    public function up(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS finance_custom_payments(
            id CHAR(26) NOT NULL PRIMARY KEY,
            amount_rial BIGINT NOT NULL,
            amount_toman BIGINT NOT NULL,
            currency CHAR(3) NOT NULL DEFAULT 'IRR',
            payer_name VARCHAR(120) NOT NULL,
            mobile VARCHAR(20) NOT NULL,
            email VARCHAR(190) NULL,
            description VARCHAR(300) NULL,
            gateway VARCHAR(32) NOT NULL DEFAULT 'zarinpal',
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            authority VARCHAR(64) NULL UNIQUE,
            ref_id VARCHAR(64) NULL,
            result_code VARCHAR(32) NULL,
            message VARCHAR(255) NULL,
            client_ip_hash CHAR(64) NOT NULL,
            user_agent VARCHAR(190) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            paid_at DATETIME NULL
        )");
    }
};
