<?php
/**
 * Payment Methods — shared data layer
 *
 * A single, extensible list of payment channels (M-PESA paybill/till, bank
 * transfer, cash, cheque, card, bursary). Used by Settings, Finance (fees) and
 * the future Payroll module.
 *
 * API credentials are stored here for later use; this file does not call any
 * external payment API.
 */

if (!function_exists('payment_method_types')) {
    function payment_method_types(): array
    {
        return [
            'mpesa_paybill' => 'M-PESA Paybill',
            'mpesa_till'    => 'M-PESA Till (Buy Goods)',
            'bank_transfer' => 'Bank Transfer',
            'cash'          => 'Cash',
            'cheque'        => 'Cheque',
            'card'          => 'Card / POS',
            'bursary'       => 'Bursary / Scholarship',
        ];
    }
}

if (!function_exists('payment_method_scopes')) {
    function payment_method_scopes(): array
    {
        return [
            'fees'    => 'Fees only',
            'payroll' => 'Payroll only',
            'both'    => 'Fees & Payroll',
        ];
    }
}

if (!function_exists('payment_method_label')) {
    function payment_method_label(string $type): string
    {
        $types = payment_method_types();
        return $types[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }
}

if (!function_exists('payment_methods_ensure_table')) {
    /**
     * Create the payment_methods table once and seed it from the existing
     * single M-PESA / bank settings so nothing configured so far is lost.
     */
    function payment_methods_ensure_table(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $columns = "
            name VARCHAR(120) NOT NULL,
            type VARCHAR(30) NOT NULL,
            scope VARCHAR(20) NOT NULL DEFAULT 'both',
            account_name VARCHAR(160) DEFAULT NULL,
            account_number VARCHAR(160) DEFAULT NULL,
            bank_name VARCHAR(160) DEFAULT NULL,
            branch VARCHAR(160) DEFAULT NULL,
            swift_code VARCHAR(60) DEFAULT NULL,
            paybill_number VARCHAR(60) DEFAULT NULL,
            till_number VARCHAR(60) DEFAULT NULL,
            instructions TEXT DEFAULT NULL,
            api_provider VARCHAR(60) DEFAULT NULL,
            api_environment VARCHAR(20) DEFAULT NULL,
            api_consumer_key VARCHAR(255) DEFAULT NULL,
            api_consumer_secret VARCHAR(255) DEFAULT NULL,
            api_shortcode VARCHAR(60) DEFAULT NULL,
            api_passkey VARCHAR(255) DEFAULT NULL,
            api_base_url VARCHAR(255) DEFAULT NULL,
            api_callback_url VARCHAR(255) DEFAULT NULL,
            api_extra TEXT DEFAULT NULL,
            is_default SMALLINT NOT NULL DEFAULT 0,
            is_active SMALLINT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL";

        // The app targets PostgreSQL (see config/database.php); fall back to
        // MySQL DDL only when explicitly configured for MySQL.
        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $db->exec("CREATE TABLE IF NOT EXISTS payment_methods (
                id INT AUTO_INCREMENT PRIMARY KEY,$columns
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS payment_methods (
                id SERIAL PRIMARY KEY,$columns
            )");
        }

        payment_methods_seed_from_settings($db);
    }
}

if (!function_exists('payment_methods_seed_from_settings')) {
    function payment_methods_seed_from_settings(PDO $db): void
    {
        try {
            $count = (int)$db->query("SELECT COUNT(*) FROM payment_methods")->fetchColumn();
            if ($count > 0) {
                return;
            }

            $row = $db->query("SELECT * FROM school_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return;
            }

            $insert = $db->prepare("INSERT INTO payment_methods
                (name, type, scope, account_name, account_number, bank_name, branch, swift_code,
                 paybill_number, till_number, instructions, is_default, is_active, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");

            $order = 0;

            if (!empty($row['payment_paybill']) || !empty($row['payment_till_number'])) {
                $insert->execute([
                    'M-PESA',
                    !empty($row['payment_paybill']) ? 'mpesa_paybill' : 'mpesa_till',
                    'fees',
                    null,
                    $row['payment_account_number'] ?: null,
                    null,
                    null,
                    null,
                    $row['payment_paybill'] ?: null,
                    $row['payment_till_number'] ?: null,
                    $row['payment_instructions'] ?: null,
                    1,
                    $order++,
                ]);
            }

            if (!empty($row['bank_name']) || !empty($row['bank_account_number'])) {
                $insert->execute([
                    $row['bank_name'] ?: 'Bank Transfer',
                    'bank_transfer',
                    'fees',
                    $row['bank_account_name'] ?: null,
                    $row['bank_account_number'] ?: null,
                    $row['bank_name'] ?: null,
                    $row['bank_branch'] ?: null,
                    $row['bank_swift_code'] ?: null,
                    null,
                    null,
                    $row['bank_instructions'] ?: null,
                    0,
                    $order++,
                ]);
            }
        } catch (Throwable $e) {
            // Seeding is best-effort; never block the page.
        }
    }
}

if (!function_exists('payment_methods_all')) {
    /**
     * @param string|null $scope  'fees', 'payroll' or 'both' to filter; null = all
     */
    function payment_methods_all(PDO $db, ?string $scope = null, bool $activeOnly = false): array
    {
        $sql    = "SELECT * FROM payment_methods";
        $where  = [];
        $params = [];

        if ($scope !== null) {
            $where[]  = "(scope = ? OR scope = 'both')";
            $params[] = $scope;
        }
        if ($activeOnly) {
            $where[] = "is_active = 1";
        }
        if ($where) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        $sql .= " ORDER BY is_default DESC, sort_order ASC, id ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('payment_methods_find')) {
    function payment_methods_find(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare("SELECT * FROM payment_methods WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('payment_methods_default')) {
    function payment_methods_default(PDO $db, string $scope): ?array
    {
        $stmt = $db->prepare("SELECT * FROM payment_methods
            WHERE (scope = ? OR scope = 'both') AND is_active = 1
            ORDER BY is_default DESC, sort_order ASC, id ASC LIMIT 1");
        $stmt->execute([$scope]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('payment_methods_save')) {
    /**
     * Insert (id absent/0) or update a payment method. Returns the row id.
     * Throws Exception on invalid input.
     */
    function payment_methods_save(PDO $db, array $d): int
    {
        $types = payment_method_types();

        $id    = (int)($d['id'] ?? 0);
        $name  = trim((string)($d['name'] ?? ''));
        $type  = (string)($d['type'] ?? '');
        $scope = (string)($d['scope'] ?? 'both');

        if ($name === '') {
            throw new Exception('Give the payment method a name.');
        }
        if (!isset($types[$type])) {
            throw new Exception('Choose a valid payment method type.');
        }
        if (!isset(payment_method_scopes()[$scope])) {
            $scope = 'both';
        }

        $str = static function ($v, ?int $max = null): ?string {
            $v = trim((string)($v ?? ''));
            if ($v === '') {
                return null;
            }
            return $max !== null ? mb_substr($v, 0, $max) : $v;
        };

        $data = [
            'name'              => mb_substr($name, 0, 120),
            'type'              => $type,
            'scope'             => $scope,
            'account_name'      => $str($d['account_name'] ?? null, 160),
            'account_number'    => $str($d['account_number'] ?? null, 160),
            'bank_name'         => $str($d['bank_name'] ?? null, 160),
            'branch'            => $str($d['branch'] ?? null, 160),
            'swift_code'        => $str($d['swift_code'] ?? null, 60),
            'paybill_number'    => $str($d['paybill_number'] ?? null, 60),
            'till_number'       => $str($d['till_number'] ?? null, 60),
            'instructions'      => $str($d['instructions'] ?? null),
            'api_provider'      => $str($d['api_provider'] ?? null, 60),
            'api_environment'   => $str($d['api_environment'] ?? null, 20),
            'api_consumer_key'  => $str($d['api_consumer_key'] ?? null, 255),
            'api_consumer_secret' => $str($d['api_consumer_secret'] ?? null, 255),
            'api_shortcode'     => $str($d['api_shortcode'] ?? null, 60),
            'api_passkey'       => $str($d['api_passkey'] ?? null, 255),
            'api_base_url'      => $str($d['api_base_url'] ?? null, 255),
            'api_callback_url'  => $str($d['api_callback_url'] ?? null, 255),
            'api_extra'         => $str($d['api_extra'] ?? null),
            'is_active'         => !empty($d['is_active']) ? 1 : 0,
        ];

        if ($id > 0) {
            $set = [];
            foreach (array_keys($data) as $col) {
                $set[] = "$col = ?";
            }
            $sql = "UPDATE payment_methods SET " . implode(', ', $set) . ", updated_at = NOW() WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute(array_merge(array_values($data), [$id]));
        } else {
            $cols = array_keys($data);
            $sql = "INSERT INTO payment_methods (" . implode(', ', $cols) . ") VALUES ("
                 . implode(', ', array_fill(0, count($cols), '?')) . ")";
            $stmt = $db->prepare($sql);
            $stmt->execute(array_values($data));
            $id = (int)$db->lastInsertId();
        }

        if (!empty($d['is_default'])) {
            payment_methods_set_default($db, $id);
        }

        if ($data['type'] === 'bank_transfer') {
            payment_methods_sync_default_bank($db);
        }

        return $id;
    }
}

if (!function_exists('payment_methods_set_default')) {
    function payment_methods_set_default(PDO $db, int $id): void
    {
        $m = payment_methods_find($db, $id);
        if (!$m) {
            return;
        }

        if (($m['scope'] ?? 'both') === 'both') {
            $db->exec("UPDATE payment_methods SET is_default = 0");
        } else {
            $stmt = $db->prepare("UPDATE payment_methods SET is_default = 0 WHERE scope = ? OR scope = 'both'");
            $stmt->execute([$m['scope']]);
        }

        $stmt = $db->prepare("UPDATE payment_methods SET is_default = 1 WHERE id = ?");
        $stmt->execute([$id]);

        if (($m['type'] ?? '') === 'bank_transfer') {
            payment_methods_sync_default_bank($db);
        }
    }
}

if (!function_exists('payment_methods_delete')) {
    function payment_methods_delete(PDO $db, int $id): void
    {
        $stmt = $db->prepare("DELETE FROM payment_methods WHERE id = ?");
        $stmt->execute([$id]);
        payment_methods_sync_default_bank($db);
    }
}

if (!function_exists('payment_methods_toggle_active')) {
    function payment_methods_toggle_active(PDO $db, int $id): void
    {
        $stmt = $db->prepare("UPDATE payment_methods SET is_active = 1 - is_active, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);
    }
}

if (!function_exists('payment_methods_detail_line')) {
    /** One-line summary of a method's key details for lists. */
    function payment_methods_detail_line(array $m): string
    {
        $parts = [];
        if (!empty($m['paybill_number'])) {
            $parts[] = 'Paybill ' . $m['paybill_number'];
        }
        if (!empty($m['till_number'])) {
            $parts[] = 'Till ' . $m['till_number'];
        }
        if (!empty($m['bank_name'])) {
            $parts[] = $m['bank_name'];
        }
        if (!empty($m['account_number'])) {
            $parts[] = 'Acc ' . $m['account_number'];
        }
        if (!empty($m['branch'])) {
            $parts[] = $m['branch'];
        }
        return $parts ? implode(' · ', $parts) : '—';
    }
}

if (!function_exists('payment_methods_sync_default_bank')) {
    /**
     * Mirror the default bank_transfer method into school_settings so the
     * printed fee statements / receipts (which read those columns) stay in
     * step with the multi-bank list on the Banking tab.
     */
    function payment_methods_sync_default_bank(PDO $db): void
    {
        try {
            $bank = $db->query("SELECT * FROM payment_methods
                WHERE type = 'bank_transfer'
                ORDER BY is_default DESC, sort_order ASC, id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$bank) {
                return;
            }

            $stmt = $db->prepare("UPDATE school_settings SET
                bank_name = ?,
                bank_account_number = ?,
                bank_account_name = ?,
                bank_branch = ?,
                bank_swift_code = ?,
                bank_instructions = ?
                WHERE id = 1");
            $stmt->execute([
                $bank['bank_name'] ?: $bank['name'],
                $bank['account_number'],
                $bank['account_name'],
                $bank['branch'],
                $bank['swift_code'],
                $bank['instructions'],
            ]);
        } catch (Throwable $e) {
            // Best-effort sync; never block the page.
        }
    }
}
